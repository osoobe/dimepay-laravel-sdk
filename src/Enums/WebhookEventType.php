<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Enums;

/**
 * Event types DimePay v2 documents. DimePay may add new ones: treat a type
 * that is not listed here as one to ignore, never as an error.
 * `DimePay::webhooks()->eventTypes()` returns the live list.
 *
 * @see https://docs.dimepay.net/apis/v2/dime-v2/webhooks
 */
enum WebhookEventType: string
{
    // Payments
    case PaymentAuthorised = 'payment.authorised';
    case PaymentAuthorisationIncremented = 'payment.authorisation_incremented';
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentFailed = 'payment.failed';
    case PaymentVoided = 'payment.voided';
    case PaymentAbandoned = 'payment.abandoned';
    case PaymentSettled = 'payment.settled';

    // Refunds
    case RefundProcessed = 'refund.processed';

    // Chargebacks
    case ChargebackCreated = 'chargeback.created';
    case ChargebackUnderReview = 'chargeback.under_review';
    case ChargebackRepresented = 'chargeback.represented';
    case ChargebackWon = 'chargeback.won';
    case ChargebackLost = 'chargeback.lost';
    case ChargebackAccepted = 'chargeback.accepted';

    // Card tokenization
    case CardRequestCardSaved = 'card_request.card_saved';
    case CardRequestSucceeded = 'card_request.succeeded';
    case CardRequestFailed = 'card_request.failed';
    case CardRequestCardDeleted = 'card_request.card_deleted';

    // Subscriptions
    case SubscriptionCreated = 'subscription.created';
    case SubscriptionRenewed = 'subscription.renewed';
    case SubscriptionPaused = 'subscription.paused';
    case SubscriptionResumed = 'subscription.resumed';
    case SubscriptionCancelled = 'subscription.cancelled';
    case SubscriptionPastDue = 'subscription.past_due';

    // Customers
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case CustomerDeleted = 'customer.deleted';

    // Invoices
    case InvoiceCreated = 'invoice.created';
    case InvoiceDeleted = 'invoice.deleted';

    // Bank transfers
    case BankTransferCreated = 'bank_transfer.created';
    case BankTransferApproved = 'bank_transfer.approved';
    case BankTransferRejected = 'bank_transfer.rejected';

    // Bank accounts (an account you did not add may mean a leaked key)
    case BankAccountCreated = 'bank_account.created';
    case BankAccountUpdated = 'bank_account.updated';
    case BankAccountDeleted = 'bank_account.deleted';

    // Dime Bridge
    case BridgeRequestCreated = 'bridge_request.created';
    case BridgeRequestApproved = 'bridge_request.approved';
    case BridgeRequestDeclined = 'bridge_request.declined';
    case BridgeRequestCancelled = 'bridge_request.cancelled';
    case BridgeRequestExpired = 'bridge_request.expired';
    case BridgeMerchantActivated = 'bridge_merchant.activated';
    case BridgeMerchantUpdated = 'bridge_merchant.updated';
    case BridgeMerchantRevoked = 'bridge_merchant.revoked';
    case BridgeTransferCreated = 'bridge_transfer.created';
    case BridgeTransferFailed = 'bridge_transfer.failed';
    case BridgeTransferReversed = 'bridge_transfer.reversed';
}
