<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListOrdersRequest;
use App\Http\Requests\Admin\UpdateOrderRequest;
use App\Http\Resources\Admin\OrderDetailResource;
use App\Http\Resources\Admin\OrderResource;
use App\Models\Order;
use App\Services\Orders\OrderAttachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    /**
     * Filtered, paginated orders plus per-status counts (counts ignore the
     * status filter but respect search and dates).
     */
    public function index(ListOrdersRequest $request): JsonResponse
    {
        $page = $request->page();
        $perPage = $request->perPage();

        $base = Order::query()
            ->when($request->search(), fn (Builder $query, string $q) => $query->search($q))
            ->when($request->from(), fn (Builder $query, Carbon $from) => $query->createdFrom($from))
            ->when($request->until(), fn (Builder $query, Carbon $until) => $query->createdBefore($until));

        $filtered = (clone $base)->when($request->status(), fn (Builder $query, OrderStatus $status) => $query->withStatus($status));

        return response()->json([
            'orders' => OrderResource::collection(
                (clone $filtered)->withCount('items')->latest('id')->forPage($page, $perPage)->get()
            ),
            'total' => $filtered->count(),
            'page' => $page,
            'per_page' => $perPage,
            'counts' => Order::countByStatus($base),
        ]);
    }

    public function show(Order $order): OrderDetailResource
    {
        return new OrderDetailResource($this->loadDetail($order));
    }

    public function update(UpdateOrderRequest $request, Order $order): OrderDetailResource
    {
        $order->update($request->changes());

        return new OrderDetailResource($this->loadDetail($order->refresh()));
    }

    public function attachment(Order $order, OrderAttachments $attachments): Response
    {
        return $attachments->download($order);
    }

    private function loadDetail(Order $order): Order
    {
        return $order->load(['items.product:id', 'user'])->loadCount('items');
    }
}
