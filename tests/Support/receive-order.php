<?php

// One store request in its own PHP process. It waits for the given time, so all processes start together.

use App\Webhooks\Signature;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->make('db')->connection()->getPdo();

[, $startAt, $body] = $argv;
$timestamp = time();
$request = Request::create('/api/webhooks/orders', 'POST', server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
    'HTTP_X_WEBHOOK_SIGNATURE' => $app->make(Signature::class)->sign($body, $timestamp),
], content: $body);

if (! @time_sleep_until((float) $startAt)) {
    fwrite(STDERR, 'Started too late.');
    exit(1);
}

echo $kernel->handle($request)->getStatusCode();
