<?php

namespace App\Billing;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:billing:paypal-setup', 'Create the PayPal product, the billing plans and (with --webhook-url) the webhook for the current PAYPAL_ENV')]
final class PayPalSetupCommand
{
    public function __construct(private readonly BillingService $billing, private readonly PayPalClient $paypal)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Public URL of the webhook endpoint, such as https://ecohax.com/api/v1/billing/paypal/webhook', 'webhook-url')] ?string $webhookUrl = null,
    ): int {
        if (!$this->paypal->hasKeys()) {
            $io->error('PAYPAL_CLIENT_ID and PAYPAL_CLIENT_SECRET are not set.');

            return Command::FAILURE;
        }
        $io->writeln('PayPal environment: '.$this->paypal->env());
        try {
            $io->writeln($this->billing->setupCatalog());
            if (null !== $webhookUrl) {
                if (!str_starts_with($webhookUrl, 'https://')) {
                    $io->error('PayPal only delivers webhooks to an https URL.');

                    return Command::FAILURE;
                }
                $io->writeln('Webhook id for '.$webhookUrl.': '.$this->paypal->ensureWebhook($webhookUrl));
                $io->writeln('Put the webhook id in PAYPAL_WEBHOOK_ID and restart the API.');
            }
        } catch (PayPalException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->writeln($this->billing->enabled() ? 'Payments are enabled.' : 'Payments are not enabled yet.');
        $io->writeln('PayPal sends members back to '.$this->billing->returnPage().' (from PUBLIC_URL).');
        if (!$this->paypal->hasWebhookId()) {
            $io->writeln('PAYPAL_WEBHOOK_ID is not set: renewals and cancellations made in PayPal are not received.');
        }

        return Command::SUCCESS;
    }
}
