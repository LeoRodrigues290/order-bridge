<?php

namespace App\Http\Resources;

use App\Enums\SuggestionStatus;
use App\Models\AuditEvent;
use App\Models\DeliveryAttempt;
use App\Models\Order;
use App\Models\Suggestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
final class OrderResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = $this->payloadToSend();

        return [
            'number' => $this->external_id,
            'status' => $this->status,
            'erp_number' => $this->erp_id,
            'received_at' => $this->created_at,
            'customer' => data_get($payload, 'customer.name'),
            'currency' => $payload['currency'],
            'total_cents' => $payload['total_cents'],
            'last_message' => $this->lastAttempt?->message,
            'items' => $this->whenLoaded('attempts', fn () => $payload['items']),
            'attempts' => $this->whenLoaded('attempts', fn () => $this->attempts->map(fn (DeliveryAttempt $attempt) => [
                'id' => $attempt->id,
                'type' => $attempt->type,
                'outcome' => $attempt->outcome,
                'message' => $attempt->message,
                'http_status' => $attempt->http_status,
                'at' => $attempt->created_at,
            ])),
            'suggestion' => $this->whenLoaded('suggestions', function () use ($payload) {
                $suggestion = $this->suggestions->last(fn (Suggestion $s) => $s->status === SuggestionStatus::Pending);

                return $suggestion === null ? null : [
                    'id' => $suggestion->id,
                    'model' => $suggestion->model,
                    'cause' => $suggestion->cause,
                    'explanation' => $suggestion->explanation,
                    'changes' => collect($suggestion->changes)->map(fn (string|int $value, string $field) => [
                        'field' => $field,
                        'from' => data_get($payload, $field),
                        'to' => $value,
                    ])->values(),
                ];
            }),
            'history' => $this->whenLoaded('auditEvents', fn () => $this->auditEvents->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'after_attempt' => $event->last_attempt_id,
                'action' => $event->action,
                'by' => $event->user->name ?? 'Command line',
                'details' => (object) $event->details,
                'at' => $event->created_at,
            ])),
        ];
    }
}
