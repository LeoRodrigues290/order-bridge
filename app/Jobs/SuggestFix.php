<?php

namespace App\Jobs;

use App\Ai\FailureAnalyst;
use App\Models\DeliveryAttempt;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Has its own queue and worker, so a slow or broken AI never delays an order.
 */
final class SuggestFix implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Must be shorter than "retry_after" of the "ai" connection in config/queue.php. */
    public int $timeout = 150;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly int $orderId, public readonly int $attemptId)
    {
        $this->onConnection('ai');
    }

    public function handle(FailureAnalyst $analyst): void
    {
        $order = Order::query()->findOrFail($this->orderId);
        $attempt = DeliveryAttempt::query()->findOrFail($this->attemptId);

        if (! FailureAnalyst::isEnabled() || $order->suggestions()->where('delivery_attempt_id', $attempt->id)->exists()) {
            return;
        }

        $diagnosis = $analyst->analyse($order->payloadToSend(), (string) $attempt->message);

        $order->suggestions()->create([
            'delivery_attempt_id' => $attempt->id,
            'model' => config()->string('ai.model'),
            'cause' => $diagnosis->cause,
            'explanation' => $diagnosis->explanation,
            'changes' => $diagnosis->changes,
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('The AI has no suggestion for a refused order.', ['order' => $this->orderId, 'error' => $e === null ? null : $e::class]);
    }
}
