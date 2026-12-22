<x-admin-layout title="Khách hàng - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-lg font-semibold text-gray-900">Khách hàng</h1>

        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Tên, email hoặc số điện thoại" aria-label="Tìm khách hàng" class="text-sm rounded-md border-gray-300 w-64 max-w-full">
            <button type="submit" class="bg-brand hover:bg-brand-dark text-white text-sm font-medium px-4 py-2 rounded-md">Tìm</button>
        </form>
    </div>

    <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100">
        @forelse ($customers as $customer)
            <a href="{{ route('admin.customers.show', $customer) }}" class="flex items-center justify-between gap-3 p-4 hover:bg-gray-50">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900">{{ $customer->name }}</p>
                    <p class="text-sm text-gray-500 break-all">{{ $customer->email }}@if ($customer->phone) · {{ $customer->phone }}@endif</p>
                    <p class="text-xs text-gray-500">Đăng ký {{ $customer->created_at->format('d/m/Y') }}</p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="font-medium text-gray-900">{{ number_format($customer->total_spent ?? 0, 0, ',', '.') }}đ</p>
                    <p class="text-sm text-gray-500">{{ $customer->orders_count }} đơn</p>
                </div>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">Không tìm thấy khách hàng nào.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $customers->links() }}</div>
</x-admin-layout>
