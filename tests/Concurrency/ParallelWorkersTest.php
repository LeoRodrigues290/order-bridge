<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

uses(DatabaseTruncation::class);

it('creates each order once in the ERP with 4 workers', function () {
    $database = tempnam(sys_get_temp_dir(), 'erp');
    $url = 'http://127.0.0.1:9100';
    $erp = Process::path(base_path())->env(['ERP_DATABASE' => $database])
        ->start([PHP_BINARY, '-S', '127.0.0.1:9100', 'simulators/erp.php']);

    try {
        retry(50, fn () => Http::get("{$url}/orders")->throw(), 100);
        $references = array_map(fn (int $i) => "P-{$i}", range(1, 20));
        foreach ($references as $reference) {
            sendOrder(orderPayload(['order_id' => $reference]))->assertCreated();
        }

        Process::pool(function (Pool $pool) use ($url) {
            foreach (range(1, 4) as $ignored) {
                $pool->path(base_path())
                    ->env(['ERP_URL' => $url, 'DB_DATABASE' => config('database.connections.mysql.database')])
                    ->command([PHP_BINARY, 'artisan', 'queue:work', '--stop-when-empty', '--sleep=0']);
            }
        })->start()->wait()->collect()->each->throw();

        $created = Http::get("{$url}/orders")->collect()->pluck('reference')->sort(SORT_NATURAL)->values()->all();
        expect($created)->toBe($references)
            ->and(Order::where('status', OrderStatus::Delivered)->count())->toBe(20);
    } finally {
        $erp->stop();
        unlink($database);
        DB::table('delivery_attempts')->delete();
        Order::query()->delete();
    }
});
