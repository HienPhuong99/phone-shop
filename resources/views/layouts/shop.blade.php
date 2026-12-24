<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name') }}</title>

        @if ($description)
            <meta name="description" content="{{ $description }}">
        @endif

        <link rel="canonical" href="{{ $canonicalUrl() }}">

        @if ($noindex)
            {{-- Search results and cart/checkout pages: no value in the index, but still worth crawling for the links they carry. --}}
            <meta name="robots" content="noindex, follow">
        @endif

        <meta property="og:type" content="{{ $ogType }}">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:locale" content="vi_VN">
        <meta property="og:title" content="{{ $title ?? config('app.name') }}">
        <meta property="og:url" content="{{ $canonicalUrl() }}">
        @if ($description)
            <meta property="og:description" content="{{ $description }}">
        @endif
        {{-- A page with no photo of its own still gets a picture when shared (Zalo, Facebook): they take no SVG. --}}
        @php($ogImage = $ogImage && ! str_ends_with(strtolower($ogImage), '.svg') ? $ogImage : asset('images/og-default.png'))
        <meta property="og:image" content="{{ $ogImage }}">

        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $title ?? config('app.name') }}">
        @if ($description)
            <meta name="twitter:description" content="{{ $description }}">
        @endif
        <meta name="twitter:image" content="{{ $ogImage }}">

        @include('layouts.icons')

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        {{-- Pairs the tapped phone's picture with the one on the next page. Inline: a module would run after the first frame. --}}
        <script>
            (() => {
                const own = () => document.querySelector('[data-picture]');
                const path = (url) => new URL(url).pathname.replace(/\/+$/, '');
                let tapped = null;
                document.addEventListener('click', (event) => (tapped = event.target.closest?.('a')), true);
                const pair = (url, transition) => {
                    const links = [tapped, ...document.querySelectorAll('main a[href]')].filter((a) => a && a.href && path(a.href) === path(url));
                    const image = links.map((a) => a.querySelector('img')).find((img) => img?.offsetWidth);
                    if (!image) return;
                    own()?.style.setProperty('view-transition-name', 'none');
                    image.style.viewTransitionName = 'picture';
                    transition.finished.finally(() => {
                        image.style.viewTransitionName = '';
                        own()?.style.removeProperty('view-transition-name');
                    });
                };
                addEventListener('pageswap', (event) => event.viewTransition && event.activation?.entry?.url && pair(event.activation.entry.url, event.viewTransition));
                addEventListener('pagereveal', (event) => event.viewTransition && !own() && window.navigation?.activation?.from?.url && pair(navigation.activation.from.url, event.viewTransition));
            })();
        </script>

        {{ $head ?? '' }}
    </head>
    <body class="font-sans antialiased bg-paper text-ink [padding-left:env(safe-area-inset-left)] [padding-right:env(safe-area-inset-right)]">
        @if ($announcement ?? null)
            <x-announcement-popup :announcement="$announcement" />
        @endif

        <div class="min-h-screen flex flex-col pb-16 sm:pb-0" x-data="{ accountSheetOpen: false }" @keydown.escape.window="accountSheetOpen = false">
            <header class="bg-brand [padding-top:env(safe-area-inset-top)]">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="flex flex-wrap items-center gap-x-4 sm:gap-x-6 gap-y-2 min-h-[76px] py-2">
                        <a href="{{ route('home') }}" aria-label="{{ config('app.name') }} — Trang chủ" class="shrink-0 font-extrabold text-xl tracking-tight flex items-center gap-2.5">
                            <img src="{{ asset('images/logo-icon.svg') }}" alt="" class="h-9 w-9 rounded-[11px] shadow-sm">
                            <span class="hidden sm:block truncate max-w-28 md:max-w-56 lg:max-w-md text-white">{{ config('app.name') }}</span>
                        </a>

                        <div class="flex-1 min-w-0 sm:max-w-xl lg:min-w-[12rem]">
                            <x-search-bar />
                        </div>

                        <nav class="hidden lg:flex lg:flex-wrap lg:gap-x-8 lg:gap-y-2 max-w-full shrink-0">
                            <a href="{{ route('home') }}" class="inline-flex items-center px-1 pt-1 text-sm font-semibold border-b-2 {{ request()->routeIs('home') ? 'text-white border-white' : 'text-white/70 hover:text-white border-transparent' }}">
                                Trang chủ
                            </a>
                            <a href="{{ route('products.index') }}" class="inline-flex items-center px-1 pt-1 text-sm font-semibold border-b-2 {{ request()->routeIs('products.*') ? 'text-white border-white' : 'text-white/70 hover:text-white border-transparent' }}">
                                Sản phẩm
                            </a>
                            <a href="{{ route('posts.index') }}" class="inline-flex items-center px-1 pt-1 text-sm font-semibold border-b-2 {{ request()->routeIs('posts.*') ? 'text-white border-white' : 'text-white/70 hover:text-white border-transparent' }}">
                                Tin tức
                            </a>
                        </nav>

                        <div class="flex items-center gap-4 shrink-0 ms-auto">
                            <a href="{{ route('cart.index') }}" data-cart-count="{{ $cartItemCount ?? 0 }}" class="hidden sm:block relative text-white/80 hover:text-white transition">
                                <span class="sr-only">Giỏ hàng{{ ($cartItemCount ?? 0) > 0 ? ' ('.$cartItemCount.' sản phẩm)' : '' }}</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 1.907-4.925 2.29-7.68l.062-.469a1.125 1.125 0 00-1.115-1.276H6.106M7.5 14.25L5.106 5.272M7.5 14.25L6.6 20.4A.75.75 0 007.35 21h9.3m-7.5-1.5h7.5m-7.5 0a.75.75 0 100 1.5.75.75 0 000-1.5zm7.5 0a.75.75 0 100 1.5.75.75 0 000-1.5z" />
                                </svg>
                                @if (($cartItemCount ?? 0) > 0)
                                    <span aria-hidden="true" class="absolute -top-2 -right-2 bg-white text-brand text-xs font-bold rounded-full h-4 w-4 flex items-center justify-center shadow-sm">{{ $cartItemCount }}</span>
                                @endif
                            </a>

                            @auth
                                <div
                                    class="hidden sm:block"
                                    @keydown.escape.stop="$el.querySelector('[x-data]')?.dispatchEvent(new CustomEvent('close', { bubbles: true })); $el.querySelector('button')?.focus()"
                                    @focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) $el.querySelector('[x-data]')?.dispatchEvent(new CustomEvent('close', { bubbles: true }))"
                                >
                                    <x-dropdown align="right" width="48">
                                        <x-slot name="trigger">
                                            <button type="button" class="inline-flex items-center px-3 py-2 text-sm leading-4 font-semibold rounded-xl text-white/90 hover:text-white bg-white/10 hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-brand transition ease-in-out duration-150">
                                                <span class="max-w-[10rem] truncate" title="{{ Auth::user()->name }}">{{ Auth::user()->name }}</span>
                                                <svg class="ms-1 fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                                </svg>
                                            </button>
                                        </x-slot>
                                        <x-slot name="content">
                                            <x-dropdown-link :href="route('dashboard')">Tài khoản của tôi</x-dropdown-link>
                                            <x-dropdown-link :href="route('orders.index')">Đơn hàng của tôi</x-dropdown-link>
                                            <x-dropdown-link :href="route('wishlist.index')">Yêu thích</x-dropdown-link>
                                            <x-dropdown-link :href="route('profile.edit')">Hồ sơ</x-dropdown-link>
                                            @if (Auth::user()->is_admin)
                                                <x-dropdown-link :href="route('admin.dashboard')">Quản trị</x-dropdown-link>
                                            @endif
                                            <form method="POST" action="{{ route('logout') }}">
                                                @csrf
                                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                                    Đăng xuất
                                                </x-dropdown-link>
                                            </form>
                                        </x-slot>
                                    </x-dropdown>
                                </div>
                            @else
                                <div class="hidden sm:flex sm:items-center sm:gap-4">
                                    <a href="{{ route('login') }}" class="text-sm font-medium text-white/80 hover:text-white transition">Đăng nhập</a>
                                    <a href="{{ route('register') }}" class="text-sm font-semibold text-brand bg-white hover:bg-white/90 px-4 py-2 rounded-xl shadow-sm transition">Đăng ký</a>
                                </div>
                            @endauth
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1">
            {{-- Breeze's status codes are shown by their own forms, not as text here. --}}
            @if (session('status') && ! in_array(session('status'), ['profile-updated', 'password-updated', 'verification-link-sent'], true))
                <div class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 mt-4">
                    <div role="status" class="drop-in bg-green-50 text-green-800 border border-green-200 rounded-xl px-4 py-3 text-sm">
                        {{ session('status') }}
                    </div>
                </div>
            @endif

            @if (session('error'))
                <div class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 mt-4">
                    <div role="alert" class="drop-in bg-red-50 text-red-800 border border-red-200 rounded-xl px-4 py-3 text-sm">
                        {{ session('error') }}
                    </div>
                </div>
            @endif

                {{ $slot }}
            </main>

            <footer class="bg-white border-t border-line mt-12 [padding-bottom:env(safe-area-inset-bottom)]">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
                    <div class="flex flex-wrap justify-center gap-x-8 gap-y-2 text-sm font-medium text-ink-soft">
                        <a href="{{ route('posts.index') }}" class="hover:text-brand transition">Tin tức</a>
                        <a href="{{ route('pages.services') }}" class="hover:text-brand transition">Dịch vụ</a>
                        <a href="{{ route('pages.policies') }}" class="hover:text-brand transition">Chính sách</a>
                        <a href="{{ route('orders.lookup') }}" class="hover:text-brand transition">Tra cứu đơn hàng</a>
                        <a href="{{ route('warranty.create') }}" class="hover:text-brand transition">Tra cứu bảo hành</a>
                        <a href="{{ route('pages.about') }}" class="hover:text-brand transition">Giới thiệu</a>
                        <a href="{{ route('pages.contact') }}" class="hover:text-brand transition">Liên hệ</a>
                    </div>
                    <div class="mt-6 text-sm text-ink-soft text-center">
                        &copy; {{ date('Y') }} {{ config('app.name') }}.
                    </div>
                </div>
            </footer>

            <!-- Bottom tab bar (mobile) -->
            @unless ($hideBottomNav)
            <nav class="tab-bar sm:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-line [padding-bottom:env(safe-area-inset-bottom)]">
                <div class="grid grid-cols-4">
                    <a href="{{ route('home') }}" class="flex flex-col items-center justify-center gap-0.5 min-h-[56px] py-2 {{ request()->routeIs('home') ? 'text-brand' : 'text-ink-soft' }}">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75" />
                        </svg>
                        <span class="text-[11px] font-medium">Trang chủ</span>
                    </a>
                    <a href="{{ route('products.index') }}" class="flex flex-col items-center justify-center gap-0.5 min-h-[56px] py-2 {{ request()->routeIs('products.*') ? 'text-brand' : 'text-ink-soft' }}">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                        </svg>
                        <span class="text-[11px] font-medium">Sản phẩm</span>
                    </a>
                    <a href="{{ route('cart.index') }}" data-cart-count="{{ $cartItemCount ?? 0 }}" class="relative flex flex-col items-center justify-center gap-0.5 min-h-[56px] py-2 {{ request()->routeIs('cart.*') ? 'text-brand' : 'text-ink-soft' }}">
                        <span class="relative">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 1.907-4.925 2.29-7.68l.062-.469a1.125 1.125 0 00-1.115-1.276H6.106M7.5 14.25L5.106 5.272M7.5 14.25L6.6 20.4A.75.75 0 007.35 21h9.3m-7.5-1.5h7.5m-7.5 0a.75.75 0 100 1.5.75.75 0 000-1.5zm7.5 0a.75.75 0 100 1.5.75.75 0 000-1.5z" />
                            </svg>
                            @if (($cartItemCount ?? 0) > 0)
                                <span aria-hidden="true" class="absolute -top-1.5 -right-1.5 bg-brand text-white text-[10px] font-bold rounded-full h-4 w-4 flex items-center justify-center">{{ $cartItemCount }}</span>
                            @endif
                        </span>
                        <span class="text-[11px] font-medium">Giỏ hàng<span class="sr-only">{{ ($cartItemCount ?? 0) > 0 ? ' ('.$cartItemCount.' sản phẩm)' : '' }}</span></span>
                    </a>
                    <button type="button" @click="accountSheetOpen = !accountSheetOpen" :aria-expanded="accountSheetOpen.toString()" aria-controls="account-sheet" :class="accountSheetOpen ? 'text-brand' : 'text-ink-soft'" class="flex flex-col items-center justify-center gap-0.5 min-h-[56px] py-2">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                        </svg>
                        <span class="text-[11px] font-medium">Tài khoản</span>
                    </button>
                </div>
            </nav>
            @endunless

            <!-- Account bottom sheet (mobile) -->
            <div
                x-show="accountSheetOpen"
                x-transition.opacity.duration.250ms
                @click="accountSheetOpen = false"
                class="sm:hidden fixed inset-0 z-40 bg-ink/40"
                style="display: none;"
            ></div>
            <div
                id="account-sheet"
                role="dialog"
                aria-label="Tài khoản"
                x-show="accountSheetOpen"
                x-transition:enter="transition-transform ease-glide duration-glide"
                x-transition:enter-start="translate-y-full"
                x-transition:enter-end="translate-y-0"
                x-transition:leave="transition-transform ease-in duration-200"
                x-transition:leave-start="translate-y-0"
                x-transition:leave-end="translate-y-full"
                class="sm:hidden fixed bottom-0 inset-x-0 z-50 bg-white rounded-t-2xl shadow-lg [padding-bottom:env(safe-area-inset-bottom)]"
                style="display: none;"
            >
                <div x-sheet="accountSheetOpen = false" class="px-4 pt-3 pb-2 touch-none">
                    <div class="mx-auto h-1 w-10 rounded-full bg-line"></div>
                </div>

                @auth
                    <div class="px-4 pb-2">
                        <p class="text-sm font-semibold text-ink break-words">{{ Auth::user()->name }}</p>
                        <p class="text-xs text-ink-soft break-all">{{ Auth::user()->email }}</p>
                    </div>
                    <div class="px-2 pb-2 space-y-0.5">
                        <a href="{{ route('dashboard') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Tài khoản của tôi</a>
                        <a href="{{ route('orders.index') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Đơn hàng của tôi</a>
                        <a href="{{ route('wishlist.index') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Yêu thích</a>
                        <a href="{{ route('profile.edit') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Hồ sơ</a>
                        @if (Auth::user()->is_admin)
                            <a href="{{ route('admin.dashboard') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Quản trị</a>
                        @endif
                    </div>
                @else
                    <div class="px-2 pb-2 space-y-0.5">
                        <a href="{{ route('login') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Đăng nhập</a>
                        <a href="{{ route('register') }}" class="block px-3 py-3 rounded-xl text-sm font-medium text-ink hover:bg-paper">Đăng ký</a>
                    </div>
                @endauth

                <div class="border-t border-line px-2 py-2 space-y-0.5">
                    <a href="{{ route('posts.index') }}" class="block px-3 py-3 rounded-xl text-sm text-ink-soft hover:bg-paper">Tin tức</a>
                    <a href="{{ route('pages.services') }}" class="block px-3 py-3 rounded-xl text-sm text-ink-soft hover:bg-paper">Dịch vụ</a>
                    <a href="{{ route('pages.policies') }}" class="block px-3 py-3 rounded-xl text-sm text-ink-soft hover:bg-paper">Chính sách</a>
                    <a href="{{ route('pages.about') }}" class="block px-3 py-3 rounded-xl text-sm text-ink-soft hover:bg-paper">Giới thiệu</a>
                    <a href="{{ route('pages.contact') }}" class="block px-3 py-3 rounded-xl text-sm text-ink-soft hover:bg-paper">Liên hệ</a>
                </div>

                @auth
                    <form method="POST" action="{{ route('logout') }}" class="border-t border-line px-2 py-2">
                        @csrf
                        <button type="submit" class="w-full text-left px-3 py-3 rounded-xl text-sm font-medium text-red-600 hover:bg-red-50">Đăng xuất</button>
                    </form>
                @endauth
            </div>

            @unless (request()->routeIs('compare.show'))
                <x-compare-bar />
            @endunless
        </div>
    </body>
</html>
