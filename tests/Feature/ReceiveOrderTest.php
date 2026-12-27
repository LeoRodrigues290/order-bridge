<?php

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('saves a new order', function () {
    sendOrder(orderPayload())->assertCreated()->assertExactJson(['order_id' => 'A-1001', 'duplicate' => false]);

    expect(Order::sole()->external_id)->toBe('A-1001')
        ->and(Order::sole()->payload)->toEqual(orderPayload());
});

it('ignores the same order when it arrives again', function () {
    sendOrder(orderPayload())->assertCreated();
    sendOrder(orderPayload())->assertOk()->assertExactJson(['order_id' => 'A-1001', 'duplicate' => true]);

    expect(Order::count())->toBe(1);
});

it('does not see a change when only the position of fields or items is different', function () {
    $order = orderPayload();
    sendOrder($order)->assertCreated();

    $order['items'] = array_reverse($order['items']);
    sendOrder(array_reverse($order))->assertOk();
});

it('refuses an order with new content and keeps the first version', function (array $change) {
    Log::spy();
    sendOrder(orderPayload())->assertCreated();

    sendOrder(orderPayload($change))->assertConflict()->assertJsonPath('error', 'order_conflict');

    expect(Order::sole()->payload)->toEqual(orderPayload());
    Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $context === ['order_id' => 'A-1001']);
})->with([
    'total' => [['total_cents' => 1]],
    'quantity of one item' => [['items' => [1 => ['quantity' => 3]]]],
    'one more item' => [['items' => [2 => ['sku' => 'NEW', 'quantity' => 1, 'unit_price_cents' => 1]]]],
    'customer' => [['customer' => ['email' => 'other@example.com']]],
]);

it('treats upper and lower case order numbers as different orders', function () {
    sendOrder(orderPayload(['order_id' => 'A-1001']))->assertCreated();
    sendOrder(orderPayload(['order_id' => 'a-1001']))->assertCreated();

    expect(Order::count())->toBe(2);
});

it('ignores fields that it does not know', function () {
    sendOrder(orderPayload(['gift_note' => 'Hello', 'customer' => ['phone' => '1']]))->assertCreated();
    sendOrder(orderPayload())->assertOk();

    expect(Order::sole()->payload)->toEqual(orderPayload());
});

it('refuses an order with invalid data', function (array $change, string $field) {
    sendOrder(orderPayload($change))->assertUnprocessable()->assertJsonValidationErrorFor($field);

    expect(Order::count())->toBe(0);
})->with([
    'no order number' => [['order_id' => null], 'order_id'],
    'order number with a space inside' => [['order_id' => 'A 1'], 'order_id'],
    'number sent as text' => [['total_cents' => '11980'], 'total_cents'],
    'price with decimals' => [['total_cents' => 119.8], 'total_cents'],
    'negative price' => [['items' => [['unit_price_cents' => -1]]], 'items.0.unit_price_cents'],
    'zero quantity' => [['items' => [['quantity' => 0]]], 'items.0.quantity'],
    'date without time zone' => [['placed_at' => '2026-12-27T10:00:00'], 'placed_at'],
]);

it('refuses a body that is not JSON', function () {
    sendOrder('{"order_id":')->assertUnprocessable();
});
