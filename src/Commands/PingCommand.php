<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Commands;

use Illuminate\Console\Command;
use Osoobe\DimePay\DimePayManager;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayException;

class PingCommand extends Command
{
    protected $signature = 'dimepay:ping';

    protected $description = 'Check that DimePay is reachable and that it accepts your API keys.';

    public function handle(DimePayManager $dimepay): int
    {
        $environment = (string) config('dimepay.environment', 'sandbox');

        try {
            $status = $dimepay->ping();
        } catch (DimePayException $e) {
            $this->error("Could not reach DimePay ({$environment}): {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->info("DimePay {$environment} is reachable (API ".($status['version'] ?? 'version unknown').').');

        $clientKey = (string) config('dimepay.client_key');

        if ($clientKey === '' || (string) config('dimepay.secret_key') === '') {
            $this->error('Set DIMEPAY_CLIENT_KEY and DIMEPAY_SECRET_KEY to check your keys.');

            return self::FAILURE;
        }

        try {
            // Needs only `read` on the `payment` scope, and reads no merchant data.
            $dimepay->webhooks()->eventTypes();
        } catch (DimePayAuthException $e) {
            $this->error('DimePay rejected your keys: '.$e->getMessage());
            $this->line($e->getStatus() === 403
                ? 'The key needs the payment scope: read for GET requests, write for everything else.'
                : "The client key and secret key must be a matching pair. A key works only in the environment that issued it, and this app uses {$environment} (DIMEPAY_ENV).");

            return self::FAILURE;
        } catch (DimePayException $e) {
            $this->error('Could not check your keys: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('DimePay accepted your keys (client key '.$this->mask($clientKey).').');

        return self::SUCCESS;
    }

    private function mask(string $key): string
    {
        return strlen($key) > 10 ? substr($key, 0, 3).'…'.substr($key, -4) : '…';
    }
}
