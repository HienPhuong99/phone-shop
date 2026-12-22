<x-admin-layout title="Sửa sản phẩm - Admin">
    <h1 class="text-lg font-semibold text-gray-900 mb-4">Sửa sản phẩm: {{ $product->name }}</h1>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <!-- Thông tin sản phẩm -->
        <section class="bg-white border border-gray-200 rounded-lg p-4">
            <h2 class="font-semibold text-gray-900 mb-4">Thông tin</h2>

            <form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @method('PATCH')

                <div>
                    <x-input-label for="name" value="Tên sản phẩm" />
                    <x-text-input id="name" name="name" class="block mt-1 w-full" :value="old('name', $product->name)" required />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="category_id" value="Danh mục" />
                        <select id="category_id" name="category_id" class="block mt-1 w-full rounded-md border-gray-300" required>
                            <option value="">— Chọn —</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id', $product->category_id) == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="brand_id" value="Thương hiệu" />
                        <select id="brand_id" name="brand_id" class="block mt-1 w-full rounded-md border-gray-300" required>
                            <option value="">— Chọn —</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}" {{ old('brand_id', $product->brand_id) == $brand->id ? 'selected' : '' }}>{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="series_id" value="Dòng sản phẩm" />
                        <select id="series_id" name="series_id" class="block mt-1 w-full rounded-md border-gray-300" required>
                            <option value="">— Chọn —</option>
                            @foreach ($allSeries as $item)
                                <option value="{{ $item->id }}" {{ old('series_id', $product->series_id) == $item->id ? 'selected' : '' }}>{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="base_price" value="Giá gốc" />
                        @if ($product->variants->isNotEmpty())
                            {{-- The model keeps it at the cheapest version's price. --}}
                            <x-text-input id="base_price" name="base_price" type="number" inputmode="numeric" step="1000" class="block mt-1 w-full bg-gray-50" :value="$product->base_price + 0" readonly aria-describedby="base_price_hint" />
                            <p id="base_price_hint" class="mt-1 text-xs text-gray-600">Tự lấy theo phiên bản rẻ nhất. Đổi giá ở mục Phiên bản bên dưới.</p>
                        @else
                            <x-text-input id="base_price" name="base_price" type="number" inputmode="numeric" step="1000" class="block mt-1 w-full" :value="old('base_price', $product->base_price + 0)" required />
                        @endif
                    </div>
                    <div>
                        <x-input-label for="compare_at_price" value="Giá trước khi giảm (không bắt buộc)" />
                        <x-text-input id="compare_at_price" name="compare_at_price" type="number" inputmode="numeric" step="1000" class="block mt-1 w-full" :value="old('compare_at_price', isset($product->compare_at_price) ? $product->compare_at_price + 0 : null)" />
                        <p class="text-xs text-gray-600 mt-1">Để trống nếu không chạy khuyến mãi. Chỉ hiện badge giảm giá khi lớn hơn Giá gốc.</p>
                    </div>
                </div>

                <div>
                    <x-input-label for="status" value="Trạng thái" />
                    <select id="status" name="status" class="block mt-1 w-full rounded-md border-gray-300">
                        <option value="active" {{ old('status', $product->status) === 'active' ? 'selected' : '' }}>Đang bán</option>
                        <option value="inactive" {{ old('status', $product->status) === 'inactive' ? 'selected' : '' }}>Ẩn</option>
                    </select>
                </div>

                @if ($product->thumbnail)
                    <img src="{{ $product->thumbnail_thumb ?? $product->thumbnail }}" alt="Ảnh đại diện hiện tại" class="h-24 w-24 object-cover rounded-md border border-gray-200">
                @endif

                <div>
                    <x-input-label for="thumbnail" value="Đổi ảnh đại diện" />
                    <input type="file" id="thumbnail" name="thumbnail" class="block mt-1 w-full text-sm" accept="image/*">
                    <p class="text-xs text-gray-600 mt-1">Tải ảnh đại diện thật sẽ tự động thay thế ảnh dựng 3D và ẩn dòng chú thích minh hoạ trên trang sản phẩm.</p>
                </div>

                <div>
                    <x-input-label for="specifications" value="Thông số kỹ thuật" />
                    <p class="text-xs text-gray-600 mt-1">Mỗi dòng một thông số, theo định dạng "Tên: Giá trị" (ví dụ: Màn hình: 6.1 inch OLED).</p>
                    <textarea id="specifications" name="specifications" rows="6" class="block mt-1 w-full rounded-md border-gray-300 font-mono text-sm">{{ old('specifications', collect($product->specifications ?? [])->map(fn ($value, $label) => "{$label}: {$value}")->implode("\n")) }}</textarea>
                </div>

                <div>
                    <x-input-label for="spec_highlights" value="Thông số nổi bật" />
                    <p class="text-xs text-gray-600 mt-1">Vài dòng tóm tắt hiện ở đầu trang máy, cùng định dạng "Tên: Giá trị" (ví dụ: Pin: 3.349 mAh). Sửa thông số bên trên thì nhớ sửa cả ở đây.</p>
                    <textarea id="spec_highlights" name="spec_highlights" rows="6" class="block mt-1 w-full rounded-md border-gray-300 font-mono text-sm">{{ old('spec_highlights', collect($product->spec_highlights ?? [])->map(fn ($value, $label) => "{$label}: {$value}")->implode("\n")) }}</textarea>
                </div>

                <div>
                    <x-input-label for="description" value="Mô tả" />
                    <textarea id="description" name="description" rows="5" class="block mt-1 w-full rounded-md border-gray-300">{{ old('description', $product->description) }}</textarea>
                </div>

                <div class="border-t border-gray-100 pt-4">
                    <label class="flex items-center gap-2">
                        <input type="hidden" name="is_featured" value="0">
                        <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $product->is_featured) ? 'checked' : '' }} class="rounded border-gray-300 text-brand">
                        <span class="text-sm font-medium text-gray-700">Hiển thị trong "Sản phẩm nổi bật" ở trang chủ</span>
                    </label>

                    <div class="mt-3">
                        <x-input-label for="featured_tagline" value="Slogan / giới thiệu ngắn (hiển thị trên trang chủ)" />
                        <x-text-input id="featured_tagline" name="featured_tagline" class="block mt-1 w-full" :value="old('featured_tagline', $product->featured_tagline)" maxlength="160" />
                        <p class="text-xs text-gray-600 mt-1">Ví dụ: "Camera vượt trội, hiệu năng đỉnh cao." Tối đa 160 ký tự.</p>
                    </div>
                </div>

                <button type="submit" class="bg-brand hover:bg-brand-dark text-white font-medium px-6 py-2 rounded-md">Lưu thay đổi</button>
            </form>
        </section>

        <div class="space-y-8">
            <!-- Biến thể -->
            <section class="bg-white border border-gray-200 rounded-lg p-4">
                <h2 class="font-semibold text-gray-900 mb-4">Biến thể</h2>

                <div class="space-y-3 mb-4">
                    @foreach ($product->variants as $variant)
                        {{-- A refused save comes back with what was typed, in the form it was typed in. --}}
                        @php($typed = fn (string $field, $saved) => (string) old('variant_id') === (string) $variant->id ? old($field, $saved) : $saved)
                        {{-- Delete lives in its own form (forms cannot nest); its button sits in this card via form=. --}}
                        <form id="delete-variant-{{ $variant->id }}" method="POST" action="{{ route('admin.products.variants.destroy', [$product, $variant]) }}" onsubmit="return confirm(@js('Xoá biến thể '.$variant->color.' - '.$variant->storage.'?'))">
                            @csrf
                            @method('DELETE')
                        </form>
                        <form method="POST" action="{{ route('admin.products.variants.update', [$product, $variant]) }}" class="grid grid-cols-2 gap-2 rounded-md border border-gray-200 p-3">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                            <label class="block col-span-2">
                                <span class="block text-xs font-medium text-gray-600">Màu</span>
                                <input type="text" name="color" value="{{ $typed('color', $variant->color) }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm">
                            </label>
                            <label class="block">
                                <span class="block text-xs font-medium text-gray-600">Dung lượng</span>
                                <input type="text" name="storage" value="{{ $typed('storage', $variant->storage) }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm">
                            </label>
                            <label class="block">
                                <span class="block text-xs font-medium text-gray-600">Tồn kho</span>
                                <input type="number" inputmode="numeric" name="stock_quantity" value="{{ $typed('stock_quantity', $variant->stock_quantity) }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" min="0">
                            </label>
                            <input type="hidden" name="stock_seen" value="{{ $typed('stock_seen', $variant->stock_quantity) }}">
                            <label class="block col-span-2">
                                <span class="block text-xs font-medium text-gray-600">Giá (đ)</span>
                                <input type="number" inputmode="numeric" name="price" value="{{ $typed('price', $variant->price + 0) }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" min="1000">
                            </label>
                            <label class="block col-span-2">
                                <span class="block text-xs font-medium text-gray-600">SKU</span>
                                <input type="text" name="sku" value="{{ $typed('sku', $variant->sku) }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm">
                            </label>
                            <div class="col-span-2 flex items-center justify-between gap-2">
                                <button type="submit" class="inline-flex items-center min-h-[44px] px-1 text-sm font-medium text-brand-dark hover:underline">Lưu</button>
                                <button type="submit" form="delete-variant-{{ $variant->id }}" class="inline-flex items-center min-h-[44px] px-1 text-sm text-red-600 hover:underline">Xoá biến thể này</button>
                            </div>
                        </form>
                    @endforeach
                </div>

                <div class="border-t border-gray-100 mt-4 pt-4">
                    <p class="text-sm font-medium text-gray-700 mb-2">Thêm biến thể mới</p>
                    @php($typed = fn (string $field) => old('variant_id') === null ? old($field) : null)
                    <form method="POST" action="{{ route('admin.products.variants.store', $product) }}" class="grid grid-cols-2 gap-2">
                        @csrf
                        <label class="block col-span-2">
                            <span class="block text-xs font-medium text-gray-600">Màu</span>
                            <input type="text" name="color" value="{{ $typed('color') }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" required>
                        </label>
                        <label class="block">
                            <span class="block text-xs font-medium text-gray-600">Dung lượng</span>
                            <input type="text" name="storage" value="{{ $typed('storage') }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" required>
                        </label>
                        <label class="block">
                            <span class="block text-xs font-medium text-gray-600">Tồn kho</span>
                            <input type="number" inputmode="numeric" name="stock_quantity" value="{{ $typed('stock_quantity') }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" min="0" required>
                        </label>
                        <label class="block col-span-2">
                            <span class="block text-xs font-medium text-gray-600">Giá (đ)</span>
                            <input type="number" inputmode="numeric" name="price" value="{{ $typed('price') }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" min="1000" required>
                        </label>
                        <label class="block col-span-2">
                            <span class="block text-xs font-medium text-gray-600">SKU</span>
                            <input type="text" name="sku" value="{{ $typed('sku') }}" class="mt-0.5 w-full rounded-md border-gray-300 text-sm" required>
                        </label>
                        <div class="col-span-2">
                            <button type="submit" class="text-white bg-brand hover:bg-brand-dark px-3 py-1.5 rounded-md text-sm">Thêm</button>
                        </div>
                    </form>
                </div>
            </section>

            <!-- Ảnh -->
            <section class="bg-white border border-gray-200 rounded-lg p-4">
                <h2 class="font-semibold text-gray-900 mb-4">Ảnh sản phẩm</h2>

                <div class="grid grid-cols-4 gap-2 mb-4">
                    @foreach ($product->images as $image)
                        <div class="relative">
                            <img src="{{ $image->thumb_url ?? $image->url }}" alt="Ảnh sản phẩm {{ $loop->iteration }}" class="w-full aspect-square bg-white p-1 object-contain rounded-md border border-gray-200">
                            <form method="POST" action="{{ route('admin.products.images.destroy', [$product, $image]) }}" onsubmit="return confirm('Xoá ảnh này?')" class="absolute top-1 right-1">
                                @csrf
                                @method('DELETE')
                                <button type="submit" aria-label="Xoá ảnh" class="relative flex items-center justify-center bg-white/90 text-red-600 text-sm leading-none rounded-full w-7 h-7 before:absolute before:-inset-2 before:content-[''] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-600">×</button>
                            </form>
                        </div>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.products.images.store', $product) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="file" name="images[]" accept="image/*" multiple required aria-label="Chọn ảnh để thêm" class="text-sm max-w-full">
                    <button type="submit" class="min-h-[44px] text-white bg-brand hover:bg-brand-dark px-4 py-2 rounded-md text-sm font-medium">Thêm ảnh</button>
                </form>
                <p class="text-xs text-gray-600 mt-2">Chọn được tối đa 5 ảnh mỗi lần, mỗi ảnh không quá 12 MB.</p>
            </section>
        </div>
    </div>
</x-admin-layout>
