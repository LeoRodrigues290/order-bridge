<?php

use App\Enums\DeliveryOutcome;
use App\Erp\ErpClient;
use Illuminate\Support\Facades\Http;

it('sends the order with its number as the reference', function () {
    Http::fake(['*' => Http::response(['id' => 'ERP-7'], 201)]);

    $result = app(ErpClient::class)->createOrder(orderPayload());

    expect($result->outcome)->toBe(DeliveryOutcome::Delivered)->and($result->erpId)->toBe('ERP-7');
    Http::assertSent(fn ($request) => $request->url() === 'http://erp:9000/orders'
        && $request['reference'] === 'A-1001'
        && $request['items'] === orderPayload()['items']
        && ! isset($request['order_id']));
});

it('decides what each answer means', function (int $status, mixed $body, DeliveryOutcome $outcome) {
    Http::fake(['*' => Http::response($body, $status)]);

    expect(app(ErpClient::class)->createOrder(orderPayload())->outcome)->toBe($outcome);
})->with([
    [429, [], DeliveryOutcome::Unavailable],
    [503, [], DeliveryOutcome::Unavailable],
    [400, [], DeliveryOutcome::Refused],
    [401, [], DeliveryOutcome::Refused],
    [422, [], DeliveryOutcome::Refused],
    [408, [], DeliveryOutcome::Unclear],
    [500, [], DeliveryOutcome::Unclear],
    [502, '<html>', DeliveryOutcome::Unclear],
    [504, [], DeliveryOutcome::Unclear],
    [302, [], DeliveryOutcome::Unclear],
    'success without an ERP number' => [200, [], DeliveryOutcome::Unclear],
    'success with a broken body' => [201, '{"id":', DeliveryOutcome::Unclear],
]);

it('can try again when nothing listens on the ERP address', function () {
    config(['erp.url' => 'http://127.0.0.1:1']);

    expect(app(ErpClient::class)->createOrder(orderPayload())->outcome)->toBe(DeliveryOutcome::Unavailable);
});

it('does not know the result when the ERP gets the order and never answers', function () {
    // The system accepts the connection, but no code reads it or answers.
    $server = stream_socket_server('tcp://127.0.0.1:0');
    config(['erp.url' => 'http://'.stream_socket_get_name($server, false), 'erp.timeout' => 1]);

    expect(app(ErpClient::class)->createOrder(orderPayload())->outcome)->toBe(DeliveryOutcome::Unclear);
});

it('asks the ERP if it has the order', function (mixed $body, int $status, DeliveryOutcome $outcome) {
    Http::fake(['http://erp:9000/orders?reference=A-1001' => Http::response($body, $status)]);

    expect(app(ErpClient::class)->findOrder('A-1001')->outcome)->toBe($outcome);
})->with([
    'one' => [[['id' => 'ERP-1', 'reference' => 'A-1001']], 200, DeliveryOutcome::Delivered],
    'none' => [[], 200, DeliveryOutcome::NotFound],
    'two' => [[['id' => 'ERP-1', 'reference' => 'A-1001'], ['id' => 'ERP-2', 'reference' => 'A-1001']], 200, DeliveryOutcome::Repeated],
    'only other orders' => [[['id' => 'ERP-1', 'reference' => 'B-1']], 200, DeliveryOutcome::Unavailable],
    'not a list' => [['message' => 'OK'], 200, DeliveryOutcome::Unavailable],
    'broken body' => ['[', 200, DeliveryOutcome::Unavailable],
    'address not found' => [[], 404, DeliveryOutcome::Unavailable],
    'error' => [[], 500, DeliveryOutcome::Unavailable],
]);
