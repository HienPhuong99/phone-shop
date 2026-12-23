@php
    $variantsData = $product->variants->map(fn ($variant) => [
        'id' => $variant->id,
        'color' => $variant->color,
        'storage' => $variant->storage,
        'price' => (float) $variant->price,
        'stock' => $variant->stock_quantity,
        'sku' => $variant->sku,
    ]);

    // ?phien-ban= from a filtered list opens the version the card showed.
    $initialVariant = $product->variants->firstWhere('id', (int) request()->query('phien-ban')) ?? $product->cheapestMatchingVariant([]);

    // Our own render of the phone in each colour; none when the shop
    // uploaded a photo, which picking a colour never replaces.
    $renders = $product->illustration
        ? $product->variants->pluck('color')->unique()->mapWithKeys(fn (string $color) => [$color => $product->illustrationIn($color)])
        : collect();

    $photos = collect()
        ->when($product->thumbnail && ! $product->illustration, fn ($c) => $c->push([
            'url' => $product->thumbnail,
            'thumb' => $product->thumbnail_thumb ?? $product->thumbnail,
            'alt' => $product->name,
        ]))
        ->merge($product->images->map(fn ($image) => [
            'url' => $image->url,
            'thumb' => $image->thumb_url ?? $image->url,
            'alt' => $product->name,
        ]));

    // concat(), not prepend(): $photos must stay the uploaded ones only.
    $galleryImages = collect($product->illustration ? [$product->illustrationIn($initialVariant?->color)] : [])
        ->concat($photos)
        ->whenEmpty(fn ($c) => $c->push(['url' => $product->picture(), 'thumb' => $product->picture(), 'alt' => $product->name]));

    // Real photos first. The shared link needs a JPG of the render; without
    // one the layout falls back to the shop's own picture.
    $shareImage = $photos->first()['url'] ?? $product->share_image;
    $schemaImages = $photos->isEmpty() ? collect([$shareImage ?? $product->thumbnail])->filter() : $photos->pluck('url');

    // Only specs both products actually have, so the table never shows a
    // blank cell.
    $comparisonSpecLabels = $comparisonProduct
        ? collect($product->specifications ?? [])
            ->keys()
            ->intersect(collect($comparisonProduct->specifications ?? [])->keys())
            ->take(6)
        : collect();

    // The same price the page opens on: the cheapest version in stock.
    $offerPrice = $product->offer_price;

    $descriptionText = trim(preg_replace('/\s+/', ' ', (string) $product->description));
    $metaDescription = $descriptionText !== ''
        ? Illuminate\Support\Str::limit("{$product->name} cũ xách tay, bảo hành 12 tháng. {$descriptionText}", 155)
        : "{$product->name} cũ xách tay, giá ".number_format($offerPrice, 0, ',', '.')."đ tại ".config('app.name').". Bảo hành 12 tháng, miễn phí giao toàn quốc.";

    $canonical = route('products.show', $product->slug);

    $productSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product->name,
        'description' => $metaDescription,
        'image' => $schemaImages->map(fn ($u) => url($u))->values()->all(),
        'brand' => ['@type' => 'Brand', 'name' => $product->brand?->name ?? 'Apple'],
        'offers' => [
            '@type' => 'Offer',
            'url' => $canonical,
            'itemCondition' => 'https://schema.org/UsedCondition',
            'priceCurrency' => 'VND',
            'price' => (string) $offerPrice,
            'availability' => $product->total_stock > 0
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock',
        ],
    ];

    // Star ratings only show up in Google's results when the page backs
    // them with real review data, so this is added only once a product
    // actually has reviews.
    if ($product->reviews_count > 0) {
        $productSchema['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => (string) round((float) $product->reviews_avg_rating, 1),
            'reviewCount' => (string) $product->reviews_count,
            'bestRating' => '5',
            'worstRating' => '1',
        ];
    }

    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => collect([
            ['name' => 'Trang chủ', 'item' => route('home')],
            ['name' => 'Sản phẩm', 'item' => route('products.index')],
            ['name' => $product->series?->name, 'item' => route('products.index', ['series' => $product->series?->slug])],
            ['name' => $product->name, 'item' => $canonical],
        ])
            ->filter(fn (array $crumb) => filled($crumb['name']))
            ->values()
            ->map(fn (array $crumb, int $index) => ['@type' => 'ListItem', 'position' => $index + 1] + $crumb)
            ->all(),
    ];
@endphp

<x-shop-layout
    :title="$product->name.' - '.config('app.name')"
    :hide-bottom-nav="true"
    :description="$metaDescription"
    :og-image="$shareImage ? url($shareImage) : null"
    :canonical="$canonical"
    og-type="product"
