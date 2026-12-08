<?php

declare(strict_types=1);

use Osoobe\DimePay\Enums\WebhookEventType;
use Osoobe\DimePay\Webhooks\DimePayWebhook;
use Osoobe\DimePay\Webhooks\WebhookSignature;

$body = '{"event_id":"evt_1","event_type":"payment.succeeded"}';

it('signs as v1=<hex hmac-sha256 of the raw body>', function () use ($body) {
    expect(WebhookSignature::sign($body, 'whsec_x'))
        ->toBe('v1='.hash_hmac('sha256', $body, 'whsec_x'));
});

it('verifies a matching signature', function () use ($body) {
    expect(WebhookSignature::verify($body, WebhookSignature::sign($body, 's1'), ['s1']))->toBeTrue();
});

it('rejects the wrong secret, a changed body, and empty input', function () use ($body) {
    $sig = WebhookSignature::sign($body, 's1');

    expect(WebhookSignature::verify($body, $sig, ['s2']))->toBeFalse()
        ->and(WebhookSignature::verify($body.' ', $sig, ['s1']))->toBeFalse()
        ->and(WebhookSignature::verify($body, null, ['s1']))->toBeFalse()
        ->and(WebhookSignature::verify($body, '', ['s1']))->toBeFalse();
});

it('fails closed when there is no usable secret', function () use ($body) {
    $emptyKeySig = WebhookSignature::sign($body, '');

    expect(WebhookSignature::verify($body, $emptyKeySig, []))->toBeFalse()
        ->and(WebhookSignature::verify($body, $emptyKeySig, ['']))->toBeFalse()
        ->and(WebhookSignature::verify($body, $emptyKeySig, [null]))->toBeFalse();
});

it('accepts any of several secrets (rotation)', function () use ($body) {
    expect(WebhookSignature::verify($body, WebhookSignature::sign($body, 'old'), ['new', 'old']))->toBeTrue();
});

it('ignores other schemes and malformed values', function () use ($body) {
    $hex = hash_hmac('sha256', $body, 's1');

    expect(WebhookSignature::verify($body, 'v0='.$hex, ['s1']))->toBeFalse()
        ->and(WebhookSignature::verify($body, $hex, ['s1']))->toBeFalse()
        ->and(WebhookSignature::verify($body, 'v1='.substr($hex, 0, 10), ['s1']))->toBeFalse()
        ->and(WebhookSignature::verify($body, 'v1=', ['s1']))->toBeFalse();
});

it('tolerates uppercase hex and comma-separated values', function () use ($body) {
    $hex = hash_hmac('sha256', $body, 's1');

    expect(WebhookSignature::verify($body, 'v1='.strtoupper($hex), ['s1']))->toBeTrue()
        ->and(WebhookSignature::verify($body, 'v1='.str_repeat('0', 64).', v1='.$hex, ['s1']))->toBeTrue();
});

it('parses a delivery body into a DimePayWebhook', function () {
    $webhook = DimePayWebhook::fromArray([
        'event_id' => 'evt_1',
        'event_type' => 'refund.processed',
        'occurred_at' => '2026-10-27T15:04:07.112Z',
        'resource_type' => 'refund',
        'resource_id' => 'txn_2',
        'payload' => ['refund' => ['amount' => 500]],
    ], attempt: 2);

    expect($webhook->eventType())->toBe(WebhookEventType::RefundProcessed)
        ->and($webhook->is(WebhookEventType::PaymentSucceeded, 'refund.processed'))->toBeTrue()
        ->and($webhook->is(WebhookEventType::PaymentSucceeded))->toBeFalse()
        ->and($webhook->get('refund.amount'))->toBe(500)
        ->and($webhook->get('refund.missing', 'default'))->toBe('default')
        ->and($webhook->isRetry())->toBeTrue();
});

it('parses a malformed body without throwing', function () {
    $webhook = DimePayWebhook::fromArray(['occurred_at' => 'not a date', 'payload' => 'nope']);

    expect($webhook->type)->toBe('unknown')
        ->and($webhook->eventId)->toBeNull()
        ->and($webhook->occurredAt)->toBeNull()
        ->and($webhook->payload)->toBe([])
        ->and($webhook->isRetry())->toBeFalse();
});
