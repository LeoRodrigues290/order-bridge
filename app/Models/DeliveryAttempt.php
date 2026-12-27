<?php

namespace App\Models;

use App\Enums\AttemptType;
use App\Enums\DeliveryOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One request to the ERP about an order. It is saved before the request, without an outcome.
 *
 * @property AttemptType $type
 * @property DeliveryOutcome|null $outcome Null while it runs, or when the process died.
 * @property string|null $message
 * @property int|null $http_status
 * @property Carbon|null $finished_at
 */
final class DeliveryAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['type', 'outcome', 'message', 'http_status', 'finished_at'];

    protected function casts(): array
    {
        return ['type' => AttemptType::class, 'outcome' => DeliveryOutcome::class, 'finished_at' => 'datetime'];
    }
}
