<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Services\VnpayService;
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
            // Hidden phones are not for sale: they would crowd out the ones that are.
            ->whereHas('product', fn ($q) => $q->active())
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

        // Money the shop may be holding for an order it is not going to ship:
        // nothing else on the site would point the owner at these.
        $moneyToCheck = Order::with('payment')
            ->where('updated_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', Order::STATUS_CANCELLED)
                    ->whereHas('payment', fn ($p) => $p->where('status', Payment::STATUS_SUCCESS)))
                ->orWhere(fn ($q) => $q->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_CANCELLED])
                    ->whereHas('payment', fn ($p) => $p->where('status', Payment::STATUS_PENDING)->whereNotNull('transaction_id'))))
            ->latest()
            ->take(10)
            ->get();

        return view('admin.dashboard', [
            'moneyToCheck' => $moneyToCheck,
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
            'setupWarnings' => $this->setupWarnings(),
        ]);
    }

    /**
     * Settings still at their sample value on the live site, each easy to
     * forget at deploy time and each one customers would notice.
     *
     * @return list<string>
     */
    private function setupWarnings(): array
    {
        if (! app()->isProduction()) {
            return [];
        }

        $shopEmail = (string) config('shop.email');

        return array_values(array_filter([
            config('app.debug')
                ? 'APP_DEBUG đang bật: khi có lỗi, khách sẽ thấy chi tiết code và cấu hình máy chủ. Đặt APP_DEBUG=false ngay.' : null,
            ! config('session.secure')
                ? 'Cookie đăng nhập chưa đặt chỉ gửi qua HTTPS. Đặt SESSION_SECURE_COOKIE=true.' : null,
            config('shop.phone') === '0900 300 300'
                ? 'Số điện thoại, địa chỉ cửa hàng vẫn là số mẫu (khách thấy ở trang Liên hệ, email, Google). Đặt SHOP_PHONE, SHOP_STREET... trên Railway.' : null,
            in_array(config('mail.default'), ['log', 'array'], true)
                ? 'Email chưa gửi thật (MAIL_MAILER=log): khách không nhận được email đơn hàng hay đặt lại mật khẩu.' : null,
            $shopEmail === '' || str_ends_with($shopEmail, '.example')
                ? 'Email cửa hàng vẫn là địa chỉ mẫu: có đơn mới sẽ không ai được báo, khách viết thư cũng không tới. Đặt SHOP_EMAIL.' : null,
            str_ends_with((string) config('mail.from.address'), '@example.com')
                ? 'Email gửi đi vẫn ghi người gửi là địa chỉ mẫu, dễ bị chặn hoặc vào thư rác. Đặt MAIL_FROM_ADDRESS.' : null,
            str_ends_with((string) auth()->user()->email, '.test')
                ? 'Tài khoản quản trị này vẫn dùng email mẫu: quên mật khẩu sẽ không nhận được link đặt lại. Đổi email ở trang Hồ sơ.' : null,
            ! app(VnpayService::class)->isEnabled()
                ? 'VNPay chưa cấu hình (VNPAY_TMN_CODE, VNPAY_HASH_SECRET): khách chỉ chọn được trả tiền khi nhận hàng.' : null,
            app(VnpayService::class)->isEnabled() && str_contains((string) config('vnpay.url'), 'sandbox')
                ? 'VNPay đang ở chế độ thử: đơn báo đã trả nhưng không có tiền thật. Đặt VNPAY_URL của cổng thật.' : null,
            str_contains((string) config('app.url'), 'localhost') || str_contains((string) config('app.url'), '127.0.0.1')
                ? 'APP_URL vẫn là localhost: link trong email và link VNPay trả về sẽ sai. Đặt APP_URL = địa chỉ web thật.' : null,
        ]));
    }
}
