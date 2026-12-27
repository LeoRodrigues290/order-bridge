<?php

namespace App\Http\Controllers\Panel;

use App\Enums\OrderStatus;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use App\Panel\OrderActions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class OrderController
{
    /** The tabs of the panel. "Stopped" has all orders that wait for a person. */
    private const array GROUPS = [
        'stopped' => [OrderStatus::Failed, OrderStatus::NeedsCheck],
        'moving' => [OrderStatus::Pending],
        'delivered' => [OrderStatus::Delivered],
    ];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'group' => ['required', Rule::in(array_keys(self::GROUPS))],
            'search' => ['nullable', 'string', 'max:64'],
        ]);

        $orders = Order::query()
            ->with('lastAttempt')
            ->whereIn('status', self::GROUPS[$filters['group']])
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->whereRaw('lower(external_id) like ?', [addcslashes(mb_strtolower($search), '%_\\').'%']))
            ->latest('id')
            ->simplePaginate(25);

        $totals = Order::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json([
            'orders' => OrderResource::collection($orders->getCollection()),
            'next_page' => $orders->hasMorePages() ? $orders->currentPage() + 1 : null,
            'counts' => array_map(
                fn (array $statuses) => array_sum(array_map(fn (OrderStatus $status) => (int) ($totals[$status->value] ?? 0), $statuses)),
                self::GROUPS,
            ),
        ]);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(['lastAttempt', 'attempts', 'suggestions', 'auditEvents.user']));
    }

    public function retry(Order $order, OrderActions $actions, #[CurrentUser] User $user): OrderResource
    {
        $actions->retry($order, $user);

        return $this->show($order->refresh());
    }

    public function approve(Order $order, int $suggestion, OrderActions $actions, #[CurrentUser] User $user): OrderResource
    {
        $actions->approve($order, $order->suggestions()->findOrFail($suggestion), $user);

        return $this->show($order->refresh());
    }

    public function reject(Order $order, int $suggestion, OrderActions $actions, #[CurrentUser] User $user): OrderResource
    {
        $actions->reject($order, $order->suggestions()->findOrFail($suggestion), $user);

        return $this->show($order->refresh());
    }
}
