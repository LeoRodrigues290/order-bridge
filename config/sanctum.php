<?php

use Laravel\Sanctum\Sanctum;

return [
    // Only the panel uses a session, and it always runs on the same host as the API.
    'stateful' => [Sanctum::$currentRequestHostPlaceholder],

    'guard' => ['web'],
];
