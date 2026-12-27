<?php

use App\Enums\AttemptType;
use App\Enums\OrderStatus;
use App\Models\DeliveryAttempt;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\FakeErp;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->erp = FakeErp::start());
afterEach(fn () => $this->erp->stop());

it('finds the order in the ERP when the answer was lost', function (string $failure) {
    config(['erp.timeout' => 1]);
    $this->erp->failNext($failure);
    sendOrder(orderPayload());

    workUntilDone();

    expect(Order::sole())->status->toBe(OrderStatus::Delivered)->erp_id->toBe('ERP-1')
        ->and($this->erp->references())->toBe(['A-1001']);
})->with([
    'error after the order was created' => 'lost',
    'answer that stops in the middle' => 'cut',
    'answer after the timeout' => 'slow',
]);

it('sends the order again when the ERP does not have it', function () {
    $this->erp->failNext('500');
    sendOrder(orderPayload());

    workUntilDone();

    expect(Order::sole()->status)->toBe(OrderStatus::Delivered)
        ->and($this->erp->references())->toBe(['A-1001'])
        ->and(Order::sole()->attempts()->pluck('type')->all())->toBe([AttemptType::Send, AttemptType::Check, AttemptType::Send]);
});

it('finds the order when the database fails after the ERP created it', function () {
    $broken = false;
    DeliveryAttempt::updating(function () use (&$broken) {
        if (! $broken) {
            $broken = true;
            throw new RuntimeException('The database is down.');
        }
    });
    sendOrder(orderPayload());

    workUntilDone();

    expect($broken)->toBeTrue()
        ->and(Order::sole()->status)->toBe(OrderStatus::Delivered)
        ->and($this->erp->references())->toBe(['A-1001']);
});

it('never loses or repeats an order in a random storm of failures', function (int $seed) {
    $random = new Randomizer(new Mt19937($seed));
    $kinds = ['429', '500', '503', 'lost', 'cut'];
    $this->erp->failNext(...array_map(fn () => $kinds[$random->getInt(0, 4)], range(1, 60)));
    foreach (range(1, 15) as $i) {
        sendOrder(orderPayload(['order_id' => "S-{$i}"]))->assertCreated();
    }

    workUntilDone();

    $times = array_count_values($this->erp->references());
    foreach (Order::all() as $order) {
        // Delivered means once and failed means never. An order that needs a check can be there once, but never twice.
        $expected = match ($order->status) {
            OrderStatus::Delivered => [1],
            OrderStatus::Failed => [0],
            OrderStatus::NeedsCheck => [0, 1],
            OrderStatus::Pending => [],
        };
        expect($times[$order->external_id] ?? 0)->toBeIn($expected, "{$order->external_id} is {$order->status->value}");
    }
})->with([1, 2, 3, 4]);
