<x-shop-layout :title="'Đơn hàng #'.$order->order_code.' - '.config('app.name')" :noindex="true">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @unless ($isGuestView ?? false)
            <a href="{{ route('orders.index') }}" class="inline-flex items-center min-h-[36px] mb-2 text-sm text-ink-soft hover:text-brand">&larr; Đơn hàng của tôi</a>
        @endunless
        {{-- Only right after checkout: an old, cancelled or unpaid order is not a fresh success. --}}
        @if (session('order_placed'))
            <div class="bg-green-50 border border-green-200 text-green-800 rounded-xl px-4 py-3 mb-6 text-sm">
                Đặt hàng thành công! Cảm ơn bạn đã mua sắm tại {{ config('app.name') }}.
            </div>
        @endif

        <div class="bg-white border border-line rounded-2xl shadow-sm p-6">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div>
                    <h1 class="text-xl font-bold text-ink">Đơn hàng #{{ $order->order_code }}</h1>
                    <p class="text-sm text-ink-soft">{{ $order->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <x-order-status :order="$order" class="shrink-0" />
            </div>

            @if ($order->address)
                <div class="mb-4 text-sm bg-slate-50 p-4 rounded-xl border border-line">
                    <p class="font-semibold text-ink">Giao đến</p>
                    <p class="text-ink-soft">{{ $order->address->recipient_name }} — {{ $order->address->phone }}</p>
                    <p class="text-ink-soft">{{ $order->address->address_line }}{{ $order->address->province ? ', '.$order->address->province : '' }}</p>
                </div>
            @endif

            <div class="divide-y divide-line border-t border-line">
                @foreach ($order->items as $item)
                    <div class="flex justify-between gap-3 py-3 text-sm">
                        <span class="text-ink-soft">
                            {{ $item->product_name_snapshot }} ({{ $item->variant_label_snapshot }}) x{{ $item->quantity }}
                            {{-- Delivered: the customer may now review what they bought. --}}
                            @if (! $isGuestView && $order->status === \App\Models\Order::STATUS_COMPLETED && $item->product?->status === 'active')
                                @if (in_array($item->product_id, $reviewedProductIds ?? []))
                                    <span class="ml-1 text-ink-soft">· Đã đánh giá</span>
                                @else
                                    <a href="{{ route('products.show', $item->product) }}#danh-gia" class="inline-flex items-center min-h-[44px] sm:min-h-0 ml-1 font-medium text-brand hover:text-brand-dark">Đánh giá</a>
                                @endif
                            @endif
                            @foreach ($item->devices as $device)
                                <span class="block text-ink-soft tabular-nums">IMEI {{ $device->imei }} · Bảo hành đến hết {{ $order->warrantyEndsOn()->format('d/m/Y') }}</span>
                            @endforeach
                        </span>
                        <span class="text-ink font-medium shrink-0 whitespace-nowrap">{{ number_format($item->subtotal, 0, ',', '.') }}đ</span>
                    </div>
                @endforeach
            </div>

            <div class="border-t border-line pt-3 mt-3 space-y-1 text-sm">
                <div class="flex justify-between">
                    <span class="text-ink-soft">Tạm tính</span>
                    <span class="text-ink">{{ number_format($order->items->sum(fn ($item) => $item->price_snapshot * $item->quantity), 0, ',', '.') }}đ</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-ink-soft">Phí vận chuyển</span>
                    <span class="text-ink">{{ $order->shipping_fee > 0 ? number_format($order->shipping_fee, 0, ',', '.').'đ' : 'Miễn phí' }}</span>
                </div>
                @if ($order->discount_amount > 0)
                    <div class="flex justify-between">
                        <span class="text-ink-soft">Giảm giá{{ $order->coupon_code ? " ({$order->coupon_code})" : '' }}</span>
                        <span class="text-emerald-700">−{{ number_format($order->discount_amount, 0, ',', '.') }}đ</span>
                    </div>
                @endif
                <div class="flex justify-between font-semibold text-base">
                    <span>Tổng cộng</span>
                    <span class="text-brand font-bold text-lg">{{ number_format($order->total_amount, 0, ',', '.') }}đ</span>
                </div>
            </div>

            <p class="mt-4 text-sm text-ink-soft">
                Phương thức thanh toán: {{ $order->payment_method === 'cod' ? 'Thanh toán khi nhận hàng (COD)' : 'Thanh toán qua VNPay' }}
            </p>

            @php
                $paymentNote = match (true) {
                    $order->status === App\Models\Order::STATUS_CANCELLED && $order->payment?->status === App\Models\Payment::STATUS_SUCCESS => 'Shop đã nhận tiền của đơn này nhưng đơn đã huỷ. Shop sẽ liên hệ để hoàn tiền cho bạn.',
                    in_array($order->status, [App\Models\Order::STATUS_PENDING, App\Models\Order::STATUS_CANCELLED], true) && $order->payment?->needsReview() => 'Giao dịch VNPay của đơn này đang được kiểm tra. Vui lòng đừng thanh toán lại, shop sẽ liên hệ với bạn.',
                    $order->isAwaitingPayment() => 'Chưa thanh toán. Đơn tự huỷ sau '.App\Console\Commands\ExpireUnpaidOrders::MINUTES.' phút kể từ lúc đặt nếu chưa nhận được tiền.',
                    default => null,
                };
            @endphp
            @if ($paymentNote)
                <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">{{ $paymentNote }} Cần hỏi gấp, gọi <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="font-semibold text-brand hover:underline whitespace-nowrap">{{ config('shop.phone') }}</a>.</p>
            @endif
        </div>

        @if ($isGuestView ?? false)
            <div class="mt-6 bg-amber-50 border border-amber-200 text-amber-800 rounded-xl px-4 py-3 text-sm">
                Lưu lại đường dẫn này hoặc mã đơn hàng <span class="font-semibold">{{ $order->order_code }}</span> — bạn có thể
                <a href="{{ route('orders.lookup') }}" class="font-semibold underline">tra cứu lại đơn hàng</a>
                bất cứ lúc nào bằng mã đơn và số điện thoại đã đặt.
            </div>
        @else
            <a href="{{ route('orders.index') }}" class="inline-flex items-center min-h-[44px] mt-4 text-brand hover:text-brand-dark font-medium text-sm transition">&larr; Xem tất cả đơn hàng</a>
        @endif
    </div>
</x-shop-layout>
