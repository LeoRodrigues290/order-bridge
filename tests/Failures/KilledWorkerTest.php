<?php

use App\Enums\OrderStatus;
use App\Models\DeliveryAttempt;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Process;
use Tests\Support\FakeErp;

use function Pest\Laravel\travel;

// The worker is another process, so it cannot see an open test transaction.
uses(DatabaseTruncation::class);

it('finds the order when the worker was killed during the request', function () {
    $erp = FakeErp::start();

    try {
        $erp->failNext('slow');
        sendOrder(orderPayload());
        $worker = Process::path(base_path())
            ->env(['ERP_URL' => $erp->url, 'DB_DATABASE' => config('database.connections.mysql.database')])
            ->start([PHP_BINARY, 'artisan', 'queue:work', '--once']);

        retry(100, fn () => DeliveryAttempt::sole(), 50);
        usleep(300_000); // The attempt is saved right before the request, so give the request time to leave.
        $worker->signal(SIGKILL);
        $worker->wait();

        // Nobody waits for the answer anymore, but the ERP still creates the order.
        expect(DeliveryAttempt::sole()->outcome)->toBeNull()
            ->and($erp->references())->toBe(['A-1001']);

        // Another worker can take the job 90 seconds after the first one started.
        travel(80)->seconds();
        work();
        expect(Order::sole()->status)->toBe(OrderStatus::Pending);

        travel(10)->seconds();
        work();
        expect(Order::sole()->status)->toBe(OrderStatus::Delivered)
            ->and($erp->references())->toBe(['A-1001']);
    } finally {
        $erp->stop();
        Order::query()->delete();
    }
});
