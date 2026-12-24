<x-admin-layout title="Đơn hàng #{{ $order->order_code }} - Admin">
    <div class="max-w-2xl">
        <div class="bg-white border border-gray-200 rounded-lg p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h1 class="text-lg font-semibold text-gray-900">Đơn hàng #{{ $order->order_code }}</h1>
                    <p class="text-sm text-gray-500">{{ $order->created_at->format('d/m/Y H:i') }} — {{ $order->user?->name ?? 'Khách vãng lai' }}</p>
                </div>

                <form method="POST" action="{{ route('admin.orders.update', $order) }}" class="flex items-center gap-2"
                      onsubmit="return this.status.value === @js($order->status)
                          || (this.status.value === 'cancelled' ? confirm(@js('Huỷ đơn '.$order->order_code.'? Hàng sẽ được trả lại kho và đơn đã huỷ không mở lại được.'))
                          : this.status.value !== 'completed' || confirm(@js('Đánh dấu đơn '.$order->order_code.' hoàn thành? Đơn hoàn thành không đổi trạng thái được nữa.')))">
                    @csrf
                    @method('PATCH')
                    <select name="status" aria-label="Trạng thái đơn hàng" class="text-sm rounded-md border-gray-300">
                        @foreach (['pending' => 'Chờ xử lý', 'paid' => 'Đã thanh toán', 'shipping' => 'Đang giao', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã huỷ'] as $value => $label)
                            <option value="{{ $value }}" {{ $order->status === $value ? 'selected' : '' }} @disabled(in_array($order->status, ['completed', 'cancelled'], true) && $value !== $order->status)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="text-sm bg-brand hover:bg-brand-dark text-white px-3 py-1.5 rounded-md">Cập nhật</button>
                </form>
            </div>

            @if ($order->address)
                <div class="mb-4 text-sm">
                    <p class="font-medium text-gray-900">Giao đến</p>
                    <p class="text-gray-600">{{ $order->address->recipient_name }} — <a href="tel:{{ preg_replace('/[^0-9+]/', '', $order->address->phone) }}" class="font-medium text-brand underline">{{ $order->address->phone }}</a></p>
                    <p class="text-gray-600">{{ $order->address->address_line }}{{ $order->address->province ? ', '.$order->address->province : '' }}</p>
                </div>
            @endif

            <div class="divide-y divide-gray-100 border-t border-gray-100">
                @foreach ($order->items as $item)
                    <div class="flex justify-between gap-3 py-3 text-sm">
                        <span class="text-gray-600">{{ $item->product_name_snapshot }} ({{ $item->variant_label_snapshot }}) x{{ $item->quantity }}</span>
                        <span class="shrink-0 text-gray-900">{{ number_format($item->subtotal, 0, ',', '.') }}đ</span>
                    </div>
                @endforeach
            </div>

            <div class="border-t border-gray-100 pt-3 mt-3 space-y-1 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-600">Tạm tính</span>
                    <span class="text-gray-900">{{ number_format($order->items->sum(fn ($item) => $item->price_snapshot * $item->quantity), 0, ',', '.') }}đ</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">Phí vận chuyển</span>
                    <span class="text-gray-900">{{ $order->shipping_fee > 0 ? number_format($order->shipping_fee, 0, ',', '.').'đ' : 'Miễn phí' }}</span>
                </div>
                @if ($order->discount_amount > 0)
                    <div class="flex justify-between">
                        <span class="text-gray-600">Giảm giá{{ $order->coupon_code ? " ({$order->coupon_code})" : '' }}</span>
                        <span class="text-emerald-700">−{{ number_format($order->discount_amount, 0, ',', '.') }}đ</span>
                    </div>
                @endif
                <div class="flex justify-between font-semibold text-base">
                    <span>Tổng cộng</span>
                    <span class="text-brand">{{ number_format($order->total_amount, 0, ',', '.') }}đ</span>
                </div>
            </div>

            <p class="mt-4 text-sm text-gray-500">
                Phương thức: {{ $order->payment_method === 'cod' ? 'COD' : strtoupper($order->payment_method) }}
                @if ($order->payment)
                    — Thanh toán: {{ ['pending' => $order->payment->needsReview() ? 'Cần kiểm tra' : 'Chờ thanh toán', 'success' => 'Đã thanh toán', 'failed' => 'Thất bại'][$order->payment->status] ?? $order->payment->status }}
                    @if ($order->payment->transaction_id)
                        (mã GD {{ $order->payment->transaction_id }})
                    @endif
                @endif
            </p>

            @if ($order->status === 'cancelled' && $order->payment?->status === 'success')
                <p role="alert" class="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-800">
                    Đơn đã huỷ nhưng khách đã thanh toán qua VNPay: cần hoàn tiền cho khách.
                </p>
            @elseif (in_array($order->status, ['pending', 'cancelled'], true) && $order->payment?->needsReview())
                <p role="alert" class="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm font-semibold text-red-800">
                    Khách có thể đã bị trừ tiền nhưng VNPay chưa xác nhận. Tìm mã GD này trên trang quản trị VNPay:
                    {{ $order->status === 'pending' ? 'đã nhận tiền thì chuyển đơn sang "Đã thanh toán", chưa nhận thì huỷ đơn. Đơn này không tự huỷ.' : 'đã nhận tiền thì hoàn lại cho khách, vì đơn đã huỷ.' }}
                </p>
            @endif
        </div>

        @if ($order->status !== 'cancelled')
            <form method="POST" action="{{ route('admin.orders.devices.update', $order) }}" class="mt-4 bg-white border border-gray-200 rounded-lg p-6">
                @csrf
                @method('PUT')
                <h2 class="font-semibold text-gray-900">IMEI máy giao cho khách</h2>
                <p class="mt-1 text-sm text-gray-500">Mỗi dòng một IMEI, gõ tay hoặc quét mã vạch. Khách tra được hạn bảo hành theo số này. Đổi máy 1 đổi 1 thì thay số cũ bằng số mới, hạn bảo hành vẫn tính từ ngày mua.</p>
                @php $typed = is_array(old('imeis')) ? old('imeis') : []; @endphp
                @foreach ($order->items as $item)
                    <div class="mt-4">
                        <label for="imeis-{{ $item->id }}" class="flex justify-between gap-3 text-sm text-gray-700">
                            <span>{{ $item->product_name_snapshot }} ({{ $item->variant_label_snapshot }})</span>
                            <span class="shrink-0 {{ $item->devices->count() < $item->quantity ? 'text-amber-700' : 'text-emerald-700' }}">Đã ghi {{ $item->devices->count() }}/{{ $item->quantity }}</span>
                        </label>
                        <textarea id="imeis-{{ $item->id }}" name="imeis[{{ $item->id }}]" rows="{{ min($item->quantity, 6) }}" inputmode="numeric" autocomplete="off" spellcheck="false" class="mt-1 block w-full rounded-md border-gray-300 text-sm tabular-nums">{{ array_key_exists($item->id, $typed) && ! is_array($typed[$item->id]) ? $typed[$item->id] : $item->devices->pluck('imei')->implode("\n") }}</textarea>
                    </div>
                @endforeach
                <button type="submit" class="mt-4 text-sm bg-brand hover:bg-brand-dark text-white px-3 py-1.5 rounded-md">Lưu IMEI</button>
            </form>
        @endif

        <a href="{{ route('admin.orders.index') }}" class="inline-flex items-center min-h-[44px] mt-2 text-brand hover:underline text-sm">&larr; Quay lại danh sách</a>
    </div>
</x-admin-layout>
