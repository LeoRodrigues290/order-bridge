<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * @property int $id
 * @property string $external_id
 * @property array<string, mixed> $payload
 * @property string $payload_hash
 */
final class Order extends Model
{
    protected $fillable = ['external_id', 'payload', 'payload_hash'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /**
     * Saves the order, or returns the saved one when the store sends the same order again.
     *
     * The unique index decides who is first, so two requests at the same time cannot save it twice.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function receive(array $payload): self
    {
        return self::query()->createOrFirst(
            ['external_id' => $payload['order_id']],
            ['payload' => $payload, 'payload_hash' => self::hash($payload)],
        );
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
