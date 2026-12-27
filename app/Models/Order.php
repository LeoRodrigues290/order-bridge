<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Jobs\DeliverOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $external_id
 * @property array<string, mixed> $payload
 * @property array<string, mixed>|null $corrected_payload
 * @property string $payload_hash
 * @property OrderStatus $status
 * @property string|null $erp_id
 * @property int $retried_after_attempt_id
 * @property-read DeliveryAttempt|null $lastAttempt
 */
final class Order extends Model
{
    protected $fillable = ['external_id', 'payload', 'corrected_payload', 'payload_hash', 'status', 'erp_id'];

    protected $attributes = ['status' => 'pending', 'retried_after_attempt_id' => 0];

    protected function casts(): array
    {
        return ['payload' => 'array', 'corrected_payload' => 'array', 'status' => OrderStatus::class];
    }

    /**
     * @return HasMany<DeliveryAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class);
    }

    /**
     * @return HasOne<DeliveryAttempt, $this>
     */
    public function lastAttempt(): HasOne
    {
        return $this->hasOne(DeliveryAttempt::class)->latestOfMany();
    }

    /**
     * @return HasMany<AuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class);
    }

    /**
     * @return HasMany<Suggestion, $this>
     */
    public function suggestions(): HasMany
    {
        return $this->hasMany(Suggestion::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadToSend(): array
    {
        return $this->corrected_payload ?? $this->payload;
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
