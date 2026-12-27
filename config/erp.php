<?php

return [
    'url' => env('ERP_URL', 'http://erp:9000'),

    // In seconds.
    'connect_timeout' => 3,
    'timeout' => 15,

    // Seconds to wait before each new attempt. After the last one, the order is marked as failed.
    'retry_delays' => [5, 30, 120, 600],
];
