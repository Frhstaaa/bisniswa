<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('code') — @yield('title') | SAPA</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Inter, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            max-width: 480px;
            width: 100%;
            padding: 40px 32px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
        }
        .brand {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.12em;
            color: #1677ff;
            text-transform: uppercase;
            margin-bottom: 20px;
        }
        .code {
            font-size: 56px;
            font-weight: 900;
            line-height: 1;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
            margin-bottom: 12px;
        }
        h1 {
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 10px;
        }
        p {
            font-size: 14px;
            line-height: 1.6;
            color: #475569;
            margin-bottom: 28px;
        }
        .actions {
            display: flex;
            gap: 10px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            transition: opacity 0.15s ease;
        }
        .btn:hover { opacity: 0.9; }
        .btn-primary { background: #1677ff; color: #ffffff; }
        .btn-secondary { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
    </style>
</head>
<body>
    <main class="card">
        <div class="brand">SAPA · Sistem Automisasi Pesan &amp; Alert</div>
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @yield('actions')
            <a href="{{ url('/') }}" class="btn btn-secondary">Kembali ke Beranda</a>
        </div>
    </main>
</body>
</html>
