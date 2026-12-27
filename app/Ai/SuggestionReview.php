<?php

namespace App\Ai;

use App\Enums\OrderStatus;
use App\Enums\SuggestionStatus;
use App\Http\Requests\ReceiveOrderRequest;
use App\Jobs\DeliverOrder;
use App\Models\Order;
use App\Models\Suggestion;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The decision of a person about a suggestion.
 */
final readonly class SuggestionReview
{
    /**
     * Changes what the ERP gets and sends the order again. The order from the store stays the same.
     */
    public function approve(Order $order, Suggestion $suggestion): void
    {
        $this->decide($order, $suggestion, function (Order $order) use ($suggestion) {
            if ($suggestion->changes === []) {
                throw new DomainException('This suggestion has no change to approve.');
            }

            $payload = $order->payloadToSend();
            foreach ($suggestion->changes as $field => $value) {
                data_set($payload, $field, $value);
            }
            if (Validator::make($payload, ReceiveOrderRequest::orderRules())->fails()) {
                throw new DomainException('With this change, the order is not valid.');
            }

            $suggestion->update(['status' => SuggestionStatus::Approved, 'decided_at' => now()]);
            $order->update(['corrected_payload' => $payload, 'status' => OrderStatus::Pending]);
            DeliverOrder::dispatch($order->id);
        });
    }

    public function reject(Order $order, Suggestion $suggestion): void
    {
        $this->decide($order, $suggestion, fn () => $suggestion->update([
            'status' => SuggestionStatus::Rejected,
            'decided_at' => now(),
        ]));
    }

    /**
     * The lock on the order makes two decisions at the same time impossible.
     *
     * @param  callable(Order): mixed  $change
     */
    private function decide(Order $order, Suggestion $suggestion, callable $change): void
    {
        DB::transaction(function () use ($order, $suggestion, $change) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $suggestion->refresh();

            if ($order->status !== OrderStatus::Failed || $suggestion->status !== SuggestionStatus::Pending) {
                throw new DomainException('This order or suggestion already changed.');
            }

            $change($order);
        });
    }
}
