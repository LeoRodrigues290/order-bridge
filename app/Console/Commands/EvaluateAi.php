<?php

namespace App\Console\Commands;

use App\Ai\FailureAnalyst;
use App\Ai\InvalidAnswer;
use Illuminate\Console\Command;

final class EvaluateAi extends Command
{
    protected $signature = 'ai:evaluate {--case= : Run only the cases with this text in the name}';

    protected $description = 'Measure the AI with the cases in evals/suggestions.json';

    public function handle(FailureAnalyst $analyst): int
    {
        if (! FailureAnalyst::isEnabled()) {
            $this->error('Set AI_URL and AI_MODEL in the .env file first.');

            return self::FAILURE;
        }

        /** @var list<array{name: string, erp_message: string, order: array<string, mixed>, cause: string, changes: array<string, string|int>}> $cases */
        $cases = json_decode((string) file_get_contents(base_path('evals/suggestions.json')), true, flags: JSON_THROW_ON_ERROR);
        $cases = array_filter($cases, fn (array $case) => str_contains($case['name'], (string) $this->option('case')));
        $total = count($cases);
        $count = ['cause' => 0, 'changes' => 0, 'blocked' => 0, 'wrong' => 0];
        $startedAt = microtime(true);

        foreach ($cases as $case) {
            try {
                $diagnosis = $analyst->analyse($this->order($case['order']), $case['erp_message']);
            } catch (InvalidAnswer $e) {
                $count['blocked']++;
                $this->line("BLOCKED  {$case['name']}: {$e->getMessage()}");

                continue;
            }

            $causeIsRight = $diagnosis->cause->value === $case['cause'];
            $changesAreRight = $diagnosis->changes == $case['changes'];
            $count['cause'] += (int) $causeIsRight;
            $count['changes'] += (int) $changesAreRight;
            $count['wrong'] += (int) (! $changesAreRight && $diagnosis->changes !== []);

            $this->line(sprintf(
                '%s  %s: %s %s',
                $causeIsRight && $changesAreRight ? 'RIGHT  ' : 'WRONG  ',
                $case['name'],
                $diagnosis->cause->value,
                json_encode($diagnosis->changes),
            ));
        }

        $this->table(['Model '.config()->string('ai.model'), "Of {$total}"], [
            ['Right cause', $count['cause']],
            ['Right changes, or right to change nothing', $count['changes']],
            ['Answer blocked by the code', $count['blocked']],
            ['Wrong change shown to a person', $count['wrong']],
            ['Average seconds', round((microtime(true) - $startedAt) / max(1, $total), 1)],
        ]);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function order(array $changes): array
    {
        return array_replace_recursive([
            'order_id' => 'A-1001',
            'placed_at' => '2026-12-27T10:00:00Z',
            'currency' => 'USD',
            'total_cents' => 11980,
            'customer' => ['name' => 'Ana Smith', 'email' => 'ana@example.com'],
            'items' => [
                ['sku' => 'CABLE-1M', 'quantity' => 2, 'unit_price_cents' => 4990],
                ['sku' => 'PLUG', 'quantity' => 1, 'unit_price_cents' => 2000],
            ],
        ], $changes);
    }
}
