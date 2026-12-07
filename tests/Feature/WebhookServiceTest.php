<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Webhooks\CreateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\UpdateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\WebhookDeliveryData;
use Osoobe\DimePay\Data\Webhooks\WebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\WebhookEventData;
use Osoobe\DimePay\Enums\WebhookEventType;
use Osoobe\DimePay\Facades\DimePay;
use Osoobe\DimePay\Support\CursorPage;

const V2 = 'https://sandbox.api.dimepay.app/dapi/v2';

function endpointJson(array $overrides = []): array
{
    return array_merge([
        'token' => 'hep_kBXRfasu_Ard5VWhe_xECb9iAV_IyX1JdD',
        'object' => 'webhook_endpoint',
        'url' => 'https://example.com/dimepay/webhook',
        'description' => 'Production order events',
        'is_active' => true,
        'enabled_events' => null,
        'created_at' => '2026-10-28T14:02:11.000Z',
    ], $overrides);
}

function eventJson(array $overrides = []): array
{
    return array_merge([
        'token' => 'whe_W2uMzOzd_QxAOG0la_PjxFZOhI_ryYAE1l',
        'object' => 'webhook_event',
        'event_id' => 'evt_V1StGXR8Z5jdHi6BmyT2',
        'event_type' => 'payment.succeeded',
        'resource_type' => 'payment',
        'resource_id' => 'txn_20261027_PBFpP02',
        'occurred_at' => '2026-10-27T15:04:07.112Z',
        'deliveries' => [[
            'endpoint_id' => 'hep_kBXRfasu_Ard5VWhe_xECb9iAV_IyX1JdD',
            'status' => 'PENDING',
            'attempt_count' => 2,
            'last_attempt_at' => '2026-10-27T15:05:07.120Z',
            'next_attempt_at' => '2026-10-27T15:10:07.120Z',
            'last_response_status' => 503,
            'last_error' => 'non-2xx (503)',
            'delivered_at' => null,
        ]],
    ], $overrides);
}

it('registers an endpoint and returns its one-time signing secret', function () {
    Http::fake([V2.'/webhook-endpoints' => Http::response(endpointJson([
        'enabled_events' => ['payment.succeeded', 'payment.failed'],
        'signing_secret' => 'whsec_V1StGXR8_Z5jdHi6BmyT2kQ4pL7nR9sW1xZ3cE5v',
    ]), 201)]);

    $endpoint = DimePay::webhooks()->createEndpoint(new CreateWebhookEndpointData(
        url: 'https://example.com/dimepay/webhook',
        description: 'Production order events',
        enabledEvents: [WebhookEventType::PaymentSucceeded, 'payment.failed', WebhookEventType::PaymentSucceeded],
    ));

    expect($endpoint)->toBeInstanceOf(WebhookEndpointData::class)
        ->and($endpoint->token)->toBe('hep_kBXRfasu_Ard5VWhe_xECb9iAV_IyX1JdD')
        ->and($endpoint->isActive)->toBeTrue()
        ->and($endpoint->enabledEvents)->toBe(['payment.succeeded', 'payment.failed'])
        ->and($endpoint->signingSecret)->toBe('whsec_V1StGXR8_Z5jdHi6BmyT2kQ4pL7nR9sW1xZ3cE5v');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->data() === [
        'url' => 'https://example.com/dimepay/webhook',
        'description' => 'Production order events',
        'enabled_events' => ['payment.succeeded', 'payment.failed'],
    ]);
});

it('omits enabled_events to subscribe to everything', function () {
    Http::fake(['*' => Http::response(endpointJson(['signing_secret' => 'whsec_x']), 201)]);

    DimePay::webhooks()->createEndpoint(new CreateWebhookEndpointData(url: 'https://example.com/hook'));

    Http::assertSent(fn (Request $r) => $r->data() === ['url' => 'https://example.com/hook']);
});

