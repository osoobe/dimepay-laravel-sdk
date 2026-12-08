<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Support;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Osoobe\DimePay\Exceptions\DimePayException;

/**
 * Signs the order claims for the Dime Web SDK 2.x payment page
 * (`POST /orders/sdk` takes them as `data`, a JWT signed with your secret key).
 *
 * API requests themselves are not signed: v2 authenticates with
 * `X-Dime-Client` + `Authorization: Bearer`.
 */
class JwtSigner
{
    private string $secretKey;

    private string $algorithm;

    private int $ttl;

    public function __construct(array $config = [])
    {
        $this->secretKey = $config['secret_key'] ?? '';
        $this->algorithm = $config['jwt']['algorithm'] ?? 'HS256';
        $this->ttl = $config['jwt']['ttl'] ?? 3600;
    }

    /**
     * Sign an array payload and return a JWT string.
     */
    public function sign(array $payload): string
    {
        if (empty($this->secretKey)) {
            throw new DimePayException('DimePay secret_key is not set. Check your dimepay config.');
        }

        $now = time();

        $claims = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + $this->ttl,
        ]);

        return JWT::encode($claims, $this->secretKey, $this->algorithm);
    }

    /**
     * Decode and verify a JWT string.
     */
    public function decode(string $token): array
    {
        if (empty($this->secretKey)) {
            throw new DimePayException('DimePay secret_key is not set. Check your dimepay config.');
        }

        $decoded = JWT::decode($token, new Key($this->secretKey, $this->algorithm));

        return (array) $decoded;
    }
}
