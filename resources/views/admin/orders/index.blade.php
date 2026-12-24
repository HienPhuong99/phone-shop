<x-admin-layout title="Đơn hàng - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-lg font-semibold text-gray-900">Đơn hàng</h1>

        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="search" name="q" value="{{ request('q') }}" aria-label="Tìm đơn" placeholder="Mã đơn, SĐT, tên, IMEI" class="text-sm rounded-md border-gray-300 w-56">
            <select name="status" aria-label="Lọc theo trạng thái" onchange="this.form.submit()" class="text-sm rounded-md border-gray-300">
                <option value="">Tất cả trạng thái</option>
                @foreach (['pending' => 'Chờ xử lý', 'paid' => 'Đã thanh toán', 'shipping' => 'Đang giao', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã huỷ'] as $value => $label)
                    <option value="{{ $value }}" {{ request('status') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="text-sm font-medium px-3 py-2 rounded-md bg-gray-900 text-white">Tìm</button>
        </form>
    </div>

    <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100">
        @forelse ($orders as $order)
            <a href="{{ route('admin.orders.show', $order) }}" class="flex items-center justify-between p-4 hover:bg-gray-50">
                <div>
                    <p class="font-medium text-gray-900">#{{ $order->order_code }}</p>
                    <p class="text-sm text-gray-500">{{ $order->address?->recipient_name ?? $order->user?->name ?? 'Khách vãng lai' }} — {{ $order->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <div class="text-right">
                    <p class="font-medium text-gray-900">{{ number_format($order->total_amount, 0, ',', '.') }}đ</p>
                    <x-order-status :order="$order" class="mt-0.5" />
                </div>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">{{ request()->hasAny(['q', 'status']) ? 'Không có đơn nào khớp.' : 'Chưa có đơn hàng nào.' }}</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
</x-admin-layout>
