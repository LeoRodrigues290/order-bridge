<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeErp;

uses(DatabaseTruncation::class);

it('creates each order once in the ERP with 4 workers', function () {
    $erp = FakeErp::start();

    try {
        $references = array_map(fn (int $i) => "P-{$i}", range(1, 20));
        foreach ($references as $reference) {
            sendOrder(orderPayload(['order_id' => $reference]))->assertCreated();
        }

        Process::pool(function (Pool $pool) use ($erp) {
            foreach (range(1, 4) as $ignored) {
                $pool->path(base_path())
                    ->env(['ERP_URL' => $erp->url, 'DB_DATABASE' => config('database.connections.mysql.database')])
                    ->command([PHP_BINARY, 'artisan', 'queue:work', '--stop-when-empty', '--sleep=0']);
            }
        })->start()->wait()->collect()->each->throw();

        expect($erp->references())->toEqualCanonicalizing($references)
            ->and(Order::where('status', OrderStatus::Delivered)->count())->toBe(20);
    } finally {
        $erp->stop();
        Order::query()->delete();
    }
});
