<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Facades\DimePay;

const PING_V2 = 'https://sandbox.api.dimepay.app/dapi/v2';

function fakeDimePayUp(mixed $eventTypes = null): void
{
    Http::fake([
        PING_V2.'/ping' => Http::response(['status' => 'ok', 'version' => 'v2']),
        PING_V2.'/webhook-event-types' => $eventTypes ?? Http::response(['object' => 'list', 'data' => ['payment.succeeded'], 'has_more' => false]),
    ]);
}

it('pings without sending any keys', function () {
    fakeDimePayUp();

    expect(DimePay::ping())->toBe(['status' => 'ok', 'version' => 'v2']);
    Http::assertSent(fn (Request $r) => $r->url() === PING_V2.'/ping'
        && !$r->hasHeader('X-Dime-Client')
        && !$r->hasHeader('Authorization'));
});

it('pings before any keys are configured', function () {
    fakeDimePayUp();

    expect(DimePay::withConfig(['client_key' => null, 'secret_key' => null])->ping()['status'])->toBe('ok');
});

it('reports a reachable API and accepted keys', function () {
    fakeDimePayUp();

    $this->artisan('dimepay:ping')
        ->expectsOutputToContain('DimePay sandbox is reachable (API v2).')
        ->expectsOutputToContain('DimePay accepted your keys (client key ck_…ests).')
        ->assertSuccessful();

    Http::assertSent(fn (Request $r) => $r->url() === PING_V2.'/webhook-event-types'
        && $r->header('X-Dime-Client') === ['ck_test_dimepay_sdk_unit_tests']);
});

it('reports an unreachable API', function () {
    config()->set('dimepay.retries', 0);
    Http::fake(fn () => throw new ConnectionException('timed out'));

    $this->artisan('dimepay:ping')
        ->expectsOutputToContain('Could not reach DimePay (sandbox): Could not reach DimePay: timed out')
        ->assertFailed();
});

it('checks reachability but asks for keys when none are set', function () {
    config()->set('dimepay.client_key', null);
    fakeDimePayUp();

    $this->artisan('dimepay:ping')
        ->expectsOutputToContain('DimePay sandbox is reachable')
        ->expectsOutputToContain('Set DIMEPAY_CLIENT_KEY and DIMEPAY_SECRET_KEY')
        ->assertFailed();

    Http::assertSentCount(1);
});

it('explains a 401 as a mismatched pair or the wrong environment', function () {
    fakeDimePayUp(Http::response(...apiError(401, 'invalid_request_error', 'unauthorized', 'Invalid API key.')));

    $this->artisan('dimepay:ping')
        ->expectsOutputToContain('DimePay rejected your keys: Invalid API key.')
        ->expectsOutputToContain('this app uses sandbox (DIMEPAY_ENV)')
        ->assertFailed();
});

it('explains a 403 as a missing payment scope', function () {
    fakeDimePayUp(Http::response(...apiError(403, 'invalid_request_error', 'insufficient_scope', 'This key lacks the payment scope.')));

    $this->artisan('dimepay:ping')
        ->expectsOutputToContain('The key needs the payment scope')
        ->assertFailed();
});
