<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Osoobe\DimePay\Events\DimePayRequestFailed;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayException;
use Osoobe\DimePay\Exceptions\DimePayNotFoundException;
use Osoobe\DimePay\Exceptions\DimePayServerException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Http\DimePayV2Client;

function v2Client(array $overrides = []): DimePayV2Client
{
    return new DimePayV2Client(sandboxConfig(array_merge(['retry_delay' => 0], $overrides)));
}

function v2Error(int $status, string $type, string $code, string $message, ?string $param = null): array
{
    return [array_filter(['error' => array_filter(compact('type', 'code', 'message', 'param'))]), $status];
}

it('authenticates with X-Dime-Client and a Bearer secret, not the v1 client_key header', function () {
    Http::fake(['*' => Http::response(['status' => 'ok'])]);

    v2Client()->get('/ping');

    Http::assertSent(fn (Request $r) => $r->header('X-Dime-Client') === ['ck_test_dimepay_sdk_unit_tests']
        && $r->header('Authorization') === ['Bearer sk_test_dimepay_sdk_unit_tests_secret_key_256bit']
        && !$r->hasHeader('client_key'));
});

it('calls the v2 sandbox and production base urls', function () {
    Http::fake(['*' => Http::response([])]);

    v2Client()->get('/ping');
    v2Client(['environment' => 'production'])->get('/ping');

    $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();

    expect($urls)->toBe([
        'https://sandbox.api.dimepay.app/dapi/v2/ping',
        'https://api.dimepay.app/dapi/v2/ping',
    ]);
});

it('falls back to the default v2 urls when v2_base_urls is not configured', function () {
    Http::fake(['*' => Http::response([])]);

    $config = sandboxConfig(['retry_delay' => 0]);
    unset($config['v2_base_urls']);
    (new DimePayV2Client($config))->get('/ping');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/ping');
});

it('sends plain JSON bodies with no JWT data/lang wrapper', function () {
    Http::fake(['*' => Http::response(['token' => 'hep_1'], 201)]);

    v2Client()->post('/webhook-endpoints', ['url' => 'https://example.com/hook']);

    Http::assertSent(fn (Request $r) => $r->data() === ['url' => 'https://example.com/hook']
        && $r->header('Content-Type') === ['application/json']);
});

it('sends no body at all for an empty POST', function () {
    Http::fake(['*' => Http::response(['replayed' => true])]);

    v2Client()->post('/webhook-events/whe_1/replay');

    Http::assertSent(fn (Request $r) => $r->body() === '');
});

it('sends query strings on GET and supports DELETE', function () {
    Http::fake(['*' => Http::response(['object' => 'list', 'data' => [], 'has_more' => false])]);

    v2Client()->get('/webhook-events', ['limit' => 5, 'event_type' => 'payment.failed']);
    v2Client()->delete('/webhook-endpoints/hep_1');

    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && str_ends_with($r->url(), '/webhook-events?limit=5&event_type=payment.failed'));
    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/webhook-endpoints/hep_1'));
});

it('returns the resource at the top level (no v1 envelope)', function () {
    Http::fake(['*' => Http::response(['token' => 'hep_1', 'object' => 'webhook_endpoint'])]);

    expect(v2Client()->get('/webhook-endpoints/hep_1'))->toBe(['token' => 'hep_1', 'object' => 'webhook_endpoint']);
});

it('maps v2 errors to exceptions with type, code and param', function (array $response, string $class) {
    Http::fake(['*' => Http::response(...$response)]);

    try {
        v2Client()->post('/payments/sale', ['id' => 'x']);
        $this->fail('Expected an exception');
    } catch (DimePayException $e) {
        expect($e)->toBeInstanceOf($class)
            ->and($e->getStatus())->toBe($response[1])
            ->and($e->getErrorType())->toBe($response[0]['error']['type'])
            ->and($e->getErrorCode())->toBe($response[0]['error']['code'])
            ->and($e->getMessage())->toBe($response[0]['error']['message']);
    }
})->with([
    '400' => [v2Error(400, 'invalid_request_error', 'parameter_missing', 'Order ID is required.', 'id'), DimePayValidationException::class],
    '401' => [v2Error(401, 'invalid_request_error', 'unauthorized', 'Bad key.'), DimePayAuthException::class],
    '402' => [v2Error(402, 'card_error', 'card_declined', 'Declined.'), DimePayCardException::class],
    '403' => [v2Error(403, 'invalid_request_error', 'insufficient_scope', 'Needs payment scope.'), DimePayAuthException::class],
    '404' => [v2Error(404, 'invalid_request_error', 'resource_missing', 'No such order.', 'token'), DimePayNotFoundException::class],
    '409' => [v2Error(409, 'idempotency_error', 'idempotency_key_reused', 'Key reused.'), DimePayException::class],
    '500' => [v2Error(500, 'api_error', 'internal', 'Oops.'), DimePayServerException::class],
    '504' => [v2Error(504, 'api_error', 'terminal_timeout', 'Timed out.'), DimePayServerException::class],
]);

