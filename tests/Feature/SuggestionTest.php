<?php

use App\Enums\OrderStatus;
use App\Enums\SuggestionStatus;
use App\Models\Order;
use App\Panel\OrderActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travel;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['ai.url' => 'http://ai.test/v1', 'ai.key' => 'client-key', 'ai.model' => 'test-model']);
    $this->erpAnswers = [];
    $this->aiAnswer = aiSays('wrong_total', ['total_cents' => '11980']);

    Http::fake([
        'http://erp:9000/*' => fn () => array_shift($this->erpAnswers) ?? Http::response(['id' => 'ERP-1'], 201),
        'http://ai.test/*' => fn () => $this->aiAnswer,
    ]);
});

/**
 * @param  array<string, string>  $changes
 */
function aiSays(string $cause, array $changes = []): mixed
{
    $list = array_map(fn ($field, $value) => compact('field', 'value'), array_keys($changes), $changes);

    return aiAnswers(json_encode(['cause' => $cause, 'explanation' => 'Because.', 'changes' => $list]));
}

function aiAnswers(string $content): mixed
{
    return Http::response(['choices' => [['message' => ['content' => $content]]]]);
}

function workAi(): void
{
    foreach (range(1, 4) as $ignored) {
        artisan('queue:work', ['connection' => 'ai', '--queue' => 'ai', '--stop-when-empty' => true, '--sleep' => 0]);
        travel(5)->minutes();
    }
}

/**
 * @param  array<string, mixed>  $changes
 */
function refusedOrder(string $reason, array $changes = ['total_cents' => 100]): Order
{
    test()->erpAnswers = [Http::response(['message' => $reason], 422)];
    sendOrder(orderPayload($changes))->assertCreated();
    work();

    return Order::sole();
}

it('sends the order again only after a person approves the change', function () {
    $order = refusedOrder('Wrong total.');
    workAi();
    work();
    expect($order->refresh()->status)->toBe(OrderStatus::Failed)
        ->and($order->suggestions()->sole()->changes)->toBe(['total_cents' => 11980]);

    artisan('suggestions:review', ['order' => 'A-1001', '--approve' => true])->assertSuccessful();
    work();

    expect($order->refresh())->status->toBe(OrderStatus::Delivered)
        ->payload->toEqual(orderPayload(['total_cents' => 100]))
        ->and(Http::recorded(fn (Request $r) => $r->url() === 'http://erp:9000/orders')->map(fn ($pair) => $pair[0]['total_cents'])->values()->all())
        ->toBe([100, 11980]);

    // The store can still repeat its own version.
    sendOrder(orderPayload(['total_cents' => 100]))->assertOk();
});

it('changes nothing when a person rejects the suggestion', function () {
    $order = refusedOrder('Wrong total.');
    workAi();

    artisan('suggestions:review', ['order' => 'A-1001', '--reject' => true])->assertSuccessful();
    work();

    expect($order->refresh())->status->toBe(OrderStatus::Failed)->corrected_payload->toBeNull()
        ->and($order->suggestions()->sole()->status)->toBe(SuggestionStatus::Rejected);
});

it('accepts only one decision', function () {
    $order = refusedOrder('Wrong total.');
    workAi();
    $suggestion = $order->suggestions()->sole();

    app(OrderActions::class)->approve($order, $suggestion, null);

    expect(fn () => app(OrderActions::class)->approve($order, $suggestion, null))->toThrow(DomainException::class)
        ->and(DB::table('jobs')->count())->toBe(1);
});

it('asks for a new suggestion when the changed order is refused too', function () {
    $order = refusedOrder('Wrong total.');
    workAi();
    $this->erpAnswers = [Http::response(['message' => 'Unknown product PLUG.'], 422)];
    artisan('suggestions:review', ['order' => 'A-1001', '--approve' => true]);
    work();
    $this->aiAnswer = aiSays('unknown_product');
    workAi();

    expect($order->refresh()->status)->toBe(OrderStatus::Failed)
        ->and($order->suggestions()->pluck('status')->all())->toBe([SuggestionStatus::Approved, SuggestionStatus::Pending]);
    artisan('suggestions:review', ['order' => 'A-1001', '--approve' => true])->assertFailed();
});

it('gives an approved order 5 new attempts', function () {
    $order = refusedOrder('Wrong total.');
    workAi();
    artisan('suggestions:review', ['order' => 'A-1001', '--approve' => true]);
    $this->erpAnswers = array_fill(0, 4, Http::response(status: 503));

    foreach (range(1, 5) as $ignored) {
        work();
        travel(1)->hours();
    }

    expect($order->refresh()->status)->toBe(OrderStatus::Delivered);
});

it('works without AI', function () {
    config(['ai.url' => null]);
    refusedOrder('Wrong total.');

    expect(DB::table('jobs')->count())->toBe(0);
    Http::assertSentCount(1);
});

it('delivers orders while the AI is broken', function (mixed $answer) {
    $this->aiAnswer = $answer;
    $order = refusedOrder('Wrong total.');
    sendOrder(orderPayload(['order_id' => 'A-1002']));
    work();
    workAi();

    expect(Order::firstWhere('external_id', 'A-1002')->status)->toBe(OrderStatus::Delivered)
        ->and($order->suggestions()->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
})->with([
    'server error' => [fn () => Http::response(status: 500)],
    'no connection' => [fn () => Http::failedConnection()],
    'not JSON' => [fn () => aiAnswers('Sure! The total is wrong.')],
    'unknown cause' => [fn () => aiSays('bad_luck')],
]);

it('does not show a change that the AI made up', function (array $changes, string $cause = 'unknown_product') {
    $this->aiAnswer = aiSays($cause, $changes);
    $order = refusedOrder('Unknown product PLUG. Did you mean PLUG-V2?');
    workAi();

    expect($order->suggestions()->count())->toBe(0);
})->with([
    'change that does not fit the cause' => [['items.1.sku' => 'PLUG-V2'], 'erp_access'],
    'product that the ERP did not name' => [['items.1.sku' => 'PLUG-V3']],
    'part of a product name' => [['items.1.sku' => 'V2']],
    'item that does not exist' => [['items.9.sku' => 'PLUG-V2']],
    'price' => [['items.0.unit_price_cents' => '1']],
    'customer' => [['customer.email' => 'PLUG-V2']],
]);

it('calculates the new total and ignores the one from the AI', function () {
    $this->aiAnswer = aiSays('wrong_total', ['total_cents' => '0']);
    $order = refusedOrder('Wrong total.');
    workAi();

    expect($order->suggestions()->sole()->changes)->toBe(['total_cents' => 11980]);
});

it('does not send a change that makes the order invalid', function () {
    $this->aiAnswer = aiSays('unsupported_currency', ['currency' => 'dollars']);
    $order = refusedOrder('Use dollars.');
    workAi();

    artisan('suggestions:review', ['order' => 'A-1001', '--approve' => true])->assertFailed();

    expect($order->refresh())->status->toBe(OrderStatus::Failed)->corrected_payload->toBeNull();
});

it('uses the key of the client and never sends customer data to the AI', function () {
    refusedOrder('Invalid e-mail ANA@example.com for Ana Smith.');
    workAi();

    [$request] = Http::recorded(fn (Request $r) => str_starts_with($r->url(), 'http://ai.test'))->sole();
    expect($request->header('Authorization'))->toBe(['Bearer client-key'])
        ->and($request->body())->not->toMatch('/ana@example|Ana Smith/i')->toContain('[customer email]');
});
