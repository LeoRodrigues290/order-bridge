<?php

use App\Enums\OrderStatus;
use App\Jobs\DeliverOrder;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;
use function Pest\Laravel\freezeSecond;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

function work(): void
{
    artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
}

it('sends a new order once, even when the store repeats it', function () {
    Http::fake(['*' => Http::response(['id' => 'ERP-7'], 201)]);
    sendOrder(orderPayload())->assertCreated();
    sendOrder(orderPayload())->assertOk();

    work();

    expect(Order::sole())->status->toBe(OrderStatus::Delivered)->erp_id->toBe('ERP-7');
    Http::assertSentCount(1);
});

it('does not keep an order when its job cannot be saved', function () {
    Event::listen(JobQueueing::class, fn () => throw new RuntimeException('The queue is down.'));

    sendOrder(orderPayload())->assertServerError();

    expect(Order::count())->toBe(0);
});

it('waits and tries again when the ERP is unavailable', function () {
    freezeSecond();
    Http::fakeSequence()->push(status: 503)->push(['id' => 'ERP-7'], 201);
    sendOrder(orderPayload());

    work();
    expect(Order::sole()->status)->toBe(OrderStatus::Pending);

    travel(4)->seconds();
    work();
    Http::assertSentCount(1);

    travel(1)->seconds();
    work();
    expect(Order::sole()->status)->toBe(OrderStatus::Delivered);
    Http::assertSentCount(2);
});

it('waits longer when the ERP asks for it', function () {
    freezeSecond();
    Http::fakeSequence()->push(status: 429, headers: ['Retry-After' => '60'])->push(['id' => 'ERP-7'], 201);
    sendOrder(orderPayload());
    work();

    travel(59)->seconds();
    work();
    Http::assertSentCount(1);

    travel(1)->seconds();
    work();
    Http::assertSentCount(2);
});

it('stops after 5 attempts', function () {
    Http::fake(['*' => Http::response(status: 503)]);
    sendOrder(orderPayload());

    foreach (range(1, 8) as $ignored) {
        work();
        travel(1)->hours();
    }

    expect(Order::sole()->status)->toBe(OrderStatus::Failed)
        ->and(Order::sole()->attempts()->count())->toBe(5)
        ->and(DB::table('jobs')->count())->toBe(0);
    Http::assertSentCount(5);
});

it('does not try again after a final answer', function (int $status, OrderStatus $expected) {
    Http::fake(['*' => Http::response(['message' => 'Reason from the ERP.'], $status)]);
    sendOrder(orderPayload());

    work();
    travel(1)->hours();
    work();

    expect(Order::sole()->status)->toBe($expected)
        ->and(Order::sole()->attempts()->sole())->message->toBe('Reason from the ERP.')->http_status->toBe($status);
    Http::assertSentCount(1);
})->with([
    'refused' => [422, OrderStatus::Failed],
    'unclear' => [500, OrderStatus::NeedsCheck],
]);

it('does not send again when a worker died during an attempt', function () {
    Http::fake();
    sendOrder(orderPayload());
    Order::sole()->startAttempt();

    work();

    expect(Order::sole()->status)->toBe(OrderStatus::NeedsCheck);
    Http::assertNothingSent();
});

it('does not leave an order pending when its job is lost to an error', function (bool $started, OrderStatus $expected) {
    sendOrder(orderPayload());
    $started && Order::sole()->startAttempt();

    new DeliverOrder(Order::sole()->id)->failed(new RuntimeException);

    expect(Order::sole()->status)->toBe($expected);
})->with([
    'before the request' => [false, OrderStatus::Failed],
    'during the request' => [true, OrderStatus::NeedsCheck],
]);