it('exposes the offending param', function () {
    Http::fake(['*' => Http::response(...v2Error(400, 'invalid_request_error', 'parameter_missing', 'Order ID is required.', 'id'))]);

    expect(fn () => v2Client()->post('/orders', []))
        ->toThrow(fn (DimePayValidationException $e) => expect($e->getParam())->toBe('id'));
});

it('never retries a non-idempotent POST on a 5xx (double-charge guard)', function () {
    Http::fake(['*' => Http::response(...v2Error(500, 'api_error', 'internal', 'Oops.'))]);

    expect(fn () => v2Client(['retries' => 3])->post('/payments/sale', ['id' => 'ORDER-1']))
        ->toThrow(DimePayServerException::class);

    Http::assertSentCount(1);
});

it('never retries PUT /payments/refund on a 5xx', function () {
    Http::fake(['*' => Http::response(...v2Error(502, 'api_error', 'bad_gateway', 'Upstream.'))]);

    expect(fn () => v2Client(['retries' => 3])->put('/payments/refund', ['transaction_id' => 'txn_1']))
        ->toThrow(DimePayServerException::class);

    Http::assertSentCount(1);
});

it('retries GET requests on a 5xx', function () {
    Http::fake(['*' => Http::sequence()
        ->push(...v2Error(503, 'api_error', 'unavailable', 'Try again.'))
        ->push(['status' => 'ok'])]);

    expect(v2Client(['retries' => 2])->get('/ping'))->toBe(['status' => 'ok']);
    Http::assertSentCount(2);
});

it('retries a POST that carries an Idempotency-Key', function () {
    Http::fake(['*' => Http::sequence()
        ->push(...v2Error(500, 'api_error', 'internal', 'Oops.'))
        ->push(['token' => 'btr_1'], 201)]);

    $result = v2Client(['retries' => 2])->post('/bridge/transfers', ['amount' => 10], ['Idempotency-Key' => 'key-1']);

    expect($result)->toBe(['token' => 'btr_1']);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r->header('Idempotency-Key') === ['key-1']);
});

it('does not retry 4xx responses even on GET', function () {
    Http::fake(['*' => Http::response(...v2Error(404, 'invalid_request_error', 'resource_missing', 'Nope.'))]);

    expect(fn () => v2Client(['retries' => 3])->get('/orders/ord_x'))->toThrow(DimePayNotFoundException::class);
    Http::assertSentCount(1);
});

it('dispatches DimePayRequestFailed with a redacted payload', function () {
    Event::fake([DimePayRequestFailed::class]);
    Http::fake(['*' => Http::response(...v2Error(400, 'invalid_request_error', 'bad', 'Bad.'))]);

    try {
        v2Client()->post('/pos/sales', ['amount' => 10, 'card' => ['card_number' => '4111111111111111', 'cvv' => '123']]);
    } catch (DimePayException) {
    }

    Event::assertDispatched(DimePayRequestFailed::class, fn (DimePayRequestFailed $e) => $e->endpoint === '/pos/sales'
        && $e->payload['card']['card_number'] === '[REDACTED]'
        && $e->payload['card']['cvv'] === '[REDACTED]'
        && $e->payload['amount'] === 10
        && $e->exception instanceof DimePayValidationException);
});

it('wraps connection failures in a DimePayException and reports them', function () {
    Event::fake([DimePayRequestFailed::class]);
    Http::fake(fn () => throw new ConnectionException('timed out'));

    expect(fn () => v2Client(['retries' => 0])->post('/orders', ['id' => 'x']))
        ->toThrow(DimePayException::class, 'Could not reach DimePay: timed out');

    Event::assertDispatched(DimePayRequestFailed::class);
});

it('redacts signing secrets from logged responses', function () {
    Http::fake(['*' => Http::response(['token' => 'hep_1', 'signing_secret' => 'whsec_real_secret'], 201)]);
    Log::shouldReceive('channel')->andReturnSelf();
    Log::shouldReceive('log')->once()->withArgs(function (string $level, string $message, array $context) {
        return $context['body']['signing_secret'] === '[REDACTED]'
            && !str_contains(json_encode($context), 'whsec_real_secret');
    });

    $result = v2Client(['logging' => ['enabled' => true, 'channel' => 'stack', 'level' => 'debug']])
        ->post('/webhook-endpoints', ['url' => 'https://example.com/hook']);

    // The caller still gets the real secret; only the log is redacted.
    expect($result['signing_secret'])->toBe('whsec_real_secret');
});

it('refuses to send a request without both keys', function () {
    Http::fake();

    expect(fn () => v2Client(['secret_key' => null])->get('/ping'))
        ->toThrow(DimePayException::class, 'client_key and secret_key must both be set');

    Http::assertNothingSent();
});

it('withConfig returns a client using the overridden credentials', function () {
    Http::fake(['*' => Http::response([])]);

    v2Client()->withConfig(['client_key' => 'ck_tenant_b', 'secret_key' => 'sk_tenant_b'])->get('/ping');

    Http::assertSent(fn (Request $r) => $r->header('X-Dime-Client') === ['ck_tenant_b']
        && $r->header('Authorization') === ['Bearer sk_tenant_b']);
});
