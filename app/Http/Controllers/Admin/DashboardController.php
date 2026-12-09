<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalOrders = Order::count();
        $totalRevenue = Order::revenue()->sum('total_amount');
        $ordersToday = Order::whereDate('created_at', today())->count();
        $revenueThisMonth = Order::revenue()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('total_amount');

        $days = collect(range(6, 0))->map(fn ($i) => Carbon::today()->subDays($i));

        $revenueByDay = $days->map(function (Carbon $day) {
            return [
                'label' => $day->format('d/m'),
                'value' => (float) Order::revenue()
                    ->whereDate('created_at', $day)
                    ->sum('total_amount'),
            ];
        });

        $recentOrders = Order::with('user')->latest()->take(5)->get();

        $lowStockVariants = ProductVariant::with('product')
            ->where('stock_quantity', '<=', 5)
            ->orderBy('stock_quantity')
            ->take(5)
            ->get();

        $topProducts = OrderItem::query()
            ->select('product_name_snapshot')
            ->selectRaw('SUM(quantity) as total_sold')
            ->whereHas('order', fn ($q) => $q->revenue()
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year))
            ->groupBy('product_name_snapshot')
            ->orderByDesc('total_sold')
            ->take(5)
            ->get();

        $pendingOrdersCount = Order::where('status', Order::STATUS_PENDING)->count();

        return view('admin.dashboard', [
            'totalOrders' => $totalOrders,
            'totalRevenue' => $totalRevenue,
            'ordersToday' => $ordersToday,
            'revenueThisMonth' => $revenueThisMonth,
            'chartLabels' => $revenueByDay->pluck('label'),
            'chartValues' => $revenueByDay->pluck('value'),
            'recentOrders' => $recentOrders,
            'lowStockVariants' => $lowStockVariants,
            'topProducts' => $topProducts,
            'pendingOrdersCount' => $pendingOrdersCount,
        ]);
    }
}
