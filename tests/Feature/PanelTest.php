<?php

use App\Enums\AttemptType;
use App\Enums\FailureCause;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Order;
use App\Models\Suggestion;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

uses(RefreshDatabase::class);

function user(Role $role = Role::Operator): User
{
    return UserFactory::new()->create(['role' => $role]);
}

function stoppedOrder(OrderStatus $status = OrderStatus::Failed, string $number = 'A-1001'): Order
{
    $order = Order::receive(orderPayload(['order_id' => $number, 'total_cents' => 100]));
    DB::table('jobs')->delete();
    $order->attempts()->create(['type' => AttemptType::Send, 'outcome' => 'refused', 'message' => 'Wrong total.']);
    $order->update(['status' => $status]);

    return $order;
}

function suggestionFor(Order $order): Suggestion
{
    return $order->suggestions()->create([
        'delivery_attempt_id' => $order->attempts()->value('id'),
        'model' => 'test-model',
        'cause' => FailureCause::WrongTotal,
        'explanation' => 'The total is wrong.',
        'changes' => ['total_cents' => 11980],
    ]);
}

it('needs a login', function (string $method, string $path) {
    $order = stoppedOrder();
    $path = str_replace('{suggestion}', (string) suggestionFor($order)->id, $path);

    $this->json($method, $path)->assertUnauthorized();
    expect($order->refresh()->status)->toBe(OrderStatus::Failed);
})->with([
    ['GET', '/api/session'],
    ['GET', '/api/orders?group=stopped'],
    ['GET', '/api/orders/A-1001'],
    ['POST', '/api/orders/A-1001/retry'],
    ['POST', '/api/orders/A-1001/suggestions/{suggestion}/approve'],
    ['POST', '/api/orders/A-1001/suggestions/{suggestion}/reject'],
]);

it('signs in and out from the panel', function () {
    $user = user();
    withHeader('Origin', config('app.url'));

    postJson('/api/session', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    postJson('/api/session', ['email' => $user->email, 'password' => 'correct-password'])->assertNoContent();
    getJson('/api/session')->assertExactJson(['name' => 'Olivia Reed', 'email' => $user->email, 'role' => 'operator']);

    $this->deleteJson('/api/session')->assertNoContent();
    $this->app['auth']->forgetGuards();
    getJson('/api/session')->assertUnauthorized();
});

it('does not sign in from another site', function () {
    withHeader('Origin', 'https://other.example');

    postJson('/api/session', ['email' => user()->email, 'password' => 'correct-password'])->assertBadRequest();
});

it('ignores API tokens', function () {
    withHeader('Authorization', 'Bearer 1|made-up');

    getJson('/api/orders?group=stopped')->assertUnauthorized();
});

it('stops someone who guesses passwords', function () {
    $user = user();
    withHeader('Origin', config('app.url'));

    foreach (range(1, 5) as $ignored) {
        postJson('/api/session', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
    }

    postJson('/api/session', ['email' => $user->email, 'password' => 'correct-password'])->assertTooManyRequests();
});

it('lists the orders of one group, with the counts of all groups', function () {
    stoppedOrder();
    stoppedOrder(OrderStatus::NeedsCheck, 'A-1002');
    stoppedOrder(OrderStatus::Delivered, 'A-2001');
    actingAs(user(Role::Viewer));

    getJson('/api/orders?group=stopped')->assertOk()
        ->assertJsonPath('orders.*.number', ['A-1002', 'A-1001'])
        ->assertJsonPath('orders.0.last_message', 'Wrong total.')
        ->assertJsonPath('counts', ['stopped' => 2, 'moving' => 0, 'delivered' => 1]);
    getJson('/api/orders?group=stopped&search=a-1001')->assertJsonPath('orders.*.number', ['A-1001']);
    getJson('/api/orders?group=stopped&search=%25')->assertJsonPath('orders', []);
    getJson('/api/orders?group=other')->assertUnprocessable();
});

it('lets a viewer see an order but not change it', function () {
    $order = stoppedOrder();
    $suggestion = suggestionFor($order);
    actingAs(user(Role::Viewer));

    getJson('/api/orders/A-1001')->assertOk()->assertJsonPath('suggestion.changes', [['field' => 'total_cents', 'from' => 100, 'to' => 11980]]);
    postJson('/api/orders/A-1001/retry')->assertForbidden();
    postJson("/api/orders/A-1001/suggestions/{$suggestion->id}/approve")->assertForbidden();
    postJson("/api/orders/A-1001/suggestions/{$suggestion->id}/reject")->assertForbidden();

    expect($order->refresh()->status)->toBe(OrderStatus::Failed)->and(AuditEvent::count())->toBe(0);
});

it('saves who approved a change and what changed', function () {
    Http::fake(['*' => Http::response(['id' => 'ERP-1'], 201)]);
    $order = stoppedOrder();
    $suggestion = suggestionFor($order);
    actingAs(user());

    postJson("/api/orders/A-1001/suggestions/{$suggestion->id}/approve")->assertOk()
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('history.0.by', 'Olivia Reed')
        ->assertJsonPath('history.0.details.total_cents.from', 100)
        ->assertJsonPath('history.0.details.total_cents.to', 11980);
    work();

    expect($order->refresh()->status)->toBe(OrderStatus::Delivered);
    Http::assertSent(fn (Request $request) => $request['total_cents'] === 11980);
});

it('accepts an action only once', function () {
    $suggestion = suggestionFor(stoppedOrder());
    actingAs(user());

    postJson('/api/orders/A-1001/retry')->assertOk()->assertJsonPath('suggestion', null);
    postJson('/api/orders/A-1001/retry')->assertConflict();
    postJson("/api/orders/A-1001/suggestions/{$suggestion->id}/approve")->assertConflict();

    expect(DB::table('jobs')->count())->toBe(1)->and(AuditEvent::count())->toBe(1);
});

it('does not mix the suggestion of another order', function () {
    stoppedOrder();
    $other = suggestionFor(stoppedOrder(number: 'A-1002'));
    actingAs(user());

    postJson("/api/orders/A-1001/suggestions/{$other->id}/approve")->assertNotFound();
});

it('asks the ERP first when a person tries again and the ERP may have the order', function () {
    Http::fake(fn (Request $request) => Http::response([['id' => 'ERP-9', 'reference' => 'A-1001']]));
    $order = stoppedOrder(OrderStatus::NeedsCheck);
    $order->attempts()->create(['type' => AttemptType::Check, 'outcome' => 'unavailable']);
    actingAs(user());

    postJson('/api/orders/A-1001/retry')->assertOk();
    work();

    expect($order->refresh())->status->toBe(OrderStatus::Delivered)->erp_id->toBe('ERP-9');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET');
});

it('creates a user with a random password', function () {
    artisan('user:create', ['name' => 'Ana', 'email' => 'ana@example.com', '--role' => 'operator'])->assertSuccessful();
    artisan('user:create', ['name' => 'Ana', 'email' => 'ana@example.com'])->assertFailed();
    artisan('user:create', ['name' => 'Bob', 'email' => 'bob@example.com', '--role' => 'owner'])->assertFailed();

    expect(User::sole()->role)->toBe(Role::Operator);
});
