<?php

namespace App\Erp;

use App\Enums\DeliveryOutcome;

final readonly class DeliveryResult
{
    public function __construct(
        public DeliveryOutcome $outcome,
        public string $message,
        public ?int $httpStatus = null,
        public ?string $erpId = null,
        public int $retryAfter = 0,
    ) {}
}
