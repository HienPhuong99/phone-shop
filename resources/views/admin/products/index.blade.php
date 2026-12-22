<x-admin-layout title="Sản phẩm - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-lg font-semibold text-gray-900">Sản phẩm</h1>
        <a href="{{ route('admin.products.create') }}" class="bg-brand hover:bg-brand-dark text-white text-sm font-medium px-4 py-2 rounded-md">+ Thêm sản phẩm</a>
    </div>

    <form method="GET" class="mb-4">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Tìm theo tên hoặc SKU..." aria-label="Tìm sản phẩm theo tên hoặc SKU" class="rounded-md border-gray-300 text-sm w-64">
    </form>

    <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100">
        @foreach ($products as $product)
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900">{{ $product->name }}</p>
                    <p class="text-sm text-gray-500">{{ $product->series->name }} — {{ $product->category->name }} — {{ number_format($product->base_price, 0, ',', '.') }}đ</p>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <span class="whitespace-nowrap px-2 py-1 rounded-full text-xs {{ $product->status === 'active' ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' }}">
                        {{ $product->status === 'active' ? 'Đang bán' : 'Ẩn' }}
                    </span>
                    <a href="{{ route('admin.products.edit', $product) }}" class="inline-flex items-center min-h-[44px] px-1 text-brand hover:underline">Sửa</a>
                    <form method="POST" action="{{ route('admin.products.toggle-status', $product) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex items-center min-h-[44px] px-1 text-amber-700 hover:underline">
                            {{ $product->status === 'active' ? 'Ẩn' : 'Hiện' }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.products.toggle-featured', $product) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" aria-pressed="{{ $product->is_featured ? 'true' : 'false' }}" title="{{ $product->is_featured ? 'Bỏ nổi bật' : 'Thêm vào nổi bật' }}" class="inline-flex items-center justify-center min-h-[44px] min-w-[44px] {{ $product->is_featured ? 'text-amber-400' : 'text-gray-300' }} hover:text-amber-400">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" class="w-5 h-5">
                                <path d="M10 1.5l2.6 5.27 5.82.85-4.21 4.1 1 5.8L10 14.8l-5.21 2.74 1-5.8-4.21-4.1 5.82-.85L10 1.5z" />
                            </svg>
                            {{-- A bare star means nothing on a phone, where the title never shows. --}}
                            <span class="ml-1 text-sm {{ $product->is_featured ? 'text-amber-700' : 'text-gray-500' }}">Nổi bật</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}" onsubmit="return confirm('Xoá vĩnh viễn sản phẩm này? Nếu chỉ muốn ngừng bán, hãy dùng nút Ẩn thay vì Xoá.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center min-h-[44px] px-1 text-red-600 hover:underline">Xoá</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4">{{ $products->links() }}</div>
</x-admin-layout>
