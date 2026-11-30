<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') - @yield('title') | {{ config('app.name', 'Porua') }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Instrument Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .card {
            width: 100%;
            max-width: 460px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.06), 0 4px 10px -4px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .accent-bar {
            height: 4px;
            background: linear-gradient(90deg, #059669, #0d9488);
        }
        .accent-bar.danger {
            background: linear-gradient(90deg, #e11d48, #f97316);
        }
        .accent-bar.warning {
            background: linear-gradient(90deg, #d97706, #eab308);
        }
        .body {
            padding: 2rem 1.75rem 1.75rem;
            text-align: center;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            margin-bottom: 1rem;
        }
        .badge.danger {
            background: #fff1f2;
            color: #be123c;
            border-color: #fecdd3;
        }
        .badge.warning {
            background: #fffbeb;
            color: #b45309;
            border-color: #fde68a;
        }
        .icon-wrap {
            width: 3.25rem;
            height: 3.25rem;
            border-radius: 0.875rem;
            margin: 0 auto 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            color: #334155;
        }
        .icon-wrap.danger { background: #fff1f2; color: #e11d48; }
        .icon-wrap.warning { background: #fffbeb; color: #d97706; }
        h1 {
            font-size: 1.25rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 0.5rem;
        }
        p.desc {
            font-size: 0.875rem;
            line-height: 1.55;
            color: #64748b;
            margin-bottom: 1.5rem;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.625rem;
            justify-content: center;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.375rem;
            padding: 0.55rem 1rem;
            border-radius: 0.625rem;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.15s ease;
        }
        .btn-primary {
            background: #059669;
            color: #ffffff;
        }
        .btn-primary:hover { background: #047857; }
        .btn-secondary {
            background: #ffffff;
            color: #334155;
            border-color: #cbd5e1;
        }
        .btn-secondary:hover { background: #f8fafc; }
        .footer {
            padding: 0.75rem 1.5rem;
            background: #f8fafc;
            border-top: 1px solid #f1f5f9;
            text-align: center;
            font-size: 0.75rem;
            color: #94a3b8;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="accent-bar @yield('tone', '')"></div>
        <div class="body">
            <div class="icon-wrap @yield('tone', '')">
                @yield('icon')
            </div>
            <div class="badge @yield('tone', '')">Error @yield('code')</div>
            <h1>@yield('title')</h1>
            <p class="desc">@yield('message')</p>
            <div class="actions">
                <a href="{{ url('/dashboard') }}" class="btn btn-primary">Go to Dashboard</a>
                <button type="button" onclick="history.back()" class="btn btn-secondary">Go Back</button>
                @hasSection('show_reload')
                    <button type="button" onclick="location.reload()" class="btn btn-secondary">Try Again</button>
                @endif
            </div>
        </div>
        <div class="footer">
            {{ config('app.name', 'Porua') }} · System Status
        </div>
    </div>
</body>
</html>
