<?php

use App\Webhooks\Signature;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\artisan;
use function Pest\Laravel\call;
use function Pest\Laravel\travel;

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function orderPayload(array $changes = []): array
{
    return array_replace_recursive([
        'order_id' => 'A-1001',
        'placed_at' => '2026-12-27T10:00:00Z',
        'currency' => 'USD',
        'total_cents' => 11980,
        'customer' => ['name' => 'Ana Smith', 'email' => 'ana@example.com'],
        'items' => [
            ['sku' => 'CABLE-1M', 'quantity' => 2, 'unit_price_cents' => 4990],
            ['sku' => 'PLUG', 'quantity' => 1, 'unit_price_cents' => 2000],
        ],
    ], $changes);
}

/**
 * @param  array<string, mixed>|string  $order
 */
function sendOrder(array|string $order, ?int $timestamp = null, ?string $signature = null): TestResponse
{
    $body = is_string($order) ? $order : json_encode($order, JSON_THROW_ON_ERROR);
    $timestamp ??= now()->getTimestamp();

    return call('POST', '/api/webhooks/orders', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_WEBHOOK_SIGNATURE' => $signature ?? app(Signature::class)->sign($body, $timestamp),
    ], content: $body);
}

/**
 * Runs the jobs that are ready now.
 */
function work(): void
{
    artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
}

/**
 * Runs all jobs until the end. The clock moves forward, so nobody waits for the delays.
 */
function workUntilDone(): void
{
    for ($i = 0; DB::table('jobs')->exists(); $i++) {
        expect($i)->toBeLessThan(100);
        work();
        travel(1)->hours();
    }
}
