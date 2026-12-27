<?php

use Illuminate\Support\Facades\DB;

it('is healthy when the database answers', function () {
    $this->get('/up')->assertOk();
});

it('is not healthy when the database is down', function () {
    config(['database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => 1]);
    DB::purge('mysql');

    $this->get('/up')->assertStatus(500);
});

it('runs the tests on a separate database', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('order_bridge_test');
});
