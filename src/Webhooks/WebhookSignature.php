<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

/**
 * DimePay v2 webhook signatures.
 *
 * Every delivery carries `X-Dime-Signature: v1=<hex>`, where `<hex>` is the
 * HMAC-SHA256 of the raw request body keyed with the endpoint's
 * `signing_secret`. Only the body is signed: the `X-Dime-*` headers are not,
 * so never trust them over the body.
 *
 * @see https://docs.dimepay.net/apis/v2/dime-v2/webhooks-guide
 */
final class WebhookSignature
{
    public const HEADER = 'X-Dime-Signature';

    public const SCHEME = 'v1';

    /**
     * The header value DimePay would send for this body and secret.
     * Useful for signing fixtures in your own tests.
     */
    public static function sign(string $payload, string $secret): string
    {
        return self::SCHEME.'='.hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Whether `$header` is a valid signature of `$payload` under any of `$secrets`.
     *
     * Fails closed: no usable secret, or no `v1=` signature in the header,
     * means the delivery is rejected.
     *
     * @param  array<int, string|null>  $secrets  the current secret, plus the previous one while rotating
     */
    public static function verify(string $payload, ?string $header, array $secrets): bool
    {
        $signatures = self::parse($header ?? '');
        $secrets = array_filter($secrets, fn ($secret) => is_string($secret) && $secret !== '');

        if ($signatures === [] || $secrets === []) {
            return false;
        }

        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $payload, $secret);

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Extract the `v1` hex digests from a header such as `v1=abc…`.
     * Tolerates several comma-separated values; ignores other schemes.
     *
     * @return array<int, string>
     */
    public static function parse(string $header): array
    {
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$scheme, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($scheme === self::SCHEME && preg_match('/^[0-9a-f]{64}$/i', $value) === 1) {
                $signatures[] = strtolower($value);
            }
        }

        return $signatures;
    }
}
