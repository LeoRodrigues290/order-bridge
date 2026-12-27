<?php

namespace App\Models;

use App\Enums\FailureCause;
use App\Enums\SuggestionStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * What the AI thinks about a refused order. It changes nothing until a person approves it.
 *
 * @property int $id
 * @property int $delivery_attempt_id
 * @property string $model
 * @property FailureCause $cause
 * @property string $explanation
 * @property array<string, string|int> $changes New values by field, for example ["items.0.sku" => "CABLE-1M"].
 * @property SuggestionStatus $status
 */
final class Suggestion extends Model
{
    protected $fillable = ['delivery_attempt_id', 'model', 'cause', 'explanation', 'changes', 'status', 'decided_at'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'cause' => FailureCause::class,
            'changes' => 'array',
            'status' => SuggestionStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
