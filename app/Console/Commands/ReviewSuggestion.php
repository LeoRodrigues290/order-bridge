<?php

namespace App\Console\Commands;

use App\Enums\SuggestionStatus;
use App\Models\Order;
use App\Panel\OrderActions;
use DomainException;
use Illuminate\Console\Command;

final class ReviewSuggestion extends Command
{
    protected $signature = 'suggestions:review {order : Order number} {--approve} {--reject}';

    protected $description = 'Show what the AI suggests for a refused order, and approve or reject it';

    public function handle(OrderActions $actions): int
    {
        $order = Order::query()->where('external_id', $this->argument('order'))->first();
        $suggestion = $order?->suggestions()->where('status', SuggestionStatus::Pending)->latest('id')->first();

        if ($order === null || $suggestion === null) {
            $this->error('This order has no suggestion to review.');

            return self::FAILURE;
        }

        $this->line("ERP: {$order->attempts()->latest('id')->value('message')}");
        $this->line("AI ({$suggestion->model}): {$suggestion->cause->value}. {$suggestion->explanation}");
        $this->table(['Field', 'Now', 'Suggested'], collect($suggestion->changes)
            ->map(fn (string|int $value, string $field) => [$field, data_get($order->payloadToSend(), $field), $value])
            ->values());

        try {
            if ($this->option('approve')) {
                $actions->approve($order, $suggestion, null);
                $this->info('Approved. The order will be sent again.');
            } elseif ($this->option('reject')) {
                $actions->reject($order, $suggestion, null);
                $this->info('Rejected. The order did not change.');
            }
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
