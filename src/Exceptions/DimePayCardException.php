<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Exceptions;

/**
 * The card was declined or the charge was rejected (HTTP 402, error type `card_error`).
 */
class DimePayCardException extends DimePayException {}