it('keeps the signing secret out of toArray / toJson', function () {
    $endpoint = WebhookEndpointData::from(endpointJson(['signing_secret' => 'whsec_do_not_leak']));

    expect($endpoint->signingSecret)->toBe('whsec_do_not_leak')
        ->and($endpoint->toJson())->not->toContain('whsec_do_not_leak')
        ->and($endpoint->toArray())->not->toHaveKey('signingSecret');
});

it('lists endpoints as a CursorPage', function () {
    Http::fake([V2.'/webhook-endpoints' => Http::response([
        'object' => 'list',
        'data' => [endpointJson(), endpointJson(['token' => 'hep_2', 'is_active' => false])],
        'has_more' => false,
    ])]);

    $page = DimePay::webhooks()->listEndpoints();

    expect($page)->toBeInstanceOf(CursorPage::class)
        ->and($page)->toHaveCount(2)
        ->and($page->hasMore)->toBeFalse()
        ->and($page->data[1]->isActive)->toBeFalse()
        ->and($page->lastToken())->toBe('hep_2');
});

it('retrieves, updates and deletes an endpoint', function () {
    Http::fake([
        V2.'/webhook-endpoints/hep_1' => Http::sequence()
            ->push(endpointJson(['token' => 'hep_1']))
            ->push(endpointJson(['token' => 'hep_1', 'is_active' => false, 'description' => null]))
            ->push(['token' => 'hep_1', 'object' => 'webhook_endpoint', 'deleted' => true]),
    ]);

    $webhooks = DimePay::webhooks();

    expect($webhooks->findEndpoint('hep_1')->token)->toBe('hep_1');

    $updated = $webhooks->updateEndpoint('hep_1', new UpdateWebhookEndpointData(description: null, isActive: false));
    expect($updated->isActive)->toBeFalse()->and($updated->description)->toBeNull();

    expect($webhooks->deleteEndpoint('hep_1'))->toBeTrue();

    $sent = Http::recorded()->map(fn ($pair) => [$pair[0]->method(), $pair[0]->data()])->all();
    expect($sent)->toBe([
        ['GET', []],
        ['PUT', ['description' => null, 'is_active' => false]],
        ['DELETE', []],
    ]);
});

it('only sends the fields you set on update', function () {
    Http::fake(['*' => Http::response(endpointJson())]);

    DimePay::webhooks()->updateEndpoint('hep_1', new UpdateWebhookEndpointData(enabledEvents: [WebhookEventType::RefundProcessed]));

    Http::assertSent(fn (Request $r) => $r->data() === ['enabled_events' => ['refund.processed']]);
});

it('rotates the signing secret', function () {
    Http::fake([V2.'/webhook-endpoints/hep_1/rotate-secret' => Http::response(endpointJson(['token' => 'hep_1', 'signing_secret' => 'whsec_new']))]);

    expect(DimePay::webhooks()->rotateSecret('hep_1')->signingSecret)->toBe('whsec_new');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST');
});

it('url-encodes tokens so they cannot escape the path', function () {
    Http::fake(['*' => Http::response(endpointJson())]);

    DimePay::webhooks()->findEndpoint('../payments/refund');

    Http::assertSent(fn (Request $r) => $r->url() === V2.'/webhook-endpoints/..%2Fpayments%2Frefund');
});

it('lists event types', function () {
    Http::fake([V2.'/webhook-event-types' => Http::response([
        'object' => 'list', 'data' => ['payment.succeeded', 'payment.failed', 'refund.processed'], 'has_more' => false,
    ])]);

    expect(DimePay::webhooks()->eventTypes())->toBe(['payment.succeeded', 'payment.failed', 'refund.processed']);
});

