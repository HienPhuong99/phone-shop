<x-admin-layout title="Đánh giá - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="text-lg font-semibold text-gray-900">Đánh giá</h2>

        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Tên sản phẩm" aria-label="Tìm theo tên sản phẩm" class="text-sm rounded-md border-gray-300">
            <select name="rating" aria-label="Lọc theo số sao" class="text-sm rounded-md border-gray-300">
                <option value="">Tất cả</option>
                @foreach ([5, 4, 3, 2, 1] as $star)
                    <option value="{{ $star }}" {{ (string) request('rating') === (string) $star ? 'selected' : '' }}>{{ $star }} sao</option>
                @endforeach
            </select>
            <select name="status" aria-label="Lọc theo trạng thái" class="text-sm rounded-md border-gray-300">
                <option value="">Tất cả</option>
                <option value="visible" {{ request('status') === 'visible' ? 'selected' : '' }}>Đang hiện</option>
                <option value="hidden" {{ request('status') === 'hidden' ? 'selected' : '' }}>Đã ẩn</option>
            </select>
            <button type="submit" class="bg-brand hover:bg-brand-dark text-white text-sm font-medium px-4 py-2 rounded-md">Lọc</button>
        </form>
    </div>

    <div tabindex="0" role="region" aria-label="Danh sách đánh giá" class="relative bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-50 text-gray-500">
                <tr>
                    <th class="px-4 py-3">Sản phẩm</th>
                    <th class="px-4 py-3">Khách hàng</th>
                    <th class="px-4 py-3">Số sao</th>
                    <th class="px-4 py-3">Nội dung</th>
                    <th class="px-4 py-3">Ngày</th>
                    <th class="px-4 py-3">Trạng thái</th>
                    <th class="px-4 py-3"><span class="sr-only">Thao tác</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($reviews as $review)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('products.show', $review->product) }}" target="_blank" class="text-brand hover:underline">{{ $review->product->name }}</a>
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.customers.show', $review->user) }}" class="text-brand hover:underline">{{ $review->user->name }}</a>
                            <p class="text-xs text-gray-500">{{ $review->user->email }}</p>
                        </td>
                        <td class="px-4 py-3">{{ $review->rating }}/5</td>
                        <td class="px-4 py-3 whitespace-pre-line">{{ $review->content ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $review->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded-full text-xs font-semibold {{ $review->is_hidden ? 'bg-gray-100 text-gray-600' : 'bg-emerald-100 text-emerald-700' }}">
                                {{ $review->is_hidden ? 'Đã ẩn' : 'Đang hiện' }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <form method="POST" action="{{ route('admin.reviews.toggle-hidden', $review) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="text-brand hover:underline">{{ $review->is_hidden ? 'Hiện lại' : 'Ẩn' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.reviews.destroy', $review) }}" onsubmit="return confirm('Xoá đánh giá này?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex items-center min-h-[44px] px-1 text-red-600 hover:underline">Xoá</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-4 text-gray-500">Chưa có đánh giá nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $reviews->links() }}</div>
</x-admin-layout>
