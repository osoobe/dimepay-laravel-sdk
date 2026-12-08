<?php

declare(strict_types=1);

beforeEach(function () {
    // The test config disables the built-in routes; load them here, as WebhookTest does.
    require __DIR__.'/../../routes/dimepay.php';
});

it('returns the query params a v2 hosted-page redirect carries', function () {
    // The query string DimePay's sandbox sent on 2026-12-07.
    $this->get('/dimepay/callback?status=COMPLETE&order_id=ord_20261207_Z9dzvMb'
        .'&origin_id=527a08c7-04d1-48a1-b05b-c1105874b27d&transaction_id=ord_20261207_Z9dzvMb')
        ->assertOk()
        ->assertExactJson([
            'status' => 'COMPLETE',
            'order_id' => 'ord_20261207_Z9dzvMb',
            'origin_id' => '527a08c7-04d1-48a1-b05b-c1105874b27d',
            'transaction_id' => 'ord_20261207_Z9dzvMb',
        ]);
});
