<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;

final class ListOrders extends Command
{
    protected $signature = 'orders:list {--limit=20}';

    protected $description = 'Show the last orders and the result of the last attempt';

    public function handle(): int
    {
        $orders = Order::query()->with('attempts')->latest('id')->limit((int) $this->option('limit'))->get();

        $this->table(['Order', 'Status', 'ERP number', 'Attempts', 'Last result'], $orders->map(fn (Order $order) => [
            $order->external_id,
            $order->status->value,
            $order->erp_id,
            $order->attempts->count(),
            $order->attempts->last()?->message,
        ]));

        return self::SUCCESS;
    }
}
