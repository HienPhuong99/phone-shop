<x-admin-layout :title="$customer->name.' - Khách hàng - Admin'">
    <a href="{{ route('admin.customers.index') }}" class="inline-flex items-center min-h-[44px] text-sm text-brand hover:underline">&larr; Danh sách khách hàng</a>

    <div class="bg-white border border-gray-200 rounded-lg p-4 mt-4 mb-6">
        <h1 class="text-lg font-semibold text-gray-900 mb-3">{{ $customer->name }}</h1>
        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div><dt class="text-gray-500">Email</dt><dd>{{ $customer->email }}</dd></div>
            <div><dt class="text-gray-500">Số điện thoại</dt><dd>@if ($customer->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $customer->phone) }}" class="text-brand underline">{{ $customer->phone }}</a>@else—@endif</dd></div>
            <div><dt class="text-gray-500">Ngày đăng ký</dt><dd>{{ $customer->created_at->format('d/m/Y') }}</dd></div>
            <div><dt class="text-gray-500">Số đơn</dt><dd>{{ $customer->orders_count }}</dd></div>
            <div><dt class="text-gray-500">Tổng chi tiêu</dt><dd>{{ number_format($customer->total_spent ?? 0, 0, ',', '.') }}đ</dd></div>
        </dl>
    </div>

    <h2 class="font-semibold text-gray-900 mb-2">Sổ địa chỉ</h2>
    <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100 mb-6">
        @forelse ($customer->addresses as $address)
            <div class="p-4 text-sm">
                <p class="font-medium text-gray-900">{{ $address->recipient_name }} &middot; <a href="tel:{{ preg_replace('/[^0-9+]/', '', $address->phone) }}" class="text-brand underline">{{ $address->phone }}</a>
                    @if ($address->is_default)
                        <span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-brand/10 text-brand-dark">Mặc định</span>
                    @endif
                </p>
                <p class="text-gray-500">{{ $address->address_line }}, {{ $address->province }}</p>
            </div>
        @empty
            <p class="p-4 text-sm text-gray-500">Chưa có địa chỉ.</p>
        @endforelse
    </div>

    <h2 class="font-semibold text-gray-900 mb-2">Đơn hàng gần đây</h2>
    <div tabindex="0" role="region" aria-label="Đơn hàng của khách" class="bg-white border border-gray-200 rounded-lg overflow-x-auto mb-6">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-50 text-gray-500">
                <tr>
                    <th class="px-4 py-3">Mã đơn</th>
                    <th class="px-4 py-3">Tổng tiền</th>
                    <th class="px-4 py-3">Trạng thái</th>
                    <th class="px-4 py-3">Ngày đặt</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($orders as $order)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.orders.show', $order) }}" class="inline-flex items-center min-h-[44px] text-brand hover:underline">#{{ $order->order_code }}</a></td>
                        <td class="px-4 py-3">{{ number_format($order->total_amount, 0, ',', '.') }}đ</td>
                        <td class="px-4 py-3"><x-order-status :order="$order" /></td>
                        <td class="px-4 py-3">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-4 text-gray-500">Chưa có đơn hàng.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="font-semibold text-gray-900 mb-2">Đánh giá</h2>
    <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100">
        @forelse ($reviews as $review)
            <div class="p-4 text-sm">
                <p class="font-medium text-gray-900">{{ $review->product->name }} &middot; {{ $review->rating }}/5
                    @if ($review->is_hidden)
                        <span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">Đã ẩn</span>
                    @endif
                </p>
                @if ($review->content)
                    <p class="text-gray-500 whitespace-pre-line">{{ $review->content }}</p>
                @endif
            </div>
        @empty
            <p class="p-4 text-sm text-gray-500">Chưa có đánh giá.</p>
        @endforelse
    </div>
</x-admin-layout>
