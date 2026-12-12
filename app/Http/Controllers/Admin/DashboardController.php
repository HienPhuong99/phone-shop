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
        // Plain ranges on created_at, never whereDate()/whereMonth(): wrapping
        // the column in a function stops the database using its index.
        $monthStart = now()->startOfMonth();
        $ordersToday = Order::where('created_at', '>=', today())->count();
        $revenueThisMonth = Order::revenue()->where('created_at', '>=', $monthStart)->sum('total_amount');

        // One query for the whole week, split into days here.
        $weekTotals = Order::revenue()
            ->where('created_at', '>=', today()->subDays(6))
            ->get(['created_at', 'total_amount'])
            ->groupBy(fn (Order $order) => $order->created_at->format('d/m'))
            ->map(fn ($orders) => (float) $orders->sum('total_amount'));

        $revenueByDay = collect(range(6, 0))->map(function (int $i) use ($weekTotals) {
            $label = Carbon::today()->subDays($i)->format('d/m');

            return ['label' => $label, 'value' => $weekTotals->get($label, 0.0)];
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
            ->whereHas('order', fn ($q) => $q->revenue()->where('created_at', '>=', $monthStart))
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
