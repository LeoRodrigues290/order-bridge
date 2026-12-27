<?php

namespace App\Panel;

use App\Enums\AuditAction;
use App\Enums\OrderStatus;
use App\Enums\SuggestionStatus;
use App\Http\Requests\ReceiveOrderRequest;
use App\Jobs\DeliverOrder;
use App\Models\Order;
use App\Models\Suggestion;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * What a person can do with an order that stopped. Each action is saved in the audit log.
 *
 * The user is null when the action comes from the command line.
 */
final readonly class OrderActions
{
    /**
     * Tries again without a change, for example after someone fixed the ERP.
     * When the ERP may have the order, the next step is a question to the ERP, not a new delivery.
     */
    public function retry(Order $order, ?User $user): void
    {
        $this->run($order, [OrderStatus::Failed, OrderStatus::NeedsCheck], function (Order $order) use ($user) {
            $order->suggestions()->where('status', SuggestionStatus::Pending)
                ->update(['status' => SuggestionStatus::Rejected, 'decided_at' => now()]);
            $this->log($order, $user, AuditAction::OrderRetried);
            $this->queue($order);
        });
    }

    /**
     * Changes what the ERP gets and sends the order again. The order from the store stays the same.
     */
    public function approve(Order $order, Suggestion $suggestion, ?User $user): void
    {
        $this->run($order, [OrderStatus::Failed], function (Order $order) use ($suggestion, $user) {
            $this->mustBePending($suggestion);

            if ($suggestion->changes === []) {
                throw new DomainException('This suggestion has no change to approve.');
            }

            $payload = $order->payloadToSend();
            $changes = [];
            foreach ($suggestion->changes as $field => $value) {
                $changes[$field] = ['from' => data_get($payload, $field), 'to' => $value];
                data_set($payload, $field, $value);
            }
            if (Validator::make($payload, ReceiveOrderRequest::orderRules())->fails()) {
                throw new DomainException('With this change, the order is not valid.');
            }

            $suggestion->update(['status' => SuggestionStatus::Approved, 'decided_at' => now()]);
            $order->corrected_payload = $payload;
            $this->log($order, $user, AuditAction::SuggestionApproved, $changes);
            $this->queue($order);
        });
    }

    public function reject(Order $order, Suggestion $suggestion, ?User $user): void
    {
        $this->run($order, [OrderStatus::Failed], function (Order $order) use ($suggestion, $user) {
            $this->mustBePending($suggestion);
            $suggestion->update(['status' => SuggestionStatus::Rejected, 'decided_at' => now()]);
            $this->log($order, $user, AuditAction::SuggestionRejected);
        });
    }

    /**
     * The lock on the order makes two actions at the same time impossible.
     *
     * @param  list<OrderStatus>  $allowed
     * @param  callable(Order): void  $action
     */
    private function run(Order $order, array $allowed, callable $action): void
    {
        DB::transaction(function () use ($order, $allowed, $action) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, $allowed, true)) {
                throw new DomainException('This order already changed.');
            }

            $action($order);
        });
    }

    private function mustBePending(Suggestion $suggestion): void
    {
        if ($suggestion->refresh()->status !== SuggestionStatus::Pending) {
            throw new DomainException('Someone already decided about this suggestion.');
        }
    }

    private function queue(Order $order): void
    {
        $order->status = OrderStatus::Pending;
        $order->retried_after_attempt_id = (int) $order->attempts()->max('id');
        $order->save();
        DeliverOrder::dispatch($order->id);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(Order $order, ?User $user, AuditAction $action, array $details = []): void
    {
        $order->auditEvents()->create([
            'user_id' => $user?->id,
            'last_attempt_id' => $order->attempts()->max('id'),
            'action' => $action,
            'details' => $details,
        ]);
    }
}
