<?php

namespace App\Models;

use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a person did to an order. Rows are only added, never changed.
 *
 * @property int $id
 * @property int|null $user_id Null when the action came from the command line.
 * @property int|null $last_attempt_id
 * @property AuditAction $action
 * @property array<string, mixed> $details
 * @property Carbon $created_at
 * @property-read User|null $user
 */
final class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'last_attempt_id', 'action', 'details'];

    protected function casts(): array
    {
        return ['action' => AuditAction::class, 'details' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
