<?php

return [
    'url' => env('ERP_URL', 'http://erp:9000'),

    // In seconds.
    'connect_timeout' => 3,
    'timeout' => 15,

    // Seconds to wait after a lost answer, before the service asks the ERP if it has the order.
    // The ERP can still be working on the request. A shorter time makes a repeated order more likely.
    'check_delay' => 30,

    // Seconds to wait before each new attempt when the ERP is unavailable.
    'retry_delays' => [5, 30, 120, 600],
];
