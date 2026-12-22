<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? 'Admin - phuonghihi' }}</title>

        @include('layouts.icons')

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-gray-100 text-gray-900">
        <a href="#admin-main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-gray-900 focus:shadow-lg focus:ring-2 focus:ring-[#FF6B4A] focus:outline-none">
            Bỏ qua tới nội dung chính
        </a>
        <div class="min-h-screen md:flex">
            <aside class="md:w-56 bg-gray-900 text-gray-300 md:flex-shrink-0">
                <div class="px-4 py-4 border-b border-gray-800 flex items-center gap-2.5">
                    <img src="{{ asset('images/logo-icon.svg') }}" alt="" class="h-8 w-8 rounded-[9px]">
                    <span class="font-bold text-lg leading-tight">
                        <span class="text-white">phuong</span><span class="text-[#FF6B4A]">hihi</span><br>
                        <span class="text-[11px] font-medium tracking-wide uppercase text-gray-400">Admin</span>
                    </span>
                </div>
                <nav aria-label="Quản trị" class="flex overflow-x-auto md:block md:mt-4 md:space-y-1">
                    @php
                        $links = [
                            ['route' => 'admin.dashboard', 'label' => 'Dashboard'],
                            ['route' => 'admin.products.index', 'label' => 'Sản phẩm'],
                            ['route' => 'admin.categories.index', 'label' => 'Danh mục'],
                            ['route' => 'admin.brands.index', 'label' => 'Thương hiệu'],
                            ['route' => 'admin.product-series.index', 'label' => 'Dòng sản phẩm'],
                            ['route' => 'admin.coupons.index', 'label' => 'Mã giảm giá'],
                            ['route' => 'admin.announcements.index', 'label' => 'Thông báo'],
                            ['route' => 'admin.posts.index', 'label' => 'Tin tức'],
                            ['route' => 'admin.orders.index', 'label' => 'Đơn hàng'],
                            ['route' => 'admin.customers.index', 'label' => 'Khách hàng'],
                            ['route' => 'admin.reviews.index', 'label' => 'Đánh giá'],
                        ];
                    @endphp
                    @foreach ($links as $link)
                        @php($isActive = request()->routeIs($link['route'].'*') || request()->routeIs(str_replace('.index', '.*', $link['route'])))
                        <a href="{{ route($link['route']) }}" @if ($isActive) aria-current="page" @endif class="block shrink-0 whitespace-nowrap px-4 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#FF6B4A] {{ $isActive ? 'bg-gray-800 text-white' : 'hover:bg-gray-800 hover:text-white' }}">
                            {{ $link['label'] }}
                        </a>
                    @endforeach
                    <a href="{{ route('home') }}" class="md:hidden block shrink-0 whitespace-nowrap px-4 py-2 text-sm text-gray-400 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#FF6B4A]">&larr; Về cửa hàng</a>
                </nav>
                <div class="hidden md:block mt-8 px-4">
                    <a href="{{ route('home') }}" class="text-xs text-gray-400 hover:text-white rounded-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FF6B4A]">&larr; Về cửa hàng</a>
                </div>
            </aside>

            <div class="flex-1 flex flex-col min-w-0">
                <header class="bg-white border-b border-gray-200 px-4 sm:px-6 py-3 flex items-center justify-between">
                    <p class="text-lg font-semibold text-gray-900 min-w-0 truncate">{{ $header ?? 'Quản trị' }}</p>
                    <div class="text-sm text-gray-500 max-w-[12rem] truncate" title="{{ Auth::user()->name }}">{{ Auth::user()->name }}</div>
                </header>

                <main id="admin-main" tabindex="-1" class="flex-1 p-4 sm:p-6 focus:outline-none">
                    @if (session('status'))
                        <div role="status" class="mb-4 bg-green-50 text-green-800 border border-green-200 rounded-md px-4 py-3 text-sm">
                            {{ session('status') }}
                        </div>
                    @endif

                    @if (session('error'))
                        <div role="alert" class="mb-4 bg-red-50 text-red-800 border border-red-200 rounded-md px-4 py-3 text-sm">
                            {{ session('error') }}
                        </div>
                    @endif

                    @if ($errors->any())
                        <div role="alert" class="mb-4 bg-red-50 text-red-800 border border-red-200 rounded-md px-4 py-3 text-sm">
                            <ul class="list-disc list-inside">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{ $slot }}
                </main>
            </div>
        </div>
        <script>
            // Prices are typed as bare digits: show them grouped under the box,
            // so a missing or extra zero is seen before saving.
            document.querySelectorAll('input[name="base_price"], input[name="compare_at_price"], input[name="price"]').forEach((input) => {
                const hint = document.createElement('p');
                hint.className = 'mt-1 text-xs text-gray-500';
                hint.setAttribute('aria-live', 'polite');
                const show = () => {
                    const value = Number(input.value);
                    hint.textContent = input.value && value > 0 ? '= ' + value.toLocaleString('vi-VN') + 'đ' : '';
                };
                input.addEventListener('input', show);
                show();
                input.after(hint);
            });

            // A post or product written for over two hours would hit an expired
            // session on save and lose the text. While someone keeps typing,
            // touch the session every 10 minutes; a tab left alone still times out.
            let typedAt = 0;
            document.addEventListener('input', () => { typedAt = Date.now(); });
            setInterval(() => {
                if (Date.now() - typedAt < 10 * 60 * 1000) {
                    fetch(@js(route('admin.keep-alive')), { credentials: 'same-origin' });
                }
            }, 10 * 60 * 1000);
        </script>
    </body>
</html>
