<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RateOrderRequest;
use App\Http\Requests\Api\ReportOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Student\StudentOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    private const WITH = ['items', 'business', 'rating', 'report'];

    public function __construct(private StudentOrders $orders) {}

    /** Aktívne rezervácie a história (posledných 50). */
    public function index(Request $request): JsonResponse
    {
        $active = array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isActive());
        $mine = fn () => $request->user()->orders()->with(self::WITH);

        return response()->json(['data' => [
            'active' => OrderResource::collection($mine()->whereIn('status', $active)->oldest('ordered_at')->get()),
            'history' => OrderResource::collection($mine()->whereNotIn('status', $active)->latest('ordered_at')->limit(50)->get()),
        ]]);
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($order->load(self::WITH));
    }

    public function cancel(Order $order): OrderResource
    {
        Gate::authorize('update', $order);
        $this->orders->cancel($order->load('business', 'items'));

        return new OrderResource($order->refresh()->load(self::WITH));
    }

    public function report(ReportOrderRequest $request, Order $order): OrderResource
    {
        $this->orders->report($order->load('business', 'items'), $request->validated('reason'), $request->validated('note'));

        return new OrderResource($order->refresh()->load(self::WITH));
    }

    public function rate(RateOrderRequest $request, Order $order): OrderResource
    {
        $this->orders->rate($order, $request->validated('stars'), $request->validated('tags'));

        return new OrderResource($order->refresh()->load(self::WITH));
    }
}
