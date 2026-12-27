<?php

namespace App\Ai;

use App\Enums\FailureCause;

final readonly class Diagnosis
{
    /**
     * @param  array<string, string|int>  $changes
     */
    public function __construct(
        public FailureCause $cause,
        public string $explanation,
        public array $changes,
    ) {}
}
