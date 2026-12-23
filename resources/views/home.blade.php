<x-shop-layout
    :title="config('app.name').' - iPhone cũ xách tay, giá công khai'"
    :description="'Mua iPhone cũ xách tay tại '.config('app.name').': giá niêm yết công khai, bảo hành 12 tháng, 1 đổi 1 khi máy lỗi, thu cũ đổi mới và miễn phí giao hàng toàn quốc.'"
>
    <x-slot:head>
        {{--
            The shop itself, described once for search engines and AI
            assistants: who we are, where we are, how to reach us. Values
            come from config/shop.php so this block and the contact page
            can never drift apart. Plain json_encode() rather than
            Js::from() — see products/show.blade.php for why.
        --}}
        <script type="application/ld+json">{!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'Store',
            'name' => config('app.name'),
            'legalName' => config('shop.legal_name'),
            'url' => route('home'),
            'logo' => url('/images/logo-icon.svg'),
            'image' => url('/images/logo-icon.svg'),
            'description' => 'Cửa hàng chuyên iPhone cũ xách tay: giá niêm yết công khai, bảo hành 12 tháng, 1 đổi 1 khi máy lỗi, thu cũ đổi mới, miễn phí giao hàng toàn quốc.',
            'telephone' => config('shop.phone'),
            'email' => config('shop.email'),
            'priceRange' => config('shop.price_range'),
            'openingHours' => config('shop.opening_hours_schema'),
            'currenciesAccepted' => 'VND',
            'paymentAccepted' => 'Tiền mặt khi nhận hàng'.(app(\App\Services\VnpayService::class)->isEnabled() ? ', VNPay' : '').(config('shop.installment') ? ', trả góp' : ''),
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => config('shop.address.street'),
                'addressLocality' => config('shop.address.district'),
                'addressRegion' => config('shop.address.city'),
                'addressCountry' => config('shop.address.country'),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>

        {{-- Lets Google offer a search box straight into /tim-kiem from the result page. --}}
        <script type="application/ld+json">{!! json_encode([
            '@@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('app.name'),
            'url' => route('home'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => route('search').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>
    <!-- Banner -->
    <section class="bg-paper border-b border-line">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-20 grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
            <div>
                <p class="text-xs font-bold tracking-[2px] uppercase text-brand">1 đổi 1 trong 12 tháng</p>
                <h1 class="mt-3 font-extrabold text-[clamp(32px,4.5vw,48px)] leading-tight text-ink">iPhone cũ xách tay, giá tốt mỗi ngày</h1>
                <p class="mt-4 text-ink-soft text-base sm:text-lg">Máy được kiểm tra kỹ trước khi bán, bảo hành 12 tháng, miễn phí giao hàng toàn quốc.</p>
                <a href="{{ route('products.index') }}" class="inline-block mt-6 bg-brand hover:bg-brand-dark text-white rounded-2xl px-8 py-4 font-semibold shadow-sm transition">
                    Xem tất cả sản phẩm
                </a>
            </div>
            @if ($heroProducts->isNotEmpty())
                <x-hero-product-slider :products="$heroProducts" />
            @else
                <div class="aspect-square bg-white border border-line rounded-2xl shadow-sm flex items-center justify-center p-8">
                    <div class="w-full h-full rounded-xl bg-slate-50 border border-dashed border-line flex flex-col items-center justify-center text-center p-6">
                        <svg class="w-16 h-16 text-brand/40 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />
                        </svg>
                        <span class="text-xs font-semibold text-ink-soft uppercase tracking-wider">Sản phẩm nổi bật</span>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <!-- Value propositions -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white border border-line border-l-[3px] border-l-emerald-600 rounded-2xl shadow-sm p-6">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.5l2 2 4-5" />
                            <circle cx="12" cy="12" r="9" />
                        </svg>
                    </div>
                    <h2 class="font-bold text-base text-ink">Máy đã kiểm tra kỹ</h2>
                </div>
                <p class="text-sm text-ink-soft">iPhone cũ xách tay, được kiểm tra ngoại hình, linh kiện và pin trước khi đến tay bạn.</p>
            </div>
            <div class="bg-white border border-line border-l-[3px] border-l-amber-600 rounded-2xl shadow-sm p-6">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v5.2c0 4.4-3 8.3-7 9.3-4-1-7-4.9-7-9.3V6z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 12l1.8 1.8L14.8 10" />
                        </svg>
                    </div>
                    <h2 class="font-bold text-base text-ink">Bảo hành 12 tháng</h2>
                </div>
                <p class="text-sm text-ink-soft">1 đổi 1 trong suốt 12 tháng nếu máy lỗi phần cứng do nhà sản xuất.</p>
            </div>
            <div class="bg-white border border-line border-l-[3px] border-l-brand rounded-2xl shadow-sm p-6">
                <div class="flex items-center gap-3 mb-2">
                    <div class="w-10 h-10 rounded-xl bg-brand/10 text-brand flex items-center justify-center shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 3L4 14h6l-1 7 9-11h-6z" />
                        </svg>
                    </div>
                    <h2 class="font-bold text-base text-ink">Miễn phí giao hàng</h2>
                </div>
                <p class="text-sm text-ink-soft">Miễn phí vận chuyển toàn quốc, đóng gói an toàn và cho phép đồng kiểm với đơn COD.</p>
            </div>
        </div>
    </section>

    <!-- Dòng sản phẩm -->
    @php
        $initialSeriesCount = 6;
    @endphp
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6" x-data="{ expanded: false }">
        <h2 class="text-xs font-bold tracking-wide uppercase text-ink-soft mb-4">Dòng sản phẩm</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            @foreach ($series as $index => $item)
                <a
                    href="{{ route('products.index', ['series' => $item->slug]) }}"
                    @if ($index >= $initialSeriesCount)
                        x-show="expanded" x-cloak
                    @endif
                    class="block px-4 py-3 rounded-2xl border border-line bg-white shadow-sm hover:border-brand transition"
                >
                    <p class="text-sm font-semibold text-ink">{{ $item->name }}</p>
                    <p class="mt-1 text-xs text-ink-soft line-clamp-2">{{ $item->description }}</p>
                </a>
            @endforeach
        </div>

        @if ($series->count() > $initialSeriesCount)
            <div class="mt-4 text-center">
                <button type="button" @click="expanded = !expanded" class="min-h-[44px] px-4 text-sm font-semibold text-brand hover:text-brand-dark transition">
                    <span x-show="!expanded">Xem thêm dòng sản phẩm</span>
                    <span x-show="expanded" x-cloak>Thu gọn</span>
                </button>
            </div>
        @endif
    </section>

    <!-- Danh mục -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <h2 class="text-xs font-bold tracking-wide uppercase text-ink-soft mb-4">Danh mục</h2>
        <div class="flex flex-wrap gap-3">
            @foreach ($categories as $category)
                <a href="{{ route('products.index', ['category' => $category->slug]) }}" class="px-4 py-2 rounded-2xl border border-line bg-white text-sm font-medium text-ink shadow-sm hover:border-brand hover:text-brand transition">
                    {{ $category->name }}
                </a>
            @endforeach
        </div>
    </section>

    <!-- Sản phẩm nổi bật -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 pb-16">
        <div class="flex items-center justify-between mb-6">
            <h2 class="font-bold text-2xl text-ink">Sản phẩm mới nhất</h2>
            <a href="{{ route('products.index') }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:text-brand-dark transition">Xem tất cả &rarr;</a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-6">
            @foreach ($featuredProducts as $product)
                <x-product-card :product="$product" />
            @endforeach
        </div>
    </section>

    <!-- Tin tức mới nhất -->
    @if ($latestPosts->isNotEmpty())
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
            <div class="flex items-center justify-between mb-6">
                <h2 class="font-bold text-2xl text-ink">Tin tức &amp; tư vấn</h2>
                <a href="{{ route('posts.index') }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:text-brand-dark transition">Xem tất cả &rarr;</a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                @foreach ($latestPosts as $post)
                    <x-post-card :post="$post" />
                @endforeach
            </div>
        </section>
    @endif
</x-shop-layout>
