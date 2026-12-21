<?php

namespace App\Http\Controllers;

use App\Actions\Orders\PlaceOrder;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Orders\OrderAttachments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = $request->user()->orders()->withCount('items')->latest('id')->get();

        return response()->json(['orders' => OrderResource::collection($orders)]);
    }

    /**
     * 201 for a new order, 200 when client_token matched an existing one.
     */
    public function store(StoreOrderRequest $request, PlaceOrder $placeOrder): OrderResource
    {
        return new OrderResource($placeOrder->handle($request->user(), $request->toSubmission()));
    }

    /**
     * Authorized by OrderPolicy::view (someone else's order is a 404).
     */
    public function show(Order $order): OrderDetailResource
    {
        return new OrderDetailResource($order->load('items'));
    }

    public function attachment(Order $order, OrderAttachments $attachments): Response
    {
        return $attachments->download($order);
    }
}