it('lists events with filters and parses deliveries', function () {
    Http::fake([V2.'/webhook-events*' => Http::response([
        'object' => 'list', 'data' => [eventJson()], 'has_more' => true,
    ])]);

    $page = DimePay::webhooks()->listEvents(WebhookEventType::PaymentSucceeded, limit: 25, startingAfter: 'whe_prev');

    Http::assertSent(fn (Request $r) => $r->url() === V2.'/webhook-events?event_type=payment.succeeded&limit=25&starting_after=whe_prev');

    $event = $page->data[0];
    expect($page->hasMore)->toBeTrue()
        ->and($event)->toBeInstanceOf(WebhookEventData::class)
        ->and($event->eventId)->toBe('evt_V1StGXR8Z5jdHi6BmyT2')
        ->and($event->deliveries[0])->toBeInstanceOf(WebhookDeliveryData::class)
        ->and($event->deliveries[0]->status)->toBe(WebhookDeliveryData::STATUS_PENDING)
        ->and($event->deliveries[0]->lastResponseStatus)->toBe(503);
});

it('fetches the next page of events with the same filters', function () {
    Http::fake([V2.'/webhook-events*' => Http::sequence()
        ->push(['object' => 'list', 'data' => [eventJson(['token' => 'whe_1'])], 'has_more' => true])
        ->push(['object' => 'list', 'data' => [eventJson(['token' => 'whe_2'])], 'has_more' => false]),
    ]);

    $next = DimePay::webhooks()->listEvents(WebhookEventType::PaymentFailed, limit: 1)->nextPage();

    expect($next?->data[0]->token)->toBe('whe_2')
        ->and($next?->nextPage())->toBeNull();
    Http::assertSent(fn (Request $r) => $r->url() === V2.'/webhook-events?event_type=payment.failed&limit=1&starting_after=whe_1');
});

it('retrieves and replays an event by its whe_ token', function () {
    Http::fake([
        V2.'/webhook-events/whe_1/replay' => Http::response(['token' => 'whe_1', 'object' => 'webhook_event', 'replayed' => true, 'event_id' => 'evt_1']),
        V2.'/webhook-events/whe_1' => Http::response(eventJson(['token' => 'whe_1'])),
    ]);

    expect(DimePay::webhooks()->findEvent('whe_1')->token)->toBe('whe_1')
        ->and(DimePay::webhooks()->replayEvent('whe_1'))->toBeTrue();
});

it('uses per-tenant credentials via withConfig', function () {
    Http::fake(['*' => Http::response(['object' => 'list', 'data' => [], 'has_more' => false])]);

    DimePay::withConfig(['client_key' => 'ck_tenant', 'secret_key' => 'sk_tenant'])->webhooks()->listEndpoints();

    Http::assertSent(fn (Request $r) => $r->header('X-Dime-Client') === ['ck_tenant']
        && $r->header('Authorization') === ['Bearer sk_tenant']);
});

// --- php artisan dimepay:webhook:register ------------------------------------

it('registers the endpoint from the command and prints the secret once', function () {
    Http::fake(['*' => Http::response(endpointJson([
        'url' => 'https://shop.example.com/hooks/dime',
        'enabled_events' => ['payment.succeeded'],
        'signing_secret' => 'whsec_printed_once',
    ]), 201)]);

    $this->artisan('dimepay:webhook:register', [
        'url' => 'https://shop.example.com/hooks/dime',
        '--event' => ['payment.succeeded'],
    ])
        ->expectsOutputToContain('DIMEPAY_WEBHOOK_SECRET=whsec_printed_once')
        ->assertSuccessful();

    Http::assertSent(fn (Request $r) => $r->data() === [
        'url' => 'https://shop.example.com/hooks/dime',
        'enabled_events' => ['payment.succeeded'],
    ]);
});

it('refuses non-https urls before calling DimePay', function () {
    Http::fake();

    $this->artisan('dimepay:webhook:register', ['url' => 'http://localhost/dimepay/webhook'])
        ->expectsOutputToContain('https://')
        ->assertFailed();

    Http::assertNothingSent();
});

it('reports a DimePay rejection from the command', function () {
    Http::fake(['*' => Http::response(['error' => [
        'type' => 'invalid_request_error', 'code' => 'url_invalid', 'message' => 'URL must resolve to a public address.', 'param' => 'url',
    ]], 400)]);

    $this->artisan('dimepay:webhook:register', ['url' => 'https://10.0.0.5/hook'])
        ->expectsOutputToContain('URL must resolve to a public address.')
        ->assertFailed();
});