>
    <x-slot:head>
        {{--
            Plain json_encode(), not Js::from() — Js::from() wraps its
            output in a JSON.parse(...) JS expression (meant for a JS
            variable assignment), but application/ld+json needs the
            script tag's textContent to parse as JSON on its own.
            json_encode()'s default slash-escaping keeps a stray
            "</script>" in any field from breaking out of the tag.
        --}}
        <script type="application/ld+json">{!! json_encode($productSchema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        <script type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>
    <div
        class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 pb-28 sm:pb-8"
        x-data="{
            variants: {{ Illuminate\Support\Js::from($variantsData) }},
            gallery: {{ Illuminate\Support\Js::from($galleryImages) }},
            renders: {{ Illuminate\Support\Js::from($renders) }},
            compareAtPrice: {{ $product->compare_at_price ? (float) $product->compare_at_price : 'null' }},
            activeImage: 0,
            selectedId: {{ $initialVariant?->id ?? 'null' }},
            quantity: 1,
            init() {
                this.$watch('selectedId', () => {
                    // Adding to the cart, reloading or coming Back returns to this version.
                    const url = new URL(location.href);
                    url.searchParams.set('phien-ban', this.selectedId);
                    history.replaceState(history.state, '', url);
                    if (this.quantity > this.maxQuantity) {
                        this.quantity = this.maxQuantity;
                    }
                    this.showColor();
                });
            },
            get colorNotDrawn() {
                return this.renders[this.selected?.color]?.drawn === false;
            },
            // Our render takes the picked colour; it is always the first picture.
            showColor() {
                const render = this.renders[this.selected?.color];
                if (!render || render.url === this.gallery[0].url) return;
                const commit = () => { this.gallery[0] = this.renders[this.selected.color]; };
                this.activeImage === 0 ? window.swapPicture([this.$refs.picture], render.url, 0, commit) : commit();
            },
            switchImage(index) {
                if (index === this.activeImage) return;
                window.swapPicture([this.$refs.zoomed, this.$refs.picture], this.gallery[index].url, index > this.activeImage ? 1 : -1, () => {
                    this.activeImage = index;
                    // A colour picked a moment ago may have been overtaken by this change.
                    this.gallery[0] = this.renders[this.selected?.color] ?? this.gallery[0];
                });
            },
            get selected() {
                return this.variants.find(v => v.id === this.selectedId) ?? null;
            },
            // AddToCartRequest takes at most 20 at a time; stopping here keeps
            // the stepper from offering a number the server then refuses.
            get maxQuantity() {
                return Math.max(1, Math.min(this.selected?.stock ?? 1, 20));
            },
            get currentPrice() {
                return this.selected?.price ?? {{ (float) $product->base_price }};
            },
            get savings() {
                // The was-price belongs to the cheapest version only: a dearer
                // one still under it is not on sale.
                if (!this.compareAtPrice || this.currentPrice !== {{ (float) $product->base_price }} || this.compareAtPrice <= this.currentPrice) return null;
                return this.compareAtPrice - this.currentPrice;
            },
            get monthlyInstallment() {
                return Math.round(this.currentPrice / 12);
            },
            get colors() {
                return [...new Set(this.variants.map(v => v.color))];
            },
            get storagesForColor() {
                return this.variants.filter(v => v.color === this.selected?.color).map(v => v.storage);
            },
            selectColor(color) {
                // Keep the storage already picked when the new colour has it.
                const match = this.variants.find(v => v.color === color && v.storage === this.selected?.storage)
                    ?? this.variants.find(v => v.color === color);
                if (match) this.selectedId = match.id;
            },
            selectStorage(storage) {
                const match = this.variants.find(v => v.color === this.selected?.color && v.storage === storage);
                if (match) this.selectedId = match.id;
            },
            priceForStorage(storage) {
                const match = this.variants.find(v => v.color === this.selected?.color && v.storage === storage);
                return match?.price ?? 0;
            },
            // The exact tone of this model (the renders use the same one); the
            // list below is for phones the shop added itself.
            dots: {{ Illuminate\Support\Js::from((object) $product->colorTones()) }},
            colorDot(color) {
                if (this.dots[color]) return this.dots[color];
                const c = (color || '').toLowerCase();
                const map = [
                    [['titan sa mạc', 'desert'], '#c5a68a'],
                    [['titan tự nhiên'], '#9c9490'],
                    [['titan xanh'], '#3d4a4d'],
                    [['titan trắng'], '#e6e2da'],
                    [['titan đen'], '#3a3a3c'],
                    [['midnight green'], '#4e5850'],
                    [['midnight'], '#1d1d20'],
                    [['starlight'], '#f0e6d5'],
                    [['space black'], '#2b2a29'],
                    [['deep purple'], '#5f5470'],
                    [['tím'], '#d9cfe3'],
                    [['sierra blue'], '#a6c2d8'],
                    [['pacific blue'], '#37535e'],
                    [['than chì'], '#54524f'],
                    [['xanh mòng két', 'teal'], '#adc8bf'],
                    [['xanh lưu ly', 'ultramarine'], '#94a6f3'],
                    [['xanh lục bảo'], '#394c38'],
                    [['xanh dương'], '#4a6fa5'],
                    [['xanh lá'], '#c9d5c2'],
                    [['xanh'], '#5a7d9a'],
                    [['hồng pastel'], '#e8c6c6'],
                    [['hồng'], '#e0b8bf'],
                    [['đỏ', '(product)red'], '#b01e2e'],
                    [['vàng'], '#e8d9a0'],
                    [['bạc'], '#d6d6d6'],
                    [['xám', 'gray'], '#6e6e73'],
                    [['đen'], '#1c1c1e'],
                    [['trắng'], '#f5f5f0'],
                ];
                for (const [keywords, hex] of map) {
                    if (keywords.some(k => c.includes(k))) return hex;
                }
                return '#a3a3a3';
            },
        }"
    >
        <nav aria-label="Đường dẫn" class="text-sm text-ink-soft mb-6">
            <a href="{{ route('home') }}" class="hover:text-brand transition">Trang chủ</a> /
            <a href="{{ route('products.index') }}" class="hover:text-brand transition">Sản phẩm</a> /
            <a href="{{ route('products.index', ['series' => $product->series->slug]) }}" class="hover:text-brand transition">{{ $product->series->name }}</a> /
            <span class="text-ink font-medium">{{ $product->name }}</span>
        </nav>

        <div class="grid grid-cols-1 lg:grid-cols-[1fr_400px] gap-8 lg:gap-10 items-start">
            <!-- Ảnh sản phẩm -->
            <div>
                <div class="relative aspect-square bg-white border border-line rounded-2xl shadow-sm overflow-hidden p-6 sm:p-10 flex items-center justify-center group">
                    <span class="absolute top-3 left-3 z-10 bg-white/90 backdrop-blur border border-line/60 text-[11px] font-bold tracking-wide uppercase text-brand px-2.5 py-1 rounded-full shadow-sm">Hàng cũ xách tay</span>

                    <button
                        type="button"
                        @click="$refs.lightbox.showModal()"
                        data-no-press
                        aria-label="Phóng to ảnh sản phẩm"
                        class="w-full h-full flex items-center justify-center cursor-zoom-in focus:outline-none focus-visible:ring-2 focus-visible:ring-brand rounded-xl"
                    >
                        <img
                            src="{{ $galleryImages->first()['url'] }}"
                            :src="gallery[activeImage]?.url"
                            alt="{{ $galleryImages->first()['alt'] }}"
                            :alt="gallery[activeImage]?.alt"
                            fetchpriority="high"
                            x-ref="picture"
                            data-picture
                            decoding="async"
                            class="w-full h-full object-contain"
                        >
                    </button>

                    <span
                        aria-hidden="true"
                        class="absolute bottom-3 right-3 z-10 w-9 h-9 rounded-full bg-white/90 border border-line text-ink-soft group-hover:text-brand group-hover:border-brand flex items-center justify-center shadow-sm transition pointer-events-none"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 12a7.5 7.5 0 0012.15 4.65zM11 8v6m-3-3h6" />
                        </svg>
                    </span>
                </div>

                <!-- Lightbox phóng to ảnh: <dialog> tự giữ tiêu điểm, tự đóng bằng Esc -->
                <dialog
                    x-ref="lightbox"
                    aria-label="Ảnh phóng to {{ $product->name }}"
                    @click.self="$el.close()"
                    @keydown.left="switchImage((activeImage - 1 + gallery.length) % gallery.length)"
                    @keydown.right="switchImage((activeImage + 1) % gallery.length)"
                    class="zoom fixed inset-0 m-0 w-full h-full max-w-none max-h-none bg-black/80 backdrop-blur-sm open:flex items-center justify-center p-4 sm:p-8"
                >
                    <button
                        type="button"
                        @click="$refs.lightbox.close()"
                        aria-label="Đóng ảnh phóng to"
                        class="absolute top-4 right-4 z-10 w-10 h-10 rounded-full bg-white/95 text-ink hover:text-brand flex items-center justify-center shadow-md transition"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                    <template x-if="gallery.length > 1">
                        <button
                            type="button"
                            @click="switchImage((activeImage - 1 + gallery.length) % gallery.length)"
                            aria-label="Ảnh trước"
                            class="absolute left-3 sm:left-6 top-1/2 -translate-y-1/2 z-10 w-10 h-10 rounded-full bg-white/95 text-ink hover:text-brand flex items-center justify-center shadow-md transition"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6" />
                            </svg>
                        </button>
                    </template>

                    <div class="relative overflow-hidden max-w-3xl w-full max-h-[85vh] bg-white rounded-2xl p-4 sm:p-8 shadow-2xl flex items-center justify-center">
                        <img
                            :src="gallery[activeImage]?.url"
                            :alt="gallery[activeImage]?.alt"
                            x-ref="zoomed"
                            class="max-w-full max-h-[75vh] object-contain"
                        >
                    </div>

                    <template x-if="gallery.length > 1">
                        <button
                            type="button"
                            @click="switchImage((activeImage + 1) % gallery.length)"
                            aria-label="Ảnh tiếp theo"
                            class="absolute right-3 sm:right-6 top-1/2 -translate-y-1/2 z-10 w-10 h-10 rounded-full bg-white/95 text-ink hover:text-brand flex items-center justify-center shadow-md transition"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6" />
                            </svg>
                        </button>
                    </template>
                </dialog>

                @if ($product->illustration)
                    {{-- invisible, not hidden, on a real photo: the small pictures below stay put. --}}
                    <p :class="activeImage === 0 ? '' : 'invisible'" class="mt-3 text-sm text-center text-ink-soft">
                        <span x-show="colorNotDrawn" x-cloak>Chưa có ảnh màu <span x-text="selected?.color"></span>, đây là ảnh máy này màu khác.</span>
                        <span x-show="! colorNotDrawn" x-text="gallery[0].note">{{ $galleryImages->first()['note'] }}</span>
                        <a href="{{ route('pages.contact') }}" class="underline underline-offset-2 hover:text-brand transition">Liên hệ shop để xem ảnh thật của máy.</a>
                    </p>
                @endif

                @if ($galleryImages->count() > 1)
                    <div class="mt-4 grid grid-cols-5 gap-3">
                        @foreach ($galleryImages as $index => $image)
                            <button
                                type="button"
                                @click="switchImage({{ $index }})"
                                aria-label="Xem ảnh {{ $index + 1 }}"
                                :aria-current="activeImage === {{ $index }} ? 'true' : null"
                                :class="activeImage === {{ $index }} ? 'border-brand ring-1 ring-brand' : 'border-line hover:border-brand/60'"
                                class="aspect-square bg-white p-1.5 border-[1.5px] rounded-xl overflow-hidden transition flex items-center justify-center"
                            >
                                <img src="{{ $image['thumb'] }}" :src="gallery[{{ $index }}].thumb" alt="" loading="lazy" decoding="async" class="w-full h-full object-contain">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Hộp mua hàng -->
            <div class="lg:sticky lg:top-24">
                <p class="text-xs font-bold tracking-wide uppercase text-brand">{{ $product->series->name }}</p>
                <h1 class="mt-1 font-bold text-2xl sm:text-3xl text-ink leading-tight">{{ $product->name }}</h1>

                <div class="mt-3 flex items-baseline gap-2 flex-wrap">
                    <p
                        class="text-brand text-3xl font-extrabold"
                        x-roll="new Intl.NumberFormat('vi-VN').format(currentPrice) + 'đ'"
                    ></p>
                    <template x-if="savings">
                        <p class="text-sm text-ink-soft line-through" x-text="new Intl.NumberFormat('vi-VN').format(compareAtPrice) + 'đ'"></p>
                    </template>
                    <p class="text-xs text-ink-soft">(Đã bao gồm VAT)</p>
                </div>

                <template x-if="savings">
                    <p class="mt-1 text-xs font-semibold text-[#c2410c]" x-text="`Tiết kiệm ${new Intl.NumberFormat('vi-VN').format(savings)}đ`"></p>
                </template>

                <template x-if="selected">
                    <p
                        class="mt-1 text-sm font-medium"
                        :class="selected.stock > 0 ? 'text-emerald-700' : 'text-red-600'"
                        x-text="selected.stock > 0 ? `Còn hàng (${selected.stock} sản phẩm)` : 'Hết hàng'"
                    ></p>
                </template>

                <!-- Ưu đãi kèm theo -->
                <div class="mt-5 rounded-xl border border-line bg-paper/70 divide-y divide-line overflow-hidden">
                    <div class="flex items-center gap-2.5 px-3.5 py-2.5">
                        <span class="shrink-0 w-6 h-6 rounded-lg bg-brand/10 text-brand flex items-center justify-center"><x-spec-icon name="warranty" class="h-4 w-4" /></span>
                        <span class="text-xs text-ink">Bảo hành 12 tháng, 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất</span>
                    </div>
                    @if (config('shop.installment'))
                    <a href="{{ route('pages.services') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 hover:bg-white transition">
                        <span class="shrink-0 w-6 h-6 rounded-lg bg-brand/10 text-brand flex items-center justify-center"><x-spec-icon name="percent" class="h-4 w-4" /></span>
                        <span class="text-xs text-ink">
                            Trả góp 0% — từ <span class="font-semibold" x-text="new Intl.NumberFormat('vi-VN').format(monthlyInstallment) + 'đ'"></span>/tháng (12 tháng)
                        </span>
                    </a>
                    @endif
                    <div class="flex items-center gap-2.5 px-3.5 py-2.5">
                        <span class="shrink-0 w-6 h-6 rounded-lg bg-brand/10 text-brand flex items-center justify-center"><x-spec-icon name="swap" class="h-4 w-4" /></span>
                        <span class="text-xs text-ink">Thu cũ lên đời, trừ thẳng vào hoá đơn</span>
                    </div>
                    <div class="flex items-center gap-2.5 px-3.5 py-2.5">
                        <span class="shrink-0 w-6 h-6 rounded-lg bg-brand/10 text-brand flex items-center justify-center"><x-spec-icon name="truck" class="h-4 w-4" /></span>
                        <span class="text-xs text-ink">Miễn phí giao hàng toàn quốc, nội thành 2-4 giờ</span>
                    </div>
                </div>

                <!-- Chọn dung lượng -->
                <div class="mt-6">
                    <p class="text-sm font-semibold text-ink mb-2">Dung lượng</p>
                    <div x-glide class="relative grid grid-cols-3 gap-2">
                        <template x-for="storage in storagesForColor" :key="storage">
                            <button
                                type="button"
                                @click="selectStorage(storage)"
                                :aria-pressed="(selected?.storage === storage).toString()"
                                :class="selected?.storage === storage ? 'border-brand ring-1 ring-brand bg-brand/5' : 'border-line hover:border-brand'"
                                class="flex flex-col items-center justify-center gap-0.5 rounded-xl border-[1.5px] px-2 py-2.5 text-center transition"
                            >
                                <span class="text-sm font-semibold text-ink" x-text="storage"></span>
                                <span class="text-[11px] text-ink" x-text="new Intl.NumberFormat('vi-VN').format(priceForStorage(storage)) + 'đ'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Chọn màu -->
                <div class="mt-4">
                    <p class="text-sm font-semibold text-ink mb-2">
                        Màu sắc: <span class="font-normal text-ink-soft" x-text="selected?.color"></span>
                    </p>
                    <div x-glide class="relative flex flex-wrap gap-2">
                        <template x-for="color in colors" :key="color">
                            <button
                                type="button"
                                data-testid="variant-color-button"
                                @click="selectColor(color)"
                                :aria-pressed="(selected?.color === color).toString()"
                                :class="selected?.color === color ? 'border-brand text-brand bg-brand/5' : 'border-line text-ink hover:border-brand hover:text-brand'"
                                class="flex items-center gap-2 pl-2 pr-3.5 py-1.5 text-sm rounded-full border-[1.5px] font-medium transition"
                            >
                                <span class="w-4 h-4 rounded-full border border-black/10 shrink-0" :style="`background-color: ${colorDot(color)}`"></span>
                                <span x-text="color"></span>
                            </button>
                        </template>
                    </div>
                </div>

                @if ($errors->hasAny(['variant_id', 'quantity']))
                    <p role="alert" class="mt-4 text-sm font-medium text-red-600">{{ $errors->first('variant_id') ?: $errors->first('quantity') }}</p>
                @endif

                <!-- Mua hàng (desktop) -->
                <form method="POST" action="{{ route('cart.store') }}" class="hidden sm:flex mt-6 items-center gap-3">
                    @csrf
                    <input type="hidden" name="variant_id" :value="selectedId">

                    <div class="flex items-center border-[1.5px] border-line rounded-xl overflow-hidden shrink-0">
                        <button
                            type="button"
                            @click="quantity = Math.max(1, quantity - 1)"
                            aria-label="Giảm số lượng"
                            class="w-9 h-11 flex items-center justify-center text-ink-soft hover:bg-paper active:scale-95 transition"
                        >−</button>
                        <input
                            type="number"
                            inputmode="numeric"
                            name="quantity"
                            aria-label="Số lượng"
                            x-model.number="quantity"
                            @change="quantity = Math.min(Math.max(1, quantity || 1), maxQuantity)"
                            min="1"
                            :max="maxQuantity"
                            class="w-12 h-11 border-0 border-x-[1.5px] border-line text-center text-sm focus:border-brand focus:ring-0"
                        >
                        <button
                            type="button"
                            @click="quantity = Math.min(maxQuantity, quantity + 1)"
                            aria-label="Tăng số lượng"
                            class="w-9 h-11 flex items-center justify-center text-ink-soft hover:bg-paper active:scale-95 transition"
                        >+</button>
                    </div>

                    <button
                        type="submit"
                        data-testid="add-to-cart-button"
                        :disabled="!selected || selected.stock <= 0"
                        class="flex-1 px-8 py-3 rounded-2xl text-white font-semibold disabled:bg-gray-300 disabled:cursor-not-allowed bg-brand hover:bg-brand-dark shadow-sm transition"
                    >
                        Thêm vào giỏ hàng
                    </button>
                </form>

                <a href="tel:{{ preg_replace('/[^0-9+]/', '', config('shop.phone')) }}" class="hidden sm:flex mt-3 items-center justify-center gap-2 w-full px-8 py-2.5 rounded-2xl border-[1.5px] border-line text-ink font-semibold hover:border-brand hover:text-brand transition text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
                    </svg>
                    Gọi đặt mua: {{ config('shop.phone') }}
                </a>

                <div class="mt-3 flex items-center gap-2">
                    @auth
                        <form method="POST" action="{{ $isWishlisted ? route('wishlist.destroy', $product) : route('wishlist.store', $product) }}" class="flex-1">
                            @csrf
                            @if ($isWishlisted) @method('DELETE') @endif
                            <button type="submit" class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-2xl border-[1.5px] {{ $isWishlisted ? 'border-brand text-brand bg-brand/5' : 'border-line text-ink hover:border-brand hover:text-brand' }} font-semibold text-sm transition">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="{{ $isWishlisted ? 'currentColor' : 'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.4-7-9.2A4 4 0 0112 8a4 4 0 017 2.8C19 15.6 12 20 12 20z" />
                                </svg>
                                {{ $isWishlisted ? 'Đã yêu thích' : 'Yêu thích' }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login', ['redirect' => '/'.request()->path()]) }}" class="flex-1 flex items-center justify-center gap-2 px-4 py-2.5 rounded-2xl border-[1.5px] border-line text-ink hover:border-brand hover:text-brand font-semibold text-sm transition">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.4-7-9.2A4 4 0 0112 8a4 4 0 017 2.8C19 15.6 12 20 12 20z" />
                            </svg>
                            Yêu thích
                        </a>
                    @endauth

                    <button
                        type="button"
                        x-data
                        @click="$store.compare.toggle({
                            slug: {{ Illuminate\Support\Js::from($product->slug) }},
                            name: {{ Illuminate\Support\Js::from($product->name) }},
                            thumbnail: {{ Illuminate\Support\Js::from($product->picture()) }},
                        })"
                        :aria-pressed="$store.compare.has({{ Illuminate\Support\Js::from($product->slug) }}).toString()"
                        :class="$store.compare.has({{ Illuminate\Support\Js::from($product->slug) }}) ? 'border-brand text-brand bg-brand/5' : 'border-line text-ink hover:border-brand hover:text-brand'"
                        class="flex-1 flex items-center justify-center gap-2 px-4 py-2.5 rounded-2xl border-[1.5px] font-semibold text-sm transition"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 3v18m6-18v18M3 8h4m10 0h4M3 16h4m10 0h4" />
                        </svg>
                        <span x-text="$store.compare.has({{ Illuminate\Support\Js::from($product->slug) }}) ? 'Đã thêm so sánh' : 'So sánh'"></span>
                    </button>
                </div>

                @error('quantity')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Điều hướng nhanh giữa các khối nội dung --}}
        <div class="mt-12 sticky top-0 z-30 -mx-4 sm:-mx-6 lg:-mx-8 px-4 sm:px-6 lg:px-8 bg-paper/93 backdrop-blur border-y border-line">
            <nav class="flex gap-1 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" aria-label="Nội dung sản phẩm">
                @php
                    $sectionLinks = array_filter([
                        ['id' => 'mo-ta', 'label' => 'Tổng quan', 'show' => $product->description_blocks !== []],
                        ['id' => 'thong-so', 'label' => 'Thông số kỹ thuật', 'show' => $specGroups !== []],
                        ['id' => 'danh-gia', 'label' => 'Đánh giá', 'count' => $product->reviews_count, 'show' => true],
                        ['id' => 'so-sanh', 'label' => 'So sánh', 'show' => $comparisonProduct && $comparisonSpecLabels->isNotEmpty()],
                    ], fn ($link) => $link['show']);
                @endphp

                @foreach ($sectionLinks as $link)
                    <a
                        href="#{{ $link['id'] }}"
                        class="whitespace-nowrap px-4 py-3.5 text-sm font-semibold text-ink-soft hover:text-brand border-b-[2.5px] border-transparent hover:border-brand/40 transition"
                    >
                        {{ $link['label'] }}@if (! empty($link['count']))
                            <span class="font-medium text-ink-soft/80">({{ $link['count'] }})</span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </div>

        {{-- Thông số nổi bật --}}
        @if (! empty($product->spec_highlights))
            <div class="mt-8">
                <h2 class="font-bold text-lg text-ink mb-4">Thông số nổi bật</h2>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    @php
                        $highlightIcons = [
                            'Màn hình' => 'display', 'Chip' => 'chip', 'RAM' => 'ram',
                            'Bộ nhớ' => 'storage', 'Camera sau' => 'camera', 'Pin' => 'battery',
                        ];
                    @endphp

                    @foreach ($product->spec_highlights as $label => $value)
                        <div class="bg-white border border-line rounded-2xl p-3.5 flex flex-col gap-2 min-w-0">
                            <x-spec-icon :name="$highlightIcons[$label] ?? 'dots'" class="h-5 w-5 text-brand shrink-0" />
                            <p class="text-[10.5px] font-bold uppercase tracking-wider text-ink-soft">{{ $label }}</p>
                            <p class="text-sm font-bold text-ink leading-tight break-words">{{ $value }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Mô tả sản phẩm --}}
        @if ($product->description_blocks !== [])
            <div id="mo-ta" class="mt-10 scroll-mt-16">
                <h2 class="font-bold text-lg text-ink mb-4">Mô tả sản phẩm</h2>

                <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_260px] gap-8 items-start">
                    <div x-data="{ expanded: false, long: true }" x-init="$nextTick(() => long = $refs.text.scrollHeight > $refs.text.clientHeight + 1)">
                        <div
                            x-ref="text"
                            class="relative overflow-hidden transition-[max-height] duration-300"
                            :class="expanded ? 'max-h-none' : 'max-h-[365px]'"
                        >
                            @foreach ($product->description_blocks as $block)
                                @if ($block['type'] === 'lead')
                                    <p class="text-[16.5px] leading-[1.72] text-ink font-medium max-w-[66ch]">{{ $block['text'] }}</p>
                                @elseif ($block['type'] === 'chapter')
                                    <h3 class="mt-6 pl-3.5 border-l-[3px] border-brand font-bold text-base text-brand leading-snug max-w-[66ch]">{{ $block['text'] }}</h3>
                                @elseif ($block['type'] === 'heading')
                                    <h4 class="mt-5 font-bold text-[14.5px] text-ink max-w-[66ch]">{{ $block['text'] }}</h4>
                                @else
                                    <p class="mt-2 text-[14.5px] leading-[1.78] text-ink-soft max-w-[66ch]">{{ $block['text'] }}</p>
                                @endif
                            @endforeach

                            <div
                                x-show="long && ! expanded"
                                x-cloak
                                class="absolute inset-x-0 bottom-0 h-24 bg-gradient-to-b from-transparent to-paper pointer-events-none"
                            ></div>
                        </div>

                        <button
                            type="button"
                            x-show="long"
                            @click="expanded = ! expanded"
                            class="mt-3.5 inline-flex items-center gap-2 px-5 py-2 rounded-full bg-white border-[1.5px] border-line hover:border-brand text-sm font-semibold text-brand transition"
                        >
                            <span x-text="expanded ? 'Thu gọn mô tả' : 'Xem thêm mô tả'">Xem thêm mô tả</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 transition-transform duration-200" :class="expanded && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6" />
                            </svg>
                        </button>
                    </div>

                    {{-- Tóm tắt các chỉ số chốt đơn, giữ trong tầm mắt khi đọc mô tả dài --}}
                    @if (! empty($product->spec_highlights))
                        <aside class="lg:sticky lg:top-16 bg-white border border-line rounded-2xl overflow-hidden">
                            <p class="px-4 py-2.5 bg-paper border-b border-line text-[11px] font-bold uppercase tracking-wider text-ink-soft">Tóm tắt máy</p>
                            <dl class="py-1">
                                @foreach ($product->spec_highlights as $label => $value)
                                    <div class="flex gap-3 px-4 py-1.5 text-[12.5px] items-baseline">
                                        <dt class="w-[72px] shrink-0 text-ink-soft">{{ $label }}</dt>
                                        <dd class="font-semibold text-ink min-w-0 break-words">{{ $value }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            @if ($specGroups !== [])
                                <a href="#thong-so" class="block px-4 py-2.5 border-t border-line text-center text-[12.5px] font-bold text-brand hover:bg-paper transition">
                                    Xem thông số đầy đủ &rarr;
                                </a>
                            @endif
                        </aside>
                    @endif
                </div>
            </div>
        @endif

        {{-- Thông số kỹ thuật, gom theo nhóm --}}
        @if ($specGroups !== [])
            <div id="thong-so" class="mt-12 max-w-4xl scroll-mt-16">
                <h2 class="font-bold text-lg text-ink mb-4">Thông số kỹ thuật</h2>

                <div class="border border-line rounded-2xl overflow-hidden bg-white shadow-sm divide-y divide-line">
                    @foreach ($specGroups as $group)
                        <div>
                            <div class="flex items-center gap-2.5 px-4 py-2.5 bg-paper border-b border-line">
                                <x-spec-icon :name="$group['icon']" class="h-4 w-4 text-brand shrink-0" />
                                <h3 class="text-xs font-bold uppercase tracking-wider text-brand">{{ $group['label'] }}</h3>
                                <span class="ml-auto text-[11px] text-ink-soft tabular-nums">{{ count($group['specs']) }}</span>
                            </div>
                            <dl class="divide-y divide-line">
                                @foreach ($group['specs'] as $label => $value)
                                    <div class="flex flex-col sm:flex-row gap-1 sm:gap-4 px-4 py-2.5">
                                        <dt class="w-full sm:w-44 shrink-0 text-sm text-ink-soft font-medium">{{ $label }}</dt>
                                        <dd class="text-sm text-ink leading-relaxed min-w-0">{{ $value }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Đánh giá -->
        <div id="danh-gia" class="mt-12 max-w-3xl scroll-mt-16">
            <h2 class="font-bold text-lg text-ink mb-3">Đánh giá từ khách hàng</h2>

            <div class="rounded-2xl border border-line bg-white shadow-sm p-6">
                @if ($product->reviews_count)
                    <div class="flex items-center gap-6">
                        <div class="text-center shrink-0">
                            <p class="text-4xl font-extrabold text-brand leading-none">{{ $product->average_rating }}</p>
                            <p class="mt-1.5 text-xs text-ink-soft">{{ $product->reviews_count }} đánh giá</p>
                        </div>
                        <div class="flex-1 space-y-1.5">
                            @for ($star = 5; $star >= 1; $star--)
                                @php $count = $ratingCounts[$star] ?? 0; @endphp
                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-ink-soft w-10 shrink-0">{{ $star }} sao</span>
                                    <span class="flex-1 h-1.5 rounded-full bg-line overflow-hidden">
                                        <span class="block h-full bg-amber-400" style="width: {{ $product->reviews_count ? round($count / $product->reviews_count * 100) : 0 }}%"></span>
                                    </span>
                                    <span class="text-xs text-ink-soft w-5 text-right shrink-0">{{ $count }}</span>
                                </div>
                            @endfor
                        </div>
                    </div>
                @else
                    <p class="text-sm text-ink-soft">Chưa có đánh giá nào cho sản phẩm này.</p>
                @endif

                <!-- Form đánh giá -->
                <div class="mt-6 pt-6 border-t border-line">
                    @if ($canReview)
                        @if ($errors->hasAny(['rating', 'content']))
                            <p role="alert" class="mb-2 text-sm font-medium text-red-600">{{ $errors->first('rating') ?: $errors->first('content') }}</p>
                        @endif
                        <form method="POST" action="{{ route('reviews.store', $product) }}" x-data="{ rating: 5 }">
                            @csrf
                            <p class="text-sm font-semibold text-ink mb-2">Đánh giá của bạn</p>
                            <div class="flex items-center gap-1 mb-3">
                                <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                                    <button type="button" @click="rating = star" :aria-label="star + ' sao'" :aria-pressed="(star === rating).toString()" class="p-0.5 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" :class="star <= rating ? 'text-amber-400' : 'text-line'" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M12 3.5l2.6 5.3 5.9.85-4.25 4.15 1 5.85L12 16.9l-5.25 2.75 1-5.85L3.5 9.65l5.9-.85z" />
                                        </svg>
                                    </button>
                                </template>
                            </div>
                            <input type="hidden" name="rating" :value="rating">
                            <textarea name="content" rows="3" maxlength="1000" placeholder="Chia sẻ trải nghiệm của bạn về sản phẩm (không bắt buộc)..." class="w-full rounded-xl border-line text-sm focus:border-brand focus:ring-brand">{{ old('content') }}</textarea>
                            @error('content')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                            <button type="submit" class="mt-3 px-5 py-2 rounded-xl bg-brand hover:bg-brand-dark text-white text-sm font-semibold shadow-sm transition">Gửi đánh giá</button>
                        </form>
                    @elseif ($hasReviewed)
                        <p class="text-sm text-ink-soft">Bạn đã đánh giá sản phẩm này. Cảm ơn bạn!</p>
                    @elseif (auth()->check())
                        <p class="text-sm text-ink-soft">Bạn cần mua và nhận hàng sản phẩm này trước khi có thể đánh giá.</p>
                    @else
                        <p class="text-sm text-ink-soft">
                            <a href="{{ route('login', ['redirect' => '/'.request()->path()]) }}" class="font-semibold text-brand hover:text-brand-dark transition">Đăng nhập</a>
                            để đánh giá sản phẩm này.
                        </p>
                    @endif
                </div>

                <!-- Danh sách đánh giá -->
                @if ($product->reviews->isNotEmpty())
                    <div class="mt-6 pt-6 border-t border-line divide-y divide-line">
                        @foreach ($product->reviews as $review)
                            <div class="py-4 first:pt-0 last:pb-0">
                                <div class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-full bg-brand/10 text-brand flex items-center justify-center text-sm font-bold shrink-0">
                                        {{ Illuminate\Support\Str::of($review->user->name)->substr(0, 1)->upper() }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-ink truncate">{{ $review->user->name }}</p>
                                        <div class="flex items-center gap-1 mt-0.5">
                                            @for ($i = 1; $i <= 5; $i++)
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 {{ $i <= $review->rating ? 'text-amber-400' : 'text-line' }}" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M12 3.5l2.6 5.3 5.9.85-4.25 4.15 1 5.85L12 16.9l-5.25 2.75 1-5.85L3.5 9.65l5.9-.85z" />
                                                </svg>
                                            @endfor
                                            <span class="text-xs text-ink-soft ml-1">{{ $review->created_at->format('d/m/Y') }}</span>
                                        </div>
                                    </div>
                                </div>
                                @if ($review->content)
                                    <p class="mt-2.5 text-sm text-ink-soft leading-relaxed">{{ $review->content }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- So sánh nhanh -->
        @if ($comparisonProduct && $comparisonSpecLabels->isNotEmpty())
            <div id="so-sanh" class="mt-12 max-w-3xl scroll-mt-16">
                <h2 class="font-bold text-lg text-ink mb-3">So sánh nhanh trong tầm giá</h2>
                <div tabindex="0" role="region" aria-label="Thông số kỹ thuật" class="rounded-2xl border border-line overflow-hidden bg-white shadow-sm overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-paper/60">
                                <th class="text-left font-medium text-ink-soft px-4 py-3 w-1/3">Tiêu chí</th>
                                <th class="text-left font-bold text-brand px-4 py-3 bg-brand/5">{{ $product->name }}</th>
                                <th class="text-left font-bold text-ink px-4 py-3">{{ $comparisonProduct->name }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr>
                                <td class="px-4 py-3 font-medium text-ink-soft">Giá từ</td>
                                <td class="px-4 py-3 font-bold text-brand bg-brand/5">{{ number_format($product->offer_price, 0, ',', '.') }}đ</td>
                                <td class="px-4 py-3 text-ink">{{ number_format($comparisonProduct->offer_price, 0, ',', '.') }}đ</td>
                            </tr>
                            @foreach ($comparisonSpecLabels as $label)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-ink-soft">{{ $label }}</td>
                                    <td class="px-4 py-3 text-ink bg-brand/5">{{ $product->specifications[$label] }}</td>
                                    <td class="px-4 py-3 text-ink">{{ $comparisonProduct->specifications[$label] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Cùng dòng sản phẩm -->
        @if ($relatedProducts->isNotEmpty())
            <div class="mt-12">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="font-bold text-lg text-ink min-w-0">Cùng dòng {{ $product->series->name }}</h2>
                    <a href="{{ route('products.index', ['series' => $product->series->slug]) }}" class="shrink-0 inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:text-brand-dark transition">Xem tất cả &rarr;</a>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    @foreach ($relatedProducts as $related)
                        <x-product-card :product="$related" />
                    @endforeach
                </div>
            </div>
        @endif

        <x-recently-viewed :product="$product" />

        <!-- Sticky add-to-cart bar (mobile) -->
        <div class="sm:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-line px-3 py-2.5 [padding-bottom:calc(env(safe-area-inset-bottom)+0.625rem)] flex items-center gap-2">
            <a href="{{ route('cart.index') }}" aria-label="Xem giỏ hàng" class="shrink-0 p-2 rounded-xl border border-line text-ink-soft">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 1.907-4.925 2.29-7.68l.062-.469a1.125 1.125 0 00-1.115-1.276H6.106M7.5 14.25L5.106 5.272M7.5 14.25L6.6 20.4A.75.75 0 007.35 21h9.3m-7.5-1.5h7.5m-7.5 0a.75.75 0 100 1.5.75.75 0 000-1.5zm7.5 0a.75.75 0 100 1.5.75.75 0 000-1.5z" />
                </svg>
            </a>

            <div class="flex-1 min-w-0">
                <p class="text-[11px] text-ink-soft leading-none">Giá</p>
                <p class="mt-1 text-brand font-extrabold text-base leading-none whitespace-nowrap" x-roll="new Intl.NumberFormat('vi-VN').format(currentPrice) + 'đ'"></p>
            </div>

            <form method="POST" action="{{ route('cart.store') }}" class="shrink-0">
                @csrf
                <input type="hidden" name="variant_id" :value="selectedId">
                <input type="hidden" name="quantity" value="1">
                <button
                    type="submit"
                    data-testid="add-to-cart-button-mobile"
                    :disabled="!selected || selected.stock <= 0"
                    class="px-5 py-3 rounded-2xl text-white text-sm font-semibold disabled:bg-gray-300 disabled:cursor-not-allowed bg-brand hover:bg-brand-dark shadow-sm transition whitespace-nowrap"
                >
                    Thêm vào giỏ
                </button>
            </form>
        </div>
    </div>
</x-shop-layout>
