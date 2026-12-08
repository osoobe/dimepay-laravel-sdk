<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Osoobe\DimePay\Enums\WebhookEventType;
use Osoobe\DimePay\Events\DimePayWebhookReceived;
use Osoobe\DimePay\Tests\TestCase;
use Osoobe\DimePay\Webhooks\DimePaySignatureValidator;
use Osoobe\DimePay\Webhooks\DimePayWebhook;
use Osoobe\DimePay\Webhooks\DimePayWebhookConfig;
use Osoobe\DimePay\Webhooks\DimePayWebhookProfile;
use Osoobe\DimePay\Webhooks\ProcessDimePayWebhookJob;
use Osoobe\DimePay\Webhooks\WebhookSignature;
use Spatie\WebhookClient\Events\InvalidWebhookSignatureEvent;
use Spatie\WebhookClient\Models\WebhookCall;
use Spatie\WebhookClient\WebhookProfile\ProcessEverythingWebhookProfile;

const CURRENT_SECRET = 'whsec_test_current_secret';

beforeEach(function () {
    config([
        'database.default' => 'dimepay_testing',
        'database.connections.dimepay_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
    ]);

    (include __DIR__.'/../../vendor/spatie/laravel-webhook-client/database/migrations/create_webhook_calls_table.php.stub')->up();

    require __DIR__.'/../../routes/dimepay.php';
    Route::getRoutes()->refreshNameLookups();
});

function dimeEvent(array $overrides = []): array
{
    return array_merge([
        'event_id' => 'evt_V1StGXR8Z5jdHi6BmyT2',
        'event_type' => 'payment.succeeded',
        'occurred_at' => '2026-10-27T15:04:07.112Z',
        'owner_type' => 'merchant',
        'owner_id' => 'm82yalYupLIdpAz',
        'addon_subscription_id' => null,
        'resource_type' => 'payment',
        'resource_id' => 'txn_20261027_PBFpP02',
        'payload' => ['transaction' => ['token' => 'txn_20261027_PBFpP02', 'status' => 'APPROVED', 'amount' => 1100]],
        'signature_version' => 'v1',
    ], $overrides);
}

/**
 * POST raw bytes to the webhook route, exactly as DimePay would.
 */
function deliver(TestCase $test, string $body, ?string $signature, array $headers = []): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    if ($signature !== null) {
        $server['HTTP_X_DIME_SIGNATURE'] = $signature;
    }

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return $test->call('POST', '/dimepay/webhook', [], [], [], $server, $body);
}

function deliverSigned(TestCase $test, array $event, string $secret = CURRENT_SECRET, array $headers = []): TestResponse
{
    $body = json_encode($event);

    return deliver($test, $body, WebhookSignature::sign($body, $secret), $headers);
}

// --- Signature verification --------------------------------------------------

it('accepts a correctly signed delivery and dispatches DimePayWebhookReceived', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(), headers: ['X-Dime-Attempt' => '1'])->assertOk();

    Event::assertDispatched(DimePayWebhookReceived::class, function (DimePayWebhookReceived $event) {
        $webhook = $event->webhook;

        return $event->type === 'payment.succeeded'
            && $event->payload['event_id'] === 'evt_V1StGXR8Z5jdHi6BmyT2'
            && $webhook->eventId === 'evt_V1StGXR8Z5jdHi6BmyT2'
            && $webhook->eventType() === WebhookEventType::PaymentSucceeded
            && $webhook->resourceId === 'txn_20261027_PBFpP02'
            && $webhook->ownerId === 'm82yalYupLIdpAz'
            && $webhook->get('transaction.amount') === 1100
            && $webhook->occurredAt?->toIso8601ZuluString('millisecond') === '2026-10-27T15:04:07.112Z'
            && $webhook->attempt === 1;
    });

    expect(WebhookCall::count())->toBe(1);
});

it('dispatches a per-type event that wildcard listeners receive', function () {
    $received = [];
    Event::listen('dimepay-webhooks::payment.*', function (string $name, array $data) use (&$received) {
        $received[] = [$name, $data[0]];
    });

    deliverSigned($this, dimeEvent())->assertOk();

    expect($received)->toHaveCount(1)
        ->and($received[0][0])->toBe('dimepay-webhooks::payment.succeeded')
        ->and($received[0][1])->toBeInstanceOf(DimePayWebhook::class);
});

it('rejects a delivery signed with the wrong secret', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(), 'whsec_attacker_guess')->assertForbidden();

    Event::assertNotDispatched(DimePayWebhookReceived::class);
    expect(WebhookCall::count())->toBe(0);
});

it('answers a bad signature with 403, logs a warning, and still fires spatie\'s InvalidWebhookSignatureEvent', function () {
    Event::fake([InvalidWebhookSignatureEvent::class]);
    Log::spy();

    deliverSigned($this, dimeEvent(), 'whsec_attacker_guess', ['X-Dime-Event-Id' => 'evt_forged'])
        ->assertForbidden()
        ->assertExactJson(['message' => 'Invalid signature.']);

    Event::assertDispatched(InvalidWebhookSignatureEvent::class);
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'X-Dime-Signature')
            && $context['event_id'] === 'evt_forged')
        ->once();
    Log::shouldNotHaveReceived('error');
});

it('rejects a delivery with no signature header', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliver($this, json_encode(dimeEvent()), null)->assertForbidden();

    Event::assertNotDispatched(DimePayWebhookReceived::class);
    expect(WebhookCall::count())->toBe(0);
});

