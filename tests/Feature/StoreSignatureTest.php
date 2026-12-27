<?php

use App\Models\Order;
use App\Webhooks\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

afterEach(fn () => expect(Order::count())->toBe(0));

it('refuses a wrong or missing signature', function (string $signature) {
    sendOrder(orderPayload(), signature: $signature)->assertUnauthorized();
})->with(['wrong' => 'abc', 'missing' => '']);

it('refuses a body that changed after the signature', function () {
    $now = now()->getTimestamp();
    $signature = app(Signature::class)->sign(json_encode(orderPayload()), $now);

    sendOrder(orderPayload(['total_cents' => 1]), $now, $signature)->assertUnauthorized();
});

it('refuses an old request, or a request from the future', function (int $seconds) {
    sendOrder(orderPayload(), now()->getTimestamp() + $seconds)->assertUnauthorized();
})->with([-301, 301]);

it('refuses an old signature with a new date', function () {
    $signature = app(Signature::class)->sign(json_encode(orderPayload()), now()->getTimestamp() - 301);

    sendOrder(orderPayload(), signature: $signature)->assertUnauthorized();
});

it('refuses everything when the secret is not configured', function () {
    config(['store.webhook_secret' => null]);

    sendOrder(orderPayload())->assertUnauthorized();
});
