<?php

namespace App\Console\Commands;

use App\Ai\FailureAnalyst;
use App\Enums\FailureCause;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

final class StartDemo extends Command
{
    /** Public on purpose. The command does not run in production. */
    private const string PASSWORD = 'demo-password';

    protected $signature = 'demo:start';

    protected $description = 'Create two demo users and send orders that show each status in the panel';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('The demo has public passwords, so it does not run in production.');

            return self::FAILURE;
        }

        foreach (['operator' => 'Olivia Reed', 'viewer' => 'Victor Hale'] as $role => $name) {
            User::query()->updateOrCreate(
                ['email' => "{$role}@example.com"],
                ['name' => $name, 'password' => self::PASSWORD, 'role' => Role::from($role)],
            );
        }

        $number = 1001 + (int) Order::query()->max('id');
        $send = function (string $customer, array $options = []) use (&$number): string {
            $id = 'W-'.$number++;
            $this->callSilently('demo:send-order', ['id' => $id, '--customer' => $customer, ...$options]);

            return $id;
        };

        $first = [
            $send('Nora Lind'),
            $send('Marcus Webb', ['--price' => 12900]),
            $send('Priya Shah', ['--price' => 2350]),
            $send('Tom Becker', ['--price' => 7800]),
            $send('Grace Osei', ['--sku' => 'cable-2m']),
            $wrongTotal = $send('Daniel Cho', ['--price' => 6450, '--total' => 1290]),
        ];

        // The next failures must hit only the last two orders.
        if (! $this->waitFor($first)) {
            $this->error('The worker did not deliver the orders. See: docker compose logs worker');

            return self::FAILURE;
        }

        if (! FailureAnalyst::isEnabled()) {
            $this->addExampleSuggestion(Order::query()->where('external_id', $wrongTotal)->sole());
        }

        $this->callSilently('demo:break-erp', ['failure' => 'lost', '--times' => 2]);
        $send('Lena Fischer', ['--price' => 5400]);
        $twice = $send('Hugo Marsh', ['--price' => 3100]);
        $this->waitForFirstAttempt($twice);

        // Someone also typed this order into the ERP, so the ERP has it twice.
        Http::baseUrl(config()->string('erp.url'))->post('/orders', [
            'reference' => $twice,
            'total_cents' => 6200,
            'items' => [['sku' => 'CABLE-1M', 'quantity' => 2, 'unit_price_cents' => 3100]],
        ])->throw();

        $this->info('The demo is ready. Open the panel and sign in with operator@example.com or viewer@example.com.');
        $this->info('Password: '.self::PASSWORD);
        $this->line('The ERP lost the answer of two orders. In 30 seconds, the service asks what happened to them.');

        return self::SUCCESS;
    }

    /**
     * Shows the approval step without an AI account. The panel says that this is an example.
     */
    private function addExampleSuggestion(Order $order): void
    {
        $order->suggestions()->create([
            'delivery_attempt_id' => $order->attempts()->max('id'),
            'model' => 'example, no AI is connected',
            'cause' => FailureCause::WrongTotal,
            'explanation' => 'The total does not match the items. The items add up to $129.00.',
            'changes' => ['total_cents' => 12900],
        ]);
    }

    /**
     * @param  list<string>  $numbers
     */
    private function waitFor(array $numbers): bool
    {
        return $this->until(fn () => Order::query()->whereIn('external_id', $numbers)
            ->where('status', OrderStatus::Pending)->doesntExist());
    }

    private function waitForFirstAttempt(string $number): void
    {
        $this->until(fn () => Order::query()->where('external_id', $number)
            ->whereHas('attempts', fn ($attempts) => $attempts->whereNotNull('outcome'))->exists());
    }

    /**
     * @param  callable(): bool  $isDone
     */
    private function until(callable $isDone): bool
    {
        for ($i = 0; $i < 60; $i++) {
            if ($isDone()) {
                return true;
            }
            usleep(500_000);
        }

        return false;
    }
}
