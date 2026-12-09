<x-app-layout>
    <x-slot name="header">
        <h1 class="font-bold text-2xl text-ink">Xin chào, {{ Auth::user()->name }}</h1>
        <p class="mt-1 text-sm text-ink-soft">{{ Auth::user()->email }}</p>
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (array_filter([
            ['route' => 'orders.index', 'label' => 'Đơn hàng của tôi', 'hint' => 'Theo dõi trạng thái giao hàng'],
            ['route' => 'wishlist.index', 'label' => 'Yêu thích', 'hint' => 'Sản phẩm bạn đã lưu'],
            ['route' => 'profile.edit', 'label' => 'Hồ sơ', 'hint' => 'Tên, email, mật khẩu'],
            Auth::user()->is_admin ? ['route' => 'admin.dashboard', 'label' => 'Quản trị', 'hint' => 'Vào trang quản lý cửa hàng'] : null,
        ]) as $link)
            <a href="{{ route($link['route']) }}" class="block p-5 bg-white border border-line rounded-2xl shadow-sm hover:shadow-md hover:border-brand/40 transition">
                <p class="font-semibold text-ink">{{ $link['label'] }}</p>
                <p class="mt-1 text-sm text-ink-soft">{{ $link['hint'] }}</p>
            </a>
        @endforeach
    </div>

    <section class="mt-8">
        <h2 class="font-bold text-lg text-ink mb-3">Đơn hàng gần đây</h2>

        @if ($recentOrders->isEmpty())
            <div class="p-6 bg-white border border-line rounded-2xl text-sm text-ink-soft">
                Bạn chưa có đơn hàng nào.
                <a href="{{ route('products.index') }}" class="font-semibold text-brand hover:underline">Xem sản phẩm</a>
            </div>
        @else
            <div class="bg-white border border-line rounded-2xl shadow-sm divide-y divide-line">
                @foreach ($recentOrders as $order)
                    <a href="{{ route('orders.show', $order) }}" class="flex items-center justify-between p-4 hover:bg-paper transition">
                        <div>
                            <p class="font-semibold text-ink">{{ $order->order_code }}</p>
                            <p class="text-sm text-ink-soft">{{ $order->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold text-brand">{{ number_format($order->total_amount, 0, ',', '.') }}đ</p>
                            <p class="text-sm font-medium text-ink-soft">{{ $order->status_label }}</p>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</x-app-layout>
