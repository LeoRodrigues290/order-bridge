<?php

use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;

// Real processes cannot see an open test transaction, so this test empties the tables instead.
uses(DatabaseTruncation::class);

afterEach(fn () => Order::query()->delete());

/**
 * @param  list<array<string, mixed>>  $orders
 * @return array<int, int> How many times each HTTP status came back.
 */
function sendTogether(array $orders): array
{
    $startAt = (string) (microtime(true) + 3);
    $results = Process::pool(function (Pool $pool) use ($orders, $startAt) {
        foreach ($orders as $order) {
            $pool->path(base_path())
                ->env(['DB_DATABASE' => config('database.connections.mysql.database')])
                ->command([PHP_BINARY, 'tests/Support/receive-order.php', $startAt, json_encode($order)]);
        }
    })->start()->wait();

    $statuses = $results->collect()->map(fn ($result) => $result->throw()->output())->countBy()->all();
    ksort($statuses);

    return $statuses;
}

it('saves one order when the store sends it 8 times at once', function () {
    expect(sendTogether(array_fill(0, 8, orderPayload())))->toBe([200 => 7, 201 => 1])
        ->and(Order::count())->toBe(1);
});

it('accepts one version when 8 different versions arrive at once', function () {
    $orders = array_map(fn (int $total) => orderPayload(['total_cents' => $total]), range(1, 8));

    expect(sendTogether($orders))->toBe([201 => 1, 409 => 7])
        ->and(Order::count())->toBe(1);
});
