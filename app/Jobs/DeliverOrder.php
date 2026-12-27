<?php

namespace App\Jobs;

use App\Erp\ErpClient;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class DeliverOrder implements ShouldQueue
{
    use Queueable;

    /** Protects against an error in this code. Normal retries are counted in delivery_attempts. */
    public int $tries = 20;

    /** Must be longer than the ERP timeout and shorter than "retry_after" in config/queue.php. */
    public int $timeout = 60;

    public int $backoff = 30;

    public function __construct(public readonly int $orderId) {}

    public function handle(ErpClient $erp): void
    {
        $order = Order::query()->findOrFail($this->orderId);
        $attempt = $order->startAttempt();

        if ($attempt === null) {
            return;
        }

        $delay = $order->finishAttempt($attempt, $erp->createOrder($order->payload));

        if ($delay !== null) {
            $this->release($delay);
        }
    }

    public function failed(?Throwable $e): void
    {
        Order::query()->find($this->orderId)?->stopAfterError();
    }
}
