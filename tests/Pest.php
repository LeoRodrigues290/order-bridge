<?php

use Tests\TestCase;

require_once __DIR__.'/Support/orders.php';

pest()->extend(TestCase::class)->in('Feature', 'Failures', 'Concurrency');