it('rejects a body that was altered after signing', function () {
    Event::fake([DimePayWebhookReceived::class]);

    $signature = WebhookSignature::sign(json_encode(dimeEvent()), CURRENT_SECRET);
    $forged = json_encode(dimeEvent(['payload' => ['transaction' => ['amount' => 999999]]]));

    deliver($this, $forged, $signature)->assertForbidden();

    Event::assertNotDispatched(DimePayWebhookReceived::class);
});

it('fails closed when no webhook secret is configured', function () {
    config(['dimepay.webhook.secret' => null, 'dimepay.webhook.previous_secret' => null]);
    Event::fake([DimePayWebhookReceived::class]);

    // An HMAC keyed with an empty string must not count as "valid".
    deliverSigned($this, dimeEvent(), '')->assertForbidden();

    Event::assertNotDispatched(DimePayWebhookReceived::class);
    expect(WebhookCall::count())->toBe(0);
});

it('accepts the previous secret while a rotation is in progress', function () {
    config(['dimepay.webhook.secret' => 'whsec_new', 'dimepay.webhook.previous_secret' => 'whsec_old']);
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(['event_id' => 'evt_old']), 'whsec_old')->assertOk();
    deliverSigned($this, dimeEvent(['event_id' => 'evt_new']), 'whsec_new')->assertOk();

    Event::assertDispatchedTimes(DimePayWebhookReceived::class, 2);
});

// --- Duplicates, replays, storage --------------------------------------------

it('acknowledges a duplicate event_id but processes it only once', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(), headers: ['X-Dime-Attempt' => '1'])->assertOk();
    deliverSigned($this, dimeEvent(), headers: ['X-Dime-Attempt' => '2'])->assertOk();

    Event::assertDispatchedTimes(DimePayWebhookReceived::class, 1);
    expect(WebhookCall::count())->toBe(1);
});

it('dedupes on the signed body event_id, not the unsigned header', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(), headers: ['X-Dime-Event-Id' => 'evt_header_1'])->assertOk();
    deliverSigned($this, dimeEvent(), headers: ['X-Dime-Event-Id' => 'evt_header_2'])->assertOk();

    Event::assertDispatchedTimes(DimePayWebhookReceived::class, 1);
});

it('processes a replay again when the first copy failed to process', function () {
    $calls = 0;
    Event::listen(DimePayWebhookReceived::class, function () use (&$calls) {
        if (++$calls === 1) {
            throw new RuntimeException('listener bug');
        }
    });

    // Sync queue in tests: the listener's exception surfaces as a 500.
    deliverSigned($this, dimeEvent())->assertServerError();
    expect(WebhookCall::first()->exception)->not->toBeNull();

    deliverSigned($this, dimeEvent())->assertOk();

    expect($calls)->toBe(2);
});

it('stores the payload exactly as signed, unaltered by TrimStrings / ConvertEmptyStringsToNull', function () {
    deliverSigned($this, dimeEvent(['payload' => ['note' => '  padded  ', 'empty' => '']]))->assertOk();

    expect(WebhookCall::first()->payload['payload'])->toBe(['note' => '  padded  ', 'empty' => '']);
});

it('passes unknown event types through instead of failing', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(['event_type' => 'something.new_in_2027']))->assertOk();

    Event::assertDispatched(DimePayWebhookReceived::class, fn ($e) => $e->type === 'something.new_in_2027'
        && $e->webhook->eventType() === null);
});

it('marks deliveries after the first as retries', function () {
    Event::fake([DimePayWebhookReceived::class]);

    deliverSigned($this, dimeEvent(), headers: ['X-Dime-Attempt' => '3'])->assertOk();

    Event::assertDispatched(DimePayWebhookReceived::class, fn ($e) => $e->webhook->attempt === 3 && $e->webhook->isRetry());
});

// --- Config ----------------------------------------------------------------

it('works with spatie\'s unedited default webhook-client config present', function () {
    // The published default ships a `default` entry with an empty
    // process_webhook_job, which breaks spatie's own config repository.
    expect(collect(config('webhook-client.configs'))->pluck('process_webhook_job'))->toContain('');

    deliverSigned($this, dimeEvent())->assertOk();
});

it('uses the package config by default', function () {
    $config = DimePayWebhookConfig::resolve();

    expect($config->name)->toBe('dimepay')
        ->and($config->signatureValidator)->toBeInstanceOf(DimePaySignatureValidator::class)
        ->and($config->webhookProfile)->toBeInstanceOf(DimePayWebhookProfile::class)
        ->and($config->signatureHeaderName)->toBe('X-Dime-Signature');
});

it('prefers a dimepay entry the app defined in config/webhook-client.php', function () {
    config(['webhook-client.configs' => [[
        'name' => 'dimepay',
        'signing_secret' => 'app-defined',
        'signature_validator' => DimePaySignatureValidator::class,
        'webhook_profile' => ProcessEverythingWebhookProfile::class,
        'webhook_model' => WebhookCall::class,
        'process_webhook_job' => ProcessDimePayWebhookJob::class,
    ]]]);

    $config = DimePayWebhookConfig::resolve();

    expect($config->signingSecret)->toBe('app-defined')
        ->and($config->webhookProfile)->toBeInstanceOf(ProcessEverythingWebhookProfile::class);
});
