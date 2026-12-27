<?php

use App\Enums\AttemptType;
use App\Enums\OrderStatus;
use App\Jobs\DeliverOrder;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\freezeSecond;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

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

it('does not try again when the ERP refuses the order', function () {
    Http::fake(['*' => Http::response(['message' => 'Reason from the ERP.'], 422)]);
    sendOrder(orderPayload());

    work();
    travel(1)->hours();
    work();

    expect(Order::sole()->status)->toBe(OrderStatus::Failed)
        ->and(Order::sole()->attempts()->sole())->message->toBe('Reason from the ERP.')->http_status->toBe(422);
    Http::assertSentCount(1);
});

it('stops and calls a person when it cannot ask the ERP', function () {
    Http::fake(fn ($request) => Http::response(status: $request->method() === 'POST' ? 500 : 503));
    sendOrder(orderPayload());

    workUntilDone();

    expect(Order::sole()->status)->toBe(OrderStatus::NeedsCheck);
    Http::assertSentCount(6); // 1 order and 5 questions
});

it('stops and calls a person when the ERP has the order twice', function () {
    Http::fake(fn ($request) => $request->method() === 'POST' ? Http::response(status: 500) : Http::response([
        ['id' => 'ERP-1', 'reference' => 'A-1001'],
        ['id' => 'ERP-2', 'reference' => 'A-1001'],
    ]));
    sendOrder(orderPayload());

    workUntilDone();

    expect(Order::sole()->status)->toBe(OrderStatus::NeedsCheck);
    Http::assertSentCount(2);
});

it('stops after 5 deliveries that the ERP never creates', function () {
    Http::fake(fn ($request) => $request->method() === 'POST' ? Http::response(status: 500) : Http::response([]));
    sendOrder(orderPayload());

    workUntilDone();

    expect(Order::sole()->status)->toBe(OrderStatus::Failed);
    Http::assertSentCount(10); // Each order is followed by a question.
});

it('waits 30 seconds before it asks the ERP', function () {
    freezeSecond();
    Http::fake(['*' => Http::response(status: 500)]);
    sendOrder(orderPayload());
    work();

    travel(29)->seconds();
    work();
    Http::assertSentCount(1);

    travel(1)->seconds();
    work();
    Http::assertSentCount(2);
});

it('does not leave an order pending when its job is lost to an error', function (bool $started, OrderStatus $expected) {
    sendOrder(orderPayload());
    $started && Order::sole()->attempts()->create(['type' => AttemptType::Send]);

    new DeliverOrder(Order::sole()->id)->failed(new RuntimeException);

    expect(Order::sole()->status)->toBe($expected);
})->with([
    'before the request' => [false, OrderStatus::Failed],
    'during the request' => [true, OrderStatus::NeedsCheck],
]);
