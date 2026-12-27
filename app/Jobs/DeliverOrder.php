<?php

namespace App\Jobs;

use App\Delivery\OrderDelivery;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class DeliverOrder implements ShouldQueue
{
    use Queueable;

    /** Protects against an error in this code. The normal limits are in OrderDelivery and are lower. */
    public int $tries = 50;

    /** Must be longer than the ERP timeout and shorter than "retry_after" in config/queue.php. */
    public int $timeout = 60;

    public int $backoff = 30;

    public function __construct(public readonly int $orderId) {}

    public function handle(OrderDelivery $delivery): void
    {
        $delay = $delivery->runNextStep(Order::query()->findOrFail($this->orderId));

        if ($delay !== null) {
            $this->release($delay);
        }
    }

    public function failed(?Throwable $e): void
    {
        $order = Order::query()->find($this->orderId);

        if ($order !== null) {
            app(OrderDelivery::class)->stopAfterError($order);
        }
    }
}
