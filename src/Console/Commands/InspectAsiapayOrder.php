<?php

declare(strict_types=1);

namespace LeviLabs\LaravelAsiapay\Console\Commands;

use Illuminate\Console\Command;
use LeviLabs\LaravelAsiapay\Contracts\AsiapayPaymentServiceContract;

class InspectAsiapayOrder extends Command
{
    protected $signature = 'asiapay:inspect {merch_order_id} {--merchant=}';

    protected $description = 'Query one AsiaPay order and print the raw response and its signature check (debugging).';

    public function handle(AsiapayPaymentServiceContract $payments): int
    {
        $merchant = $this->option('merchant');
        $merchOrderId = $this->argument('merch_order_id');

        if (! is_string($merchOrderId) || $merchOrderId === '') {
            $this->error('Pass the merch_order_id (payment_session_id on the order).');

            return self::INVALID;
        }

        $result = $payments->inspectOrder(
            $merchOrderId,
            is_string($merchant) && $merchant !== '' ? $merchant : null,
        );

        if ($result['error'] !== null) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        $this->line('<info>Response</info>');
        $this->line((string) json_encode($result['response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->newLine();
        $this->line('<info>Signature check</info>');
        $this->line((string) json_encode($result['signature'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
