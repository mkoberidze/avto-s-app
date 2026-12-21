<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    private const DAYS = 30;

    public function __invoke(): JsonResponse
    {
        $byStatus = Order::countByStatus();
        $lastSync = Product::query()->max('synced_at');

        return response()->json([
            'orders_total' => array_sum($byStatus),
            'orders_by_status' => $byStatus,
            'completed_revenue' => Money::toFloat(Order::query()->where('status', OrderStatus::Completed)->sum('total')),
            'orders_last_30_days' => $this->ordersPerDay(),
            'recent_orders' => OrderResource::collection(Order::query()->withCount('items')->latest('id')->limit(5)->get()),
            'products' => [
                'visible' => Product::query()->visible()->count(),
                'hidden' => Product::query()->where('is_hidden', true)->count(),
                'gone' => Product::query()->where('in_feed', false)->count(),
            ],
            'last_sync_at' => $lastSync === null ? null : Carbon::parse($lastSync)->toISOString(),
        ]);
    }

    /**
     * Orders per day for the last 30 days (today included), zero-filled.
     *
     * @return list<array{date: string, count: int}>
     */
    private function ordersPerDay(): array
    {
        $from = Carbon::now()->startOfDay()->subDays(self::DAYS - 1);
        $perDay = Order::query()
            ->where('created_at', '>=', $from)
            ->pluck('created_at')
            ->countBy(fn (Carbon $createdAt) => $createdAt->toDateString());

        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            $days[] = ['date' => $date, 'count' => (int) $perDay->get($date, 0)];
        }

        return $days;
    }
}
