<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Osoobe\DimePay\Contracts\WebhookServiceInterface;
use Osoobe\DimePay\Data\Webhooks\CreateWebhookEndpointData;
use Osoobe\DimePay\Exceptions\DimePayException;

class RegisterWebhookCommand extends Command
{
    protected $signature = 'dimepay:webhook:register
        {url? : HTTPS URL DimePay should POST events to (defaults to this app\'s DimePay webhook route)}
        {--event=* : Only receive this event type; repeat for several. Omit to receive every event}
        {--description= : A label for the endpoint}';

    protected $description = 'Register a DimePay v2 webhook endpoint and print its signing secret (shown only once).';

    public function handle(WebhookServiceInterface $webhooks): int
    {
        $url = (string) ($this->argument('url') ?: $this->defaultUrl());

        if (!str_starts_with($url, 'https://')) {
            $this->error("DimePay only delivers to public https:// URLs. Got: {$url}");
            $this->line('Pass the URL explicitly, or set APP_URL to your public https:// address.');

            return self::FAILURE;
        }

        $events = array_values(array_filter((array) $this->option('event')));

        try {
            $endpoint = $webhooks->createEndpoint(new CreateWebhookEndpointData(
                url: $url,
                description: $this->option('description') ?: null,
                enabledEvents: $events === [] ? null : $events,
            ));
        } catch (DimePayException $e) {
            $this->error('DimePay rejected the endpoint: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Webhook endpoint registered.');
        $this->newLine();
        $this->line("  Token:  <fg=cyan>{$endpoint->token}</>");
        $this->line("  URL:    <fg=cyan>{$endpoint->url}</>");
        $this->line('  Events: <fg=cyan>'.($endpoint->enabledEvents ? implode(', ', $endpoint->enabledEvents) : 'all').'</>');
        $this->newLine();

        if ($endpoint->signingSecret === null) {
            $this->warn('DimePay did not return a signing secret. Rotate it with DimePay::webhooks()->rotateSecret(\''.$endpoint->token.'\').');

            return self::FAILURE;
        }

        $this->warn('Store this signing secret now. DimePay will not show it again:');
        $this->newLine();
        $this->line("     DIMEPAY_WEBHOOK_SECRET={$endpoint->signingSecret}");
        $this->newLine();
        $this->line('Until it is set, every delivery is rejected (DimePay retries for about 3 days).');

        return self::SUCCESS;
    }

    private function defaultUrl(): string
    {
        if (Route::has('webhook-client-dimepay')) {
            return route('webhook-client-dimepay');
        }

        return url(trim((string) config('dimepay.routes.prefix', 'dimepay'), '/').'/webhook');
    }
}
