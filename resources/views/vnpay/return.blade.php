@php
    // Paid, but the order was closed before the money arrived.
    $refund = $success && $order?->status === App\Models\Order::STATUS_CANCELLED;

    [$tone, $heading, $icon] = match (true) {
        ! $isValid => ['bg-red-50 text-red-700', 'Chưa xác nhận được kết quả thanh toán', '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>'],
        $held => ['bg-amber-50 text-amber-700', 'Giao dịch đang được kiểm tra', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        $refund => ['bg-amber-50 text-amber-700', 'Đã nhận tiền, nhưng đơn đã huỷ', '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>'],
        $success => ['bg-emerald-50 text-emerald-700', 'Thanh toán thành công', '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16 9.8"/>'],
        default => ['bg-amber-50 text-amber-700', 'Thanh toán chưa hoàn tất', '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>'],
    };
    $primary = 'inline-flex items-center justify-center min-h-[44px] px-6 rounded-2xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold shadow-sm transition';
    $secondary = 'inline-flex items-center justify-center min-h-[44px] px-6 rounded-2xl border border-line text-ink hover:border-brand hover:text-brand text-sm font-semibold transition';
@endphp

<x-shop-layout :title="'Kết quả thanh toán - '.config('app.name')" :noindex="true">
    <div class="max-w-xl mx-auto px-4 sm:px-6 py-12 sm:py-16">
        <div class="bg-white border border-line rounded-2xl shadow-sm px-6 py-8 sm:px-10 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full {{ $tone }}">
                <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
            </span>
            <h1 class="mt-4 text-xl sm:text-2xl font-bold text-ink">{{ $heading }}</h1>

            <div class="mt-2 space-y-2 text-ink-soft">
                @if (! $isValid)
                    <p>Đường dẫn trả về từ VNPay không hợp lệ. Nếu tiền đã bị trừ, vui lòng gọi hotline <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="font-semibold text-brand hover:underline whitespace-nowrap">{{ config('shop.phone') }}</a> để được kiểm tra.</p>
                @elseif ($held)
                    <p>VNPay đang giữ giao dịch này để kiểm tra, tài khoản của bạn có thể đã bị trừ tiền. Vui lòng <strong>đừng thanh toán lại</strong>: shop sẽ kiểm tra và liên hệ với bạn, hoặc bạn gọi hotline <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="font-semibold text-brand hover:underline whitespace-nowrap">{{ config('shop.phone') }}</a>.</p>
                @elseif ($refund)
                    <p>Đơn hàng đã bị huỷ trước khi tiền đến. Shop sẽ liên hệ để hoàn tiền cho bạn, hoặc bạn gọi hotline <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="font-semibold text-brand hover:underline whitespace-nowrap">{{ config('shop.phone') }}</a>.</p>
                @elseif ($success)
                    <p>Đơn hàng của bạn đã được ghi nhận và đang được xử lý.</p>
                @else
                    <p>Giao dịch bị huỷ hoặc không thành công, bạn chưa bị trừ tiền.</p>
                    @if ($restored)
                        <p>Đơn #{{ $order->order_code }} đã được huỷ và sản phẩm đã quay lại giỏ hàng. Bạn có thể đặt lại và chọn cách thanh toán khác.</p>
                    @endif
                @endif
            </div>

            <div class="mt-6 flex flex-col sm:flex-row items-center justify-center gap-3">
                @if ($restored)
                    <a href="{{ route('cart.index') }}" class="{{ $primary }}">Về giỏ hàng để đặt lại</a>
                @endif

                @if ($order)
                    <a href="{{ $orderUrl }}" class="{{ $restored ? $secondary : $primary }}">Xem đơn hàng #{{ $order->order_code }}</a>
                @elseif (auth()->check())
                    <a href="{{ route('orders.index') }}" class="{{ $primary }}">Xem đơn hàng của tôi</a>
                @else
                    {{-- A guest has no "my orders" page: that link would only ask them to log in. --}}
                    <a href="{{ route('orders.lookup') }}" class="{{ $primary }}">Tra cứu đơn hàng</a>
                @endif
            </div>
        </div>
    </div>
</x-shop-layout>
