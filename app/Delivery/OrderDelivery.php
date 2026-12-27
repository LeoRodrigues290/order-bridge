<?php

namespace App\Delivery;

use App\Ai\FailureAnalyst;
use App\Enums\AttemptType;
use App\Enums\DeliveryOutcome;
use App\Enums\OrderStatus;
use App\Erp\DeliveryResult;
use App\Erp\ErpClient;
use App\Jobs\SuggestFix;
use App\Models\DeliveryAttempt;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Takes one order to the ERP, one step at a time.
 *
 * After an unclear result, the next step is always a check. The order is sent again only if the ERP does not have it.
 */
final readonly class OrderDelivery
{
    public function __construct(private ErpClient $erp) {}

    /**
     * Runs the next step. Returns the seconds to wait for the one after it, or null when there is none.
     */
    public function runNextStep(Order $order): ?int
    {
        $attempt = $this->start($order);

        if ($attempt === null) {
            return null;
        }

        return $this->finish($order, $attempt, match ($attempt->type) {
            AttemptType::Send => $this->erp->createOrder($order->payloadToSend()),
            AttemptType::Check => $this->erp->findOrder($order->external_id),
        });
    }

    /**
     * Stops an order that has no job anymore, so it does not stay pending forever.
     */
    public function stopAfterError(Order $order): void
    {
        if ($order->status === OrderStatus::Pending) {
            $order->update(['status' => $this->nextType($order) === AttemptType::Check
                ? OrderStatus::NeedsCheck
                : OrderStatus::Failed]);
        }
    }

    /**
     * Saves the attempt before the request, so a new worker can see that an old one died in the middle.
     */
    private function start(Order $order): ?DeliveryAttempt
    {
        return DB::transaction(function () use ($order) {
            if (Order::query()->lockForUpdate()->findOrFail($order->id)->status !== OrderStatus::Pending) {
                return null;
            }

            $type = $this->nextType($order);
            $order->attempts()->whereNull('outcome')->update([
                'outcome' => DeliveryOutcome::Unclear,
                'message' => 'The worker stopped before it saved the result.',
            ]);

            return $order->attempts()->create(['type' => $type]);
        }, attempts: 3);
    }

    private function nextType(Order $order): AttemptType
    {
        $last = $order->attempts()->latest('id')->first();

        return match (true) {
            $last === null,
            // A refused order comes back here only after a person approved a change.
            in_array($last->outcome, [DeliveryOutcome::NotFound, DeliveryOutcome::Refused], true) => AttemptType::Send,
            $last->outcome === DeliveryOutcome::Unavailable => $last->type,
            default => AttemptType::Check,
        };
    }

    private function finish(Order $order, DeliveryAttempt $attempt, DeliveryResult $result): ?int
    {
        [$status, $delay] = $this->decide($order, $attempt->type, $result);

        DB::transaction(function () use ($order, $attempt, $result, $status) {
            $attempt->update([
                'outcome' => $result->outcome,
                'message' => $result->message,
                'http_status' => $result->httpStatus,
                'finished_at' => now(),
            ]);
            $order->update(['status' => $status, 'erp_id' => $result->erpId]);

            if ($result->outcome === DeliveryOutcome::Refused && FailureAnalyst::isEnabled()) {
                SuggestFix::dispatch($order->id, $attempt->id);
            }
        }, attempts: 3);

        return $delay;
    }

    /**
     * @return array{OrderStatus, int|null} The new status, and the seconds until the next step.
     */
    private function decide(Order $order, AttemptType $type, DeliveryResult $result): array
    {
        /** @var list<int> $delays */
        $delays = config()->array('erp.retry_delays');
        // An approved change starts a new count.
        $lastRefused = $order->attempts()->where('outcome', DeliveryOutcome::Refused)->max('id') ?? 0;
        $sent = $order->attempts()->where('type', AttemptType::Send)->where('id', '>', $lastRefused)->count();
        $wait = fn (int $seconds): array => [OrderStatus::Pending, max($seconds, $result->retryAfter)];

        return match ($result->outcome) {
            DeliveryOutcome::Delivered => [OrderStatus::Delivered, null],
            DeliveryOutcome::Refused => [OrderStatus::Failed, null],
            DeliveryOutcome::Repeated => [OrderStatus::NeedsCheck, null],
            DeliveryOutcome::Unclear => $wait(config()->integer('erp.check_delay')),
            DeliveryOutcome::NotFound => $sent <= count($delays) ? $wait(0) : [OrderStatus::Failed, null],
            DeliveryOutcome::Unavailable => $type === AttemptType::Send
                ? (isset($delays[$sent - 1]) ? $wait($delays[$sent - 1]) : [OrderStatus::Failed, null])
                : (isset($delays[$this->checksInARow($order) - 1])
                    ? $wait($delays[$this->checksInARow($order) - 1])
                    : [OrderStatus::NeedsCheck, null]),
        };
    }

    private function checksInARow(Order $order): int
    {
        $lastSend = $order->attempts()->where('type', AttemptType::Send)->max('id');

        return $order->attempts()->where('id', '>', $lastSend)->count();
    }
}
