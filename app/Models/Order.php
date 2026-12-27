<?php

namespace App\Models;

use App\Enums\DeliveryOutcome;
use App\Enums\OrderStatus;
use App\Erp\DeliveryResult;
use App\Jobs\DeliverOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $external_id
 * @property array<string, mixed> $payload
 * @property string $payload_hash
 * @property OrderStatus $status
 * @property string|null $erp_id
 */
final class Order extends Model
{
    protected $fillable = ['external_id', 'payload', 'payload_hash', 'status', 'erp_id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'status' => OrderStatus::class];
    }

    /**
     * @return HasMany<DeliveryAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class);
    }

    /**
     * Saves the order, or returns the saved one when the store sends the same order again.
     *
     * The unique index decides who is first, so two requests at the same time cannot save it twice.
     * The order and its job are saved in one transaction: there is never one without the other.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function receive(array $payload): self
    {
        return DB::transaction(function () use ($payload) {
            $order = self::query()->createOrFirst(
                ['external_id' => $payload['order_id']],
                ['payload' => $payload, 'payload_hash' => self::hash($payload)],
            );

            if ($order->wasRecentlyCreated) {
                DeliverOrder::dispatch($order->id);
            }

            return $order;
        }, attempts: 3);
    }

    /**
     * Saves a mark before the request to the ERP. Returns null when the order must not be sent.
     *
     * An attempt without an outcome means that a process died in the middle. The ERP may have the order, so it stops.
     */
    public function startAttempt(): ?DeliveryAttempt
    {
        return DB::transaction(function () {
            $order = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($order->status !== OrderStatus::Pending) {
                return null;
            }

            if ($order->attempts()->whereNull('outcome')->exists()) {
                $order->update(['status' => OrderStatus::NeedsCheck]);

                return null;
            }

            return $order->attempts()->create();
        }, attempts: 3);
    }

    /**
     * Saves the outcome. Returns the seconds until the next attempt, or null when there is none.
     */
    public function finishAttempt(DeliveryAttempt $attempt, DeliveryResult $result): ?int
    {
        /** @var list<int> $delays */
        $delays = config()->array('erp.retry_delays');
        $delay = $result->outcome === DeliveryOutcome::Unavailable
            ? $delays[$this->attempts()->count() - 1] ?? null
            : null;

        DB::transaction(function () use ($attempt, $result, $delay) {
            $attempt->update([
                'outcome' => $result->outcome,
                'message' => $result->message,
                'http_status' => $result->httpStatus,
                'finished_at' => now(),
            ]);
            $this->update([
                'erp_id' => $result->erpId,
                'status' => match (true) {
                    $delay !== null => OrderStatus::Pending,
                    $result->outcome === DeliveryOutcome::Delivered => OrderStatus::Delivered,
                    $result->outcome === DeliveryOutcome::Unclear => OrderStatus::NeedsCheck,
                    default => OrderStatus::Failed,
                },
            ]);
        }, attempts: 3);

        return $delay === null ? null : max($delay, $result->retryAfter);
    }

    /**
     * Stops an order that has no job anymore, so it does not stay pending forever.
     */
    public function stopAfterError(): void
    {
        if ($this->status === OrderStatus::Pending) {
            $unclear = $this->attempts()->whereNull('outcome')->exists();
            $this->update(['status' => $unclear ? OrderStatus::NeedsCheck : OrderStatus::Failed]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function hasSameContent(array $payload): bool
    {
        return $this->payload_hash === self::hash($payload);
    }

    /**
     * The position of the fields and of the items does not matter.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function hash(array $payload): string
    {
        return hash('sha256', json_encode(Arr::sortRecursive($payload), JSON_THROW_ON_ERROR));
    }
}
