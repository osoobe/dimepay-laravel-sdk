<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Commands;

use Illuminate\Console\Command;
use Spatie\WebhookClient\WebhookClientServiceProvider;

class InstallCommand extends Command
{
    protected $signature = 'dimepay:install';

    protected $description = 'Install the DimePay Laravel SDK — publishes config and prints setup instructions.';

    public function handle(): int
    {
        $this->info('Installing DimePay Laravel SDK...');
        $this->newLine();

        // Publish config
        $this->callSilently('vendor:publish', [
            '--tag' => 'dimepay-config',
            '--force' => false,
        ]);
        $this->line('  <fg=green;options=bold>✓</> Published <fg=cyan>config/dimepay.php</>');

        // Webhook storage table. config/webhook-client.php is NOT needed: the
        // package configures its webhook route itself.
        if (class_exists(WebhookClientServiceProvider::class)) {
            $this->callSilently('vendor:publish', [
                '--provider' => 'Spatie\WebhookClient\WebhookClientServiceProvider',
                '--tag' => 'webhook-client-migrations',
                '--force' => false,
            ]);
            $this->line('  <fg=green;options=bold>✓</> Published webhook migrations');
        }

        $this->newLine();
        $this->line('<fg=yellow;options=bold>Next steps:</>');
        $this->newLine();

        $this->line('  1. Add your DimePay credentials to <fg=cyan>.env</>:');
        $this->newLine();
        $this->line('     <fg=gray>DIMEPAY_ENV=sandbox</>');
        $this->line('     <fg=gray>DIMEPAY_CLIENT_KEY=ck_your_client_key</>');
        $this->line('     <fg=gray>DIMEPAY_SECRET_KEY=sk_your_secret_key</>');
        $this->newLine();
        $this->line('     Then check that DimePay is reachable and accepts them:');
        $this->newLine();
        $this->line('     <fg=gray>php artisan dimepay:ping</>');
        $this->newLine();

        $this->line('  2. Run migrations (creates the <fg=cyan>webhook_calls</> table):');
        $this->newLine();
        $this->line('     <fg=gray>php artisan migrate</>');
        $this->newLine();

        $this->line('  3. Register your webhook endpoint with DimePay (needs a public https:// APP_URL):');
        $this->newLine();
        $this->line('     <fg=gray>php artisan dimepay:webhook:register</>');
        $this->newLine();
        $this->line('     It prints the signing secret once. Add it to <fg=cyan>.env</>:');
        $this->newLine();
        $this->line('     <fg=gray>DIMEPAY_WEBHOOK_SECRET=whsec_...</>');
        $this->newLine();
        $this->line('     Until it is set, every webhook delivery is rejected.');
        $this->newLine();

        $this->line('  4. Run a queue worker. Webhooks are acknowledged immediately and processed on the queue:');
        $this->newLine();
        $this->line('     <fg=gray>php artisan queue:work</>');
        $this->newLine();

        $this->info('DimePay Laravel SDK installed successfully.');
        $this->newLine();
        $this->line('  Docs: <fg=cyan>https://github.com/osoobe/dimepay-laravel-sdk</>');
        $this->newLine();

        return self::SUCCESS;
    }
}
