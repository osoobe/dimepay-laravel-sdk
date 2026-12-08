<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Orders\OrderSubscriptionData;
use Osoobe\DimePay\Data\Orders\SubscriptionInstructionsData;
use Osoobe\DimePay\Data\Shared\PersonData;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Facades\DimePay;

function makeSubscriptionOrder(array $overrides = []): CreateOrderData
{
    return makeOrderData(array_merge([
        'total' => 49,
        'subtotal' => 49,
        'currency' => 'USD',
        'isSubscription' => true,
        'tokenize' => true,
        'billingPerson' => ['name' => 'Pam Beesly', 'email' => 'pam@example.com'],
        'subscriptionInstructions' => ['recurringFrequency' => 'MONTHLY', 'billingCycles' => 12],
    ], $overrides));
}

it('creates a subscription order', function (string $frequency) {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeSubscriptionOrder([
        'subscriptionInstructions' => ['recurringFrequency' => $frequency, 'billingCycles' => 12],
    ]));

    Http::assertSent(fn (Request $r) => sentBody($r)['is_subscription'] === true
        && sentBody($r)['tokenize'] === true
        && sentBody($r)['subscription_instructions'] === ['recurring_frequency' => $frequency, 'billing_cycles' => 12]
        && sentBody($r)['billingPerson'] === ['name' => 'Pam Beesly', 'email' => 'pam@example.com']);
})->with(['WEEKLY', 'MONTHLY', 'YEARLY']);

it('accepts SubscriptionInstructionsData directly, with an end date and no cycle count', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeSubscriptionOrder([
        'billingPerson' => new PersonData(name: 'Pam Beesly'),
        'subscriptionInstructions' => new SubscriptionInstructionsData(
            recurringFrequency: 'WEEKLY',
            recurringEndDate: '2027-08-26T00:00:00.000Z',
        ),
    ]));

    Http::assertSent(fn (Request $r) => sentBody($r)['subscription_instructions'] === [
        'recurring_frequency' => 'WEEKLY',
        'recurring_end_date' => '2027-08-26T00:00:00.000Z',
    ]);
});

it('reads the billing schedule back from the order', function () {
    Http::fake(['*/orders/*' => Http::response(orderResponse([
        'recurring' => true,
        'subscription' => ['frequency' => 'MONTHLY', 'billing_cycles' => 11, 'end_type' => 'CYCLE'],
    ]))]);

    $order = DimePay::orders()->find('ord_20261027_V1StGXR');

    expect($order->recurring)->toBeTrue()
        ->and($order->subscription)->toBeInstanceOf(OrderSubscriptionData::class)
        ->and($order->subscription->frequency)->toBe('MONTHLY')
        ->and($order->subscription->billingCycles)->toBe(11)
        ->and($order->subscription->endType)->toBe('CYCLE');
});

it('throws DimePayValidationException for an unsupported frequency', function () {
    Http::fake(['*/orders' => Http::response(
        ...apiError(400, 'invalid_request_error', 'parameter_invalid', 'Daily billing is not supported.', 'subscription_instructions.recurring_frequency'),
    )]);

    expect(fn () => DimePay::orders()->create(makeSubscriptionOrder([
        'subscriptionInstructions' => ['recurringFrequency' => 'DAILY'],
    ])))->toThrow(DimePayValidationException::class);
});
