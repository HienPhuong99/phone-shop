{{--
    Account pages (tài khoản, hồ sơ) sit inside the storefront's own header,
    navigation and footer, so a signed-in customer never lands on a page
    that looks like a different site.
--}}
<x-shop-layout :title="'Tài khoản — '.config('app.name', 'phuonghihi')" :noindex="true">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @isset($header)
            <div class="mb-6">
                {{ $header }}
            </div>
        @endisset

        {{ $slot }}
    </div>
</x-shop-layout>
