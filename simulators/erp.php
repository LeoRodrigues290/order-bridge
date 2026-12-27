<?php

/*
 * A small ERP for local use and tests. Like many real ERPs, it does not check if an order already exists:
 * if it gets the same order twice, it creates two orders.
 *
 *   POST /orders                create an order
 *   GET  /orders?reference=A-1  find orders by the order number of the store
 *   GET  /orders                list all orders. It never fails, so tests can see the truth.
 *   POST /_simulate             {"failure": "503", "times": 2} makes the next 2 requests fail
 *
 * Failures:
 *
 *   an HTTP status  answer with this status and create nothing
 *   lost            create the order, then answer HTTP 500
 *   cut             create the order, then stop in the middle of the answer
 *   slow            wait 2 seconds, then create the order and answer
 */

$db = new PDO('sqlite:'.(getenv('ERP_DATABASE') ?: '/tmp/erp.sqlite'), options: [PDO::ATTR_TIMEOUT => 10]);
$db->exec('CREATE TABLE IF NOT EXISTS orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT)');
$db->exec('CREATE TABLE IF NOT EXISTS failures (id INTEGER PRIMARY KEY AUTOINCREMENT, failure TEXT)');

$answer = function (int $status, array $body): never {
    http_response_code($status);
    header('Content-Type: application/json');
    exit(json_encode($body));
};
$finish = function (int $status, array $body) use (&$failure, $answer): never {
    if ($failure === 'lost') {
        $answer(500, ['message' => 'Simulated error after the work was done.']);
    }
    if ($failure === 'cut') {
        header('Content-Length: 1000');
    }
    $answer($status, $body);
};
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$route = $_SERVER['REQUEST_METHOD'].' '.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($route === 'GET /orders' && ! isset($_GET['reference'])) {
    $answer(200, $db->query("SELECT 'ERP-' || id AS id, reference FROM orders ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));
}

if ($route === 'POST /_simulate') {
    for ($i = 0; $i < $input['times']; $i++) {
        $db->prepare('INSERT INTO failures (failure) VALUES (?)')->execute([$input['failure']]);
    }
    $answer(200, ['message' => 'OK']);
}

if (! in_array($route, ['GET /orders', 'POST /orders'], true)) {
    $answer(404, ['message' => 'Not found.']);
}

$failure = $db->query('DELETE FROM failures WHERE id = (SELECT MIN(id) FROM failures) RETURNING failure')->fetchColumn();

if (is_numeric($failure)) {
    $answer((int) $failure, ['message' => "Simulated HTTP {$failure}."]);
}

if ($failure === 'slow') {
    sleep(2);
}

if ($route === 'GET /orders') {
    $found = $db->prepare("SELECT 'ERP-' || id AS id, reference FROM orders WHERE reference = ? ORDER BY id");
    $found->execute([$_GET['reference']]);
    $finish(200, $found->fetchAll(PDO::FETCH_ASSOC));
}

$sum = array_sum(array_map(fn (array $item) => $item['quantity'] * $item['unit_price_cents'], $input['items']));

if ($sum !== $input['total_cents']) {
    $answer(422, ['message' => "The total is {$input['total_cents']}, but the items add up to {$sum}."]);
}

foreach ($input['items'] as $item) {
    if ($item['sku'] !== strtoupper($item['sku'])) {
        $answer(422, ['message' => "Unknown product {$item['sku']}. Did you mean ".strtoupper($item['sku']).'?']);
    }
}

$db->prepare('INSERT INTO orders (reference) VALUES (?)')->execute([$input['reference']]);
$finish(201, ['id' => 'ERP-'.$db->lastInsertId()]);
