<x-shop-layout :title="'Liên hệ - '.config('app.name')"
    :description="'Liên hệ '.config('app.name').' để được tư vấn chọn máy, hỏi về đơn hàng, bảo hành hay thu cũ đổi mới: địa chỉ cửa hàng, hotline, email và giờ làm việc.'">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <nav aria-label="Đường dẫn" class="text-sm text-ink-soft mb-6">
            <a href="{{ route('home') }}" class="hover:text-brand transition">Trang chủ</a> /
            <span class="text-ink">Liên hệ</span>
        </nav>

        <h1 class="font-bold text-3xl text-ink mb-6">Liên hệ</h1>

        <div class="border border-line rounded-2xl bg-white shadow-sm p-6 sm:p-8 grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div>
                <h2 class="text-xs font-bold tracking-wide uppercase text-ink-soft mb-1">Địa chỉ</h2>
                @php($shopAddress = collect(config('shop.address'))->only(['street', 'district', 'city'])->filter()->implode(', '))
                <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($shopAddress) }}" target="_blank" rel="noopener" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:underline">{{ $shopAddress }}</a>
            </div>
            <div>
                <h2 class="text-xs font-bold tracking-wide uppercase text-ink-soft mb-1">Hotline</h2>
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:underline">{{ config('shop.phone') }}</a>
            </div>
            <div>
                <h2 class="text-xs font-bold tracking-wide uppercase text-ink-soft mb-1">Email</h2>
                <a href="mailto:{{ config('shop.email') }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:underline break-all">{{ config('shop.email') }}</a>
            </div>
            <div>
                <h2 class="text-xs font-bold tracking-wide uppercase text-ink-soft mb-1">Giờ làm việc</h2>
                <p class="text-sm text-ink">{{ config('shop.opening_hours') }}</p>
            </div>
        </div>
    </div>
</x-shop-layout>
