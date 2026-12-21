{{-- Self-contained on purpose: no database, no Vite manifest, so it still renders when those are what failed. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') - {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-icon.svg') }}">
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f8fafc; color: #0f172a; font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        main { max-width: 32rem; padding: 2rem 1.5rem; text-align: center; }
        .logo { display: inline-flex; align-items: center; gap: .6rem; color: #0B4174; font-weight: 800; letter-spacing: -.01em; font-size: 1.15rem; text-decoration: none; }
        .logo img { width: 2.25rem; height: 2.25rem; border-radius: 11px; }
        .code { margin: 2rem 0 .25rem; font-size: .875rem; font-weight: 600; color: #475569; letter-spacing: .05em; }
        h1 { margin: 0 0 .75rem; font-size: 1.5rem; }
        p { margin: 0 0 1.5rem; color: #334155; line-height: 1.6; }
        nav { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: center; }
        nav a { padding: .6rem 1rem; border-radius: .75rem; border: 1px solid #cbd5e1; color: #0B4174; text-decoration: none; font-weight: 500; font-size: .9rem; background: #fff; }
        nav a:first-child { background: #0B4174; border-color: #0B4174; color: #fff; }
        nav a:hover, nav a:focus-visible { border-color: #0B4174; }
    </style>
</head>
<body>
    <main>
        <a class="logo" href="{{ url('/') }}"><img src="{{ asset('images/logo-icon.svg') }}" alt=""><span>phuong<span style="color: #D9431F">hihi</span></span></a>
        <div class="code">Lỗi @yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <nav aria-label="Đi tiếp">
            @hasSection('actions')
                @yield('actions')
            @else
                <a href="{{ url('/') }}">Về trang chủ</a>
                <a href="{{ url('/san-pham') }}">Xem sản phẩm</a>
                <a href="{{ url('/tim-kiem') }}">Tìm kiếm</a>
            @endif
        </nav>
    </main>
</body>
</html>
