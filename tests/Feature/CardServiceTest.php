<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Cards\CardData;
use Osoobe\DimePay\Data\Cards\CardRequestData;
use Osoobe\DimePay\Data\Cards\CardRequestResponseData;
use Osoobe\DimePay\Events\CardDeleted;
use Osoobe\DimePay\Events\CardTokenRequested;
use Osoobe\DimePay\Events\CardVerified;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Facades\DimePay;

function cardRequestResult(array $overrides = []): array
{
    return array_merge([
        'object' => 'card_request',
        'token' => 'crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7',
        'status' => 'STARTED',
        'currency' => 'JMD',
        'verification_attempts' => 0,
        'last_four_digits' => null,
        'card_scheme' => null,
        'card_expiry' => null,
        'expired' => false,
        'metadata' => null,
        'created_at' => '2026-10-27T15:04:07.112Z',
        'card_url' => 'https://pay.sandbox.dimepay.app/e-card/crq_AknWM2rI',
    ], $overrides);
}

function cardResult(array $overrides = []): array
{
    return array_merge([
        'object' => 'card',
        'token' => 'card_Lm3PRt9x',
        'card_request_token' => 'crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7',
        'reference_id' => 'CARD-REQ-001',
        'last_four_digits' => '1111',
        'card_scheme' => 'VISA',
        'card_expiry' => '12/30',
        'currency' => 'JMD',
        'expired' => false,
        'metadata' => null,
    ], $overrides);
}

it('opens a tokenization request', function () {
    Event::fake([CardTokenRequested::class]);
    Http::fake(['*/card-tokenization' => Http::response(cardRequestResult(), 201)]);

    $request = DimePay::cards()->requestToken(new CardRequestData(
        webhookUrl: 'https://shop.example.com/hooks/card',
        id: 'CARD-REQ-001',
        currency: 'JMD',
        redirectUrl: 'https://shop.example.com/cards/done',
    ));

    expect($request)->toBeInstanceOf(CardRequestResponseData::class)
        ->and($request->token)->toBe('crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7')
        ->and($request->status)->toBe('STARTED')
        ->and($request->cardUrl)->toBe('https://pay.sandbox.dimepay.app/e-card/crq_AknWM2rI');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/card-tokenization'
        && sentBody($r) === [
            'id' => 'CARD-REQ-001',
            'currency' => 'JMD',
            'webhookUrl' => 'https://shop.example.com/hooks/card',
            'redirectUrl' => 'https://shop.example.com/cards/done',
        ]);
    Event::assertDispatched(CardTokenRequested::class);
});

it('retrieves a tokenization request', function () {
    Http::fake(['*/card-tokenization/*' => Http::response(cardRequestResult(['status' => 'VERIFICATION', 'last_four_digits' => '1111']))]);

    $request = DimePay::cards()->findRequest('crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7');

    expect($request->status)->toBe('VERIFICATION')
        ->and($request->lastFourDigits)->toBe('1111');
    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/card-tokenization/crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7');
});

it('verifies the micro-charge amount and returns the stored card', function () {
    Event::fake([CardVerified::class]);
    Http::fake(['*/card-tokenization/verify' => Http::response(cardResult())]);

    $card = DimePay::cards()->verify('crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7', 65);

    expect($card)->toBeInstanceOf(CardData::class)
        ->and($card->token)->toBe('card_Lm3PRt9x');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && sentBody($r) === ['token' => 'crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7', 'value' => 65]);
    Event::assertDispatched(CardVerified::class, fn ($e) => $e->card->token === 'card_Lm3PRt9x');
});

it('throws DimePayCardException for a wrong verification amount', function () {
    Event::fake([CardVerified::class]);
    Http::fake(['*/card-tokenization/verify' => Http::response(
        ...apiError(402, 'card_error', 'card_declined', 'The amount did not match.', 'value'),
    )]);

    expect(fn () => DimePay::cards()->verify('crq_1', 1.23))
        ->toThrow(fn (DimePayCardException $e) => expect($e->getParam())->toBe('value'));

    Event::assertNotDispatched(CardVerified::class);
});

it('retrieves the stored card by the tokenization request token', function () {
    Http::fake(['*/cards/*' => Http::response(cardResult())]);

    $card = DimePay::cards()->find('crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7');

    expect($card->token)->toBe('card_Lm3PRt9x')
        ->and($card->cardRequestToken)->toBe('crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7')
        ->and($card->referenceId)->toBe('CARD-REQ-001')
        ->and($card->lastFourDigits)->toBe('1111')
        ->and($card->expired)->toBeFalse();
    Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/cards/crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7');
});

it('fails to find a card that is not verified yet', function () {
    Http::fake(['*/cards/*' => Http::response(...apiError(400, 'invalid_request_error', 'card_not_verified', 'Not verified.'))]);

    expect(fn () => DimePay::cards()->find('crq_1'))->toThrow(DimePayValidationException::class);
});

it('deletes the stored card', function () {
    Event::fake([CardDeleted::class]);
    Http::fake(['*/cards/*' => Http::response(['token' => 'crd_AknWM2rI', 'object' => 'card', 'deleted' => true])]);

    expect(DimePay::cards()->delete('crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7'))->toBeTrue();

    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/cards/crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7');
    Event::assertDispatched(CardDeleted::class, fn ($e) => $e->cardRequestToken === 'crq_AknWM2rI_mCnLkMCZ_x49WVYRv_tvlpSc7');
});

it('throws DimePayAuthException on 401', function () {
    Http::fake(['*/card-tokenization' => Http::response(...apiError(401, 'invalid_request_error', 'unauthorized', 'Bad key.'))]);

    expect(fn () => DimePay::cards()->requestToken(new CardRequestData(webhookUrl: 'https://shop.example.com/hooks/card')))
        ->toThrow(DimePayAuthException::class);
});
