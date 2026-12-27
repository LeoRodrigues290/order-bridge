<?php

namespace App\Console\Commands;

use App\Webhooks\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

final class SendDemoOrder extends Command
{
    protected $signature = 'demo:send-order {id : Order number, for example A-1001} {--price=4990 : Unit price in cents} {--total= : Total in cents, to send a wrong one} {--sku=CABLE-1M : Product code} {--customer=Demo Customer : Customer name}';

    protected $description = 'Act as the store: send a signed order to this app';

    public function handle(Signature $signature): int
    {
        $price = (int) $this->option('price');
        $body = json_encode([
            'order_id' => $this->argument('id'),
            'placed_at' => '2026-12-27T10:00:00Z',
            'currency' => 'USD',
            'total_cents' => (int) ($this->option('total') ?? 2 * $price),
            'customer' => ['name' => $this->option('customer'), 'email' => 'customer@example.com'],
            'items' => [['sku' => $this->option('sku'), 'quantity' => 2, 'unit_price_cents' => $price]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();

        // Port 8000 is the port inside the container, even when APP_PORT changes the one outside.
        $response = Http::acceptJson()
            ->withHeaders([
                Signature::TIMESTAMP_HEADER => (string) $timestamp,
                Signature::HEADER => $signature->sign($body, $timestamp),
            ])
            ->withBody($body, 'application/json')
            ->post('http://localhost:8000/api/webhooks/orders');

        $this->line("HTTP {$response->status()} {$response->body()}");

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
