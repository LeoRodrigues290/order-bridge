<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiveOrderRequest;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

final class ReceiveOrderController
{
    public function __invoke(ReceiveOrderRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->validated();
        $order = Order::receive($payload);

        if (! $order->hasSameContent($payload)) {
            Log::warning('The store sent a different version of a saved order.', ['order_id' => $order->external_id]);

            return response()->json([
                'error' => 'order_conflict',
                'message' => 'This order was already received with different content. The first version was kept.',
            ], 409);
        }

        return response()->json(
            ['order_id' => $order->external_id, 'duplicate' => ! $order->wasRecentlyCreated],
            $order->wasRecentlyCreated ? 201 : 200,
        );
    }
}
