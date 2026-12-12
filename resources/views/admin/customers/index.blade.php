<x-admin-layout title="Khách hàng - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="text-lg font-semibold text-gray-900">Khách hàng</h2>

        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Tên, email hoặc số điện thoại" class="text-sm rounded-md border-gray-300 w-64">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium px-4 py-2 rounded-md">Tìm</button>
        </form>
    </div>

    <div class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-50 text-gray-500">
                <tr>
                    <th class="px-4 py-3">Tên</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Số điện thoại</th>
                    <th class="px-4 py-3">Số đơn</th>
                    <th class="px-4 py-3">Tổng chi tiêu</th>
                    <th class="px-4 py-3">Ngày đăng ký</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($customers as $customer)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.customers.show', $customer) }}" class="text-indigo-600 hover:underline">{{ $customer->name }}</a></td>
                        <td class="px-4 py-3">{{ $customer->email }}</td>
                        <td class="px-4 py-3">{{ $customer->phone ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $customer->orders_count }}</td>
                        <td class="px-4 py-3">{{ number_format($customer->total_spent ?? 0, 0, ',', '.') }}đ</td>
                        <td class="px-4 py-3">{{ $customer->created_at->format('d/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-4 text-gray-500">Không tìm thấy khách hàng nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $customers->links() }}</div>
</x-admin-layout>
