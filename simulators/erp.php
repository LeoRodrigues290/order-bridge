<?php

/*
 * A small ERP for local use and tests. Like many real ERPs, it does not check if an order already exists:
 * if it gets the same order twice, it creates two orders.
 *
 *   POST /orders     create an order
 *   GET  /orders     list the orders
 *   POST /_simulate  {"status": 503, "times": 2} makes the next 2 requests fail
 */

$db = new PDO('sqlite:'.(getenv('ERP_DATABASE') ?: '/tmp/erp.sqlite'), options: [PDO::ATTR_TIMEOUT => 10]);
$db->exec('CREATE TABLE IF NOT EXISTS orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT)');
$db->exec('CREATE TABLE IF NOT EXISTS failures (id INTEGER PRIMARY KEY AUTOINCREMENT, status INTEGER)');

$answer = function (int $status, array $body): never {
    http_response_code($status);
    header('Content-Type: application/json');
    exit(json_encode($body));
};
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$route = $_SERVER['REQUEST_METHOD'].' '.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($route === 'GET /orders') {
    $answer(200, $db->query("SELECT 'ERP-' || id AS id, reference FROM orders ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));
}

if ($route === 'POST /_simulate') {
    for ($i = 0; $i < $input['times']; $i++) {
        $db->prepare('INSERT INTO failures (status) VALUES (?)')->execute([$input['status']]);
    }
    $answer(200, ['message' => 'OK']);
}

if ($route !== 'POST /orders') {
    $answer(404, ['message' => 'Not found.']);
}

$failure = $db->query('DELETE FROM failures WHERE id = (SELECT MIN(id) FROM failures) RETURNING status')->fetchColumn();

if ($failure !== false) {
    $answer((int) $failure, ['message' => "Simulated HTTP {$failure}."]);
}

$sum = array_sum(array_map(fn (array $item) => $item['quantity'] * $item['unit_price_cents'], $input['items']));

if ($sum !== $input['total_cents']) {
    $answer(422, ['message' => "The total is {$input['total_cents']}, but the items add up to {$sum}."]);
}

$db->prepare('INSERT INTO orders (reference) VALUES (?)')->execute([$input['reference']]);
$answer(201, ['id' => 'ERP-'.$db->lastInsertId()]);
