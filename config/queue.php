<?php

return [
    // Not an environment option: the job must be saved in the same transaction as the order.
    // See docs/decisions/0002-queue-in-mysql.md.
    'default' => 'database',

    'connections' => [
        'database' => [
            'driver' => 'database',
            'connection' => null,
            'table' => 'jobs',
            'queue' => 'default',
            // Must be longer than the timeout of the job, or two workers could run it at once.
            'retry_after' => 90,
            'after_commit' => false,
        ],
    ],
];
