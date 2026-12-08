<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CallbackController extends Controller
{
    /**
     * Where the buyer lands after the hosted payment page. Default implementation: consumers should
     * override this controller in their own routes to handle the redirect.
     *
     * A v2 redirect carries `status`, `order_id` (the `ord_…` token), `origin_id` (your order id) and
     * `transaction_id` (in sandbox it holds the order token, not a `txn_…`). The redirect isn't signed:
     * confirm with `DimePay::orders()->find()` or the webhook before acting on it.
     */
    public function handle(Request $request): JsonResponse
    {
        return response()->json([
            'status' => $request->query('status'),
            'order_id' => $request->query('order_id'),
            'origin_id' => $request->query('origin_id'),
            'transaction_id' => $request->query('transaction_id'),
        ]);
    }
}
