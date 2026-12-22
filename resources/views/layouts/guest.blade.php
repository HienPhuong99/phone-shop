<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, follow">

        <title>{{ $title ? $title.' - ' : '' }}{{ config('app.name', 'phuonghihi') }}</title>

        @include('layouts.icons')

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-ink antialiased bg-paper">
        {{-- Sign-in / sign-up pages: same brand, colours and font as the shop, with a way back to it. --}}
        <main class="min-h-screen flex flex-col items-center px-4 pt-10 pb-12 sm:justify-center sm:pt-0">
            <a href="{{ route('home') }}" aria-label="phuonghihi — Về trang chủ" class="flex items-center gap-2.5 font-extrabold text-2xl tracking-tight">
                <img src="{{ asset('images/logo-icon.svg') }}" alt="" class="h-10 w-10 rounded-[12px] shadow-sm">
                <span><span class="text-brand">phuong</span><span class="text-[#D9431F]">hihi</span></span>
            </a>

            <div class="w-full sm:max-w-md mt-6 px-6 py-6 bg-white border border-line shadow-sm rounded-2xl">
                @if ($title)
                    <h1 class="text-xl font-bold text-ink mb-4">{{ $title }}</h1>
                @endif
                {{ $slot }}
            </div>

            <a href="{{ route('home') }}" class="inline-flex items-center min-h-[44px] mt-4 text-sm text-ink-soft hover:text-brand">&larr; Tiếp tục mua sắm</a>
        </main>
    </body>
</html>
