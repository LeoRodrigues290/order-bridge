<?php

return [
    // Shared with the store. Without it, every webhook is refused.
    'webhook_secret' => env('STORE_WEBHOOK_SECRET'),

    // Maximum age of a signed request, in seconds.
    'webhook_tolerance' => 300,
];
