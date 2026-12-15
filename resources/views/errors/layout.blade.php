{{--
    Shared look for error pages (404, 500, 503 …). It must work even when the database is
    down or the shop is updating, so it reads nothing from the database, loads no outside
    files and keeps its style inline. Never show error details here: they go to the log.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <style>
        *{box-sizing:border-box;margin:0}
        body{min-height:100vh;display:grid;place-items:center;padding:24px;background:#f6f7f9;color:#1f2937;font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali",sans-serif}
        .box{width:100%;max-width:440px;background:#fff;border-radius:16px;padding:36px 28px;text-align:center;box-shadow:0 1px 4px rgba(0,0,0,.06)}
        .code{font-size:56px;font-weight:700;line-height:1;color:#2563eb}
        h1{margin-top:14px;font-size:20px}
        p{margin-top:8px;color:#6b7280;line-height:1.55;font-size:15px}
        .row{margin-top:24px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
        a,button{display:inline-block;padding:10px 18px;border-radius:10px;font:inherit;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer}
        .main{background:#2563eb;color:#fff;border:0}
        .ghost{background:#fff;color:#1f2937;border:1px solid #e5e7eb}
        @media (prefers-color-scheme:dark){body{background:#0f1115;color:#e5e7eb}.box{background:#181b21}.ghost{background:#181b21;color:#e5e7eb;border-color:#2a2f38}p{color:#9ca3af}}
    </style>
</head>
<body>
    <main class="box">
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="row">
            @section('actions')
                <a class="main" href="{{ url('/') }}">{{ __('Go to the home page') }}</a>
                <button type="button" class="ghost" onclick="history.back()">{{ __('Go back') }}</button>
            @show
        </div>
    </main>
</body>
</html>
