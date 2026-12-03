<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'GMO Payment Gateway Demo')</title>
    @yield('head')
    <style>
        :root {
            --bg: #f4f6fb;
            --surface: #ffffff;
            --ink: #1e2433;
            --muted: #6b7280;
            --line: #e5e7eb;
            --brand: #4f46e5;
            --brand-dark: #4338ca;
            --ok: #059669;
            --ok-bg: #ecfdf5;
            --warn: #b45309;
            --warn-bg: #fffbeb;
            --bad: #dc2626;
            --bad-bg: #fef2f2;
            --code-bg: #0f172a;
            --code-ink: #e2e8f0;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "Hiragino Sans",
                "Hiragino Kaku Gothic ProN", "Noto Sans JP", Meiryo, sans-serif;
            line-height: 1.6;
        }
        a { color: var(--brand-dark); }
        .shell { min-height: 100vh; display: flex; flex-direction: column; }
        .topbar {
            display: flex; align-items: center; justify-content: space-between; gap: 16px;
            padding: 14px 24px; background: var(--surface); border-bottom: 1px solid var(--line);
            flex-wrap: wrap;
        }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; font-size: 16px; }
        .brand .dot {
            width: 10px; height: 10px; border-radius: 50%;
            background: var(--brand); box-shadow: 0 0 0 4px rgba(79, 70, 229, .15);
        }
        .nav { display: flex; gap: 4px; flex-wrap: wrap; }
        .nav a {
            padding: 7px 12px; border-radius: 999px; font-size: 13px; font-weight: 600;
            color: var(--muted); text-decoration: none;
        }
        .nav a:hover { background: #eef2ff; color: var(--brand-dark); }
        .nav a.active { background: #eef2ff; color: var(--brand-dark); }
        .env-badge {
            font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 999px;
            background: #eef2ff; color: var(--brand-dark);
        }
        .container { width: 100%; max-width: 1080px; margin: 0 auto; padding: 32px 20px 56px; flex: 1; }
        .page-title { margin: 0 0 4px; font-size: 24px; }
        .page-sub { margin: 0 0 24px; color: var(--muted); font-size: 14px; }
        .grid { display: grid; grid-template-columns: 1.65fr 1fr; gap: 20px; align-items: start; }
        .grid-even { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: start; }
        .grid > *, .grid-even > *, .feature-grid > * { min-width: 0; }
        @media (max-width: 820px) { .grid, .grid-even { grid-template-columns: 1fr; } }

        .card {
            background: var(--surface); border: 1px solid var(--line); border-radius: 14px;
            padding: 22px; box-shadow: 0 1px 2px rgba(16, 24, 40, .04);
        }
        .card + .card { margin-top: 18px; }
        .card h2 {
            margin: 0 0 16px; font-size: 15px; letter-spacing: .02em;
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
        }
        .card h3 { font-size: 14px; margin: 0 0 10px; }
        .tag {
            font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px;
            background: #eef2ff; color: var(--brand-dark);
        }
        .tag-muted { background: #f3f4f6; color: var(--muted); }

        .field { display: block; margin-bottom: 16px; }
        .field > span { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .field input, .field select {
            width: 100%; padding: 11px 12px; font-size: 15px; color: var(--ink);
            border: 1px solid var(--line); border-radius: 10px; background: #fff;
            transition: border-color .15s, box-shadow .15s;
        }
        .field input:focus, .field select:focus {
            outline: none; border-color: var(--brand);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, .15);
        }
        .field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        @media (max-width: 520px) { .field-row { grid-template-columns: 1fr; } }
        .input-group { display: flex; align-items: stretch; }
        .input-group .prefix {
            display: flex; align-items: center; padding: 0 12px; font-weight: 600; color: var(--muted);
            border: 1px solid var(--line); border-right: 0; border-radius: 10px 0 0 10px; background: #f9fafb;
        }
        .input-group input { border-radius: 0 10px 10px 0; }
        .field-error { display: block; margin-top: 6px; color: var(--bad); font-size: 12px; font-style: normal; }
        .hint { margin: 4px 0 0; font-size: 12px; color: var(--muted); }
        .check { display: flex; align-items: center; gap: 8px; font-size: 13px; margin-bottom: 16px; }
        .check input { width: 16px; height: 16px; }

        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            width: 100%; padding: 13px 18px; font-size: 15px; font-weight: 700;
            color: #fff; background: var(--brand); border: 0; border-radius: 11px;
            cursor: pointer; transition: background .15s, transform .05s;
        }
        .btn:hover { background: var(--brand-dark); }
        .btn:active { transform: translateY(1px); }
        .btn:disabled { background: #c7c9d9; cursor: not-allowed; }
        .btn-sm { width: auto; padding: 8px 14px; font-size: 13px; border-radius: 9px; }
        .btn-ghost {
            display: inline-flex; align-items: center; justify-content: center;
            padding: 10px 16px; font-size: 14px; font-weight: 600; text-decoration: none;
            color: var(--brand-dark); background: #eef2ff; border-radius: 10px; border: 0; cursor: pointer;
        }
        .btn-outline {
            display: inline-flex; align-items: center; justify-content: center;
            padding: 8px 14px; font-size: 13px; font-weight: 600; text-decoration: none;
            color: var(--ink); background: #fff; border: 1px solid var(--line); border-radius: 9px; cursor: pointer;
        }
        .btn-danger { background: var(--bad); }
        .btn-danger:hover { background: #b91c1c; }
        .row-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .row-actions .btn { width: auto; }

        .alert { border-radius: 12px; padding: 14px 16px; font-size: 14px; margin-bottom: 18px; }
        .alert ul { margin: 0; padding-left: 18px; }
        .alert-error { background: var(--bad-bg); color: var(--bad); border: 1px solid #fecaca; }
        .alert-warn { background: var(--warn-bg); color: var(--warn); border: 1px solid #fde68a; }
        .alert-ok { background: var(--ok-bg); color: var(--ok); border: 1px solid #a7f3d0; }

        .notes { font-size: 13px; color: var(--muted); }
        .notes h3 { font-size: 13px; color: var(--ink); margin: 0 0 10px; }
        .notes ul { margin: 0; padding-left: 18px; }
        .notes li + li { margin-top: 6px; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }
        .break { word-break: break-all; }

        .footer { padding: 20px; text-align: center; font-size: 12px; color: var(--muted); }

        /* result page */
        .result-head { text-align: center; padding: 8px 0 4px; }
        .result-icon {
            width: 64px; height: 64px; margin: 0 auto 14px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; font-size: 30px;
        }
        .tone-ok .result-icon { background: var(--ok-bg); color: var(--ok); }
        .tone-warn .result-icon { background: var(--warn-bg); color: var(--warn); }
        .tone-bad .result-icon { background: var(--bad-bg); color: var(--bad); }
        .tone-muted .result-icon { background: #f3f4f6; color: var(--muted); }
        .result-label { font-size: 22px; font-weight: 700; margin: 0 0 6px; }
        .result-msg { color: var(--muted); font-size: 14px; margin: 0; }
        .kv { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .kv th, .kv td { text-align: left; padding: 11px 4px; border-bottom: 1px solid var(--line); font-size: 14px; }
        .kv th { color: var(--muted); font-weight: 600; width: 42%; }
        .kv td { text-align: right; }
        .kv tr:last-child th, .kv tr:last-child td { border-bottom: 0; }
        .total { font-size: 18px; font-weight: 700; }
        .status-pill {
            display: inline-block; font-size: 12px; font-weight: 700; padding: 3px 10px; border-radius: 999px;
        }
        .pill-ok { background: var(--ok-bg); color: var(--ok); }
        .pill-warn { background: var(--warn-bg); color: var(--warn); }
        .pill-bad { background: var(--bad-bg); color: var(--bad); }
        .pill-muted { background: #f3f4f6; color: var(--muted); }

        /* tables */
        .table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .table-wrap > .list { min-width: 520px; }
        .table-wrap.wide > .list { min-width: 720px; }
        .list { width: 100%; border-collapse: collapse; font-size: 13px; }
        .list th, .list td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
        .list th { color: var(--muted); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        .list tr:last-child td { border-bottom: 0; }
        .list td.empty { border-bottom: 0; }
        .list .num { text-align: right; }
        .empty { padding: 18px; text-align: center; color: var(--muted); font-size: 13px; border: 1px dashed var(--line); border-radius: 10px; }

        /* JSON + trace */
        .json {
            margin: 0; padding: 14px 16px; border-radius: 12px; background: var(--code-bg); color: var(--code-ink);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px;
            line-height: 1.55; overflow: auto; max-height: 380px; white-space: pre;
        }
        .json-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        @media (max-width: 760px) { .json-grid { grid-template-columns: 1fr; } }
        .json-grid h4 { margin: 0 0 6px; font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }

        .response-panel { border: 1px solid var(--line); border-radius: 12px; padding: 14px; margin-bottom: 14px; }
        .response-panel.ok { border-color: #a7f3d0; background: #f7fefb; }
        .response-panel.bad { border-color: #fecaca; background: #fffafa; }
        .response-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; font-weight: 700; font-size: 13px; }
        .badge { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; }
        .badge.ok { background: var(--ok-bg); color: var(--ok); }
        .badge.bad { background: var(--bad-bg); color: var(--bad); }

        .timeline { margin: 0; padding: 0; list-style: none; }
        .tl-item { border-left: 3px solid var(--line); padding: 0 0 4px 14px; margin-left: 4px; }
        .tl-item + .tl-item { margin-top: 10px; }
        .tl-item.tl-ok { border-left-color: #34d399; }
        .tl-item.tl-bad { border-left-color: #f87171; }
        .tl-item summary {
            display: flex; align-items: center; gap: 8px; cursor: pointer; flex-wrap: wrap;
            font-size: 13px; font-weight: 600; padding: 4px 0;
        }
        .tl-item summary::-webkit-details-marker { display: none; }
        .tl-num {
            width: 22px; height: 22px; border-radius: 50%; background: #eef2ff; color: var(--brand-dark);
            display: inline-flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700;
        }
        .tl-ep { color: var(--muted); font-weight: 400; }
        .tl-ms { color: var(--muted); font-weight: 400; font-size: 11px; margin-left: auto; }
        .tl-item > .json-grid { margin-top: 10px; }
        .tl-error { margin: 8px 0 0; color: var(--bad); font-size: 12px; }

        /* steps / features */
        .steps { margin: 0; padding: 0; list-style: none; counter-reset: step; }
        .steps li {
            position: relative; padding: 0 0 16px 38px; font-size: 13px; color: var(--muted);
        }
        .steps li::before {
            counter-increment: step; content: counter(step);
            position: absolute; left: 0; top: 0; width: 26px; height: 26px; border-radius: 50%;
            background: #eef2ff; color: var(--brand-dark); display: flex; align-items: center;
            justify-content: center; font-size: 12px; font-weight: 700;
        }
        .steps li:last-child { padding-bottom: 0; }
        .steps strong { color: var(--ink); }
        .feature-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        @media (max-width: 760px) { .feature-grid { grid-template-columns: 1fr; } }
        .feature h2 { margin-bottom: 12px; }
        .feature p { font-size: 13px; color: var(--muted); margin: 0 0 14px; }
        .feature .row-actions { margin-top: 16px; }
        .hero { padding: 8px 0 26px; }
        .hero h1 { font-size: 30px; margin: 0 0 10px; }
        .hero p { color: var(--muted); max-width: 680px; margin: 0; font-size: 15px; }
        .chips { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
        .chip { font-size: 12px; padding: 4px 10px; border-radius: 999px; background: #fff; border: 1px solid var(--line); color: var(--muted); max-width: 100%; overflow-wrap: anywhere; }
        .section-title { font-size: 16px; margin: 28px 0 12px; }

        /* small screens */
        @media (max-width: 640px) {
            .topbar {
                display: grid; grid-template-columns: 1fr auto;
                align-items: center; padding: 12px 14px; gap: 8px 10px;
            }
            .brand { grid-column: 1; grid-row: 1; font-size: 14px; }
            .brand .dot { display: none; }
            .env-badge { grid-column: 2; grid-row: 1; justify-self: end; font-size: 10.5px; padding: 3px 8px; white-space: nowrap; }
            .nav { grid-column: 1 / -1; grid-row: 2; width: 100%; gap: 2px; }
            .nav a { padding: 6px 10px; font-size: 12px; }
            .container { padding: 24px 14px 44px; }
            .card { padding: 18px 15px; border-radius: 12px; }
            .card h2 { font-size: 14px; }
            .hero { padding: 4px 0 20px; }
            .hero h1 { font-size: 24px; }
            .hero p { font-size: 14px; }
            .page-title { font-size: 21px; }
            .field input, .field select { font-size: 16px; }
            .json { font-size: 11px; padding: 12px; }
            .kv th, .kv td { padding: 9px 4px; font-size: 13px; }

            /* stack data tables into labeled rows */
            .table-wrap { overflow-x: visible; }
            .table-wrap > .list, .table-wrap.wide > .list { min-width: 0; }
            .list thead { display: none; }
            .list, .list tbody, .list tr, .list td { display: block; width: 100%; }
            .list tr {
                border: 1px solid var(--line); border-radius: 10px;
                padding: 4px 12px; margin: 0 0 10px;
            }
            .list tr:last-child { margin-bottom: 0; }
            .list td {
                display: flex; align-items: center; justify-content: space-between; gap: 14px;
                padding: 8px 0; border-bottom: 1px dashed var(--line);
                text-align: right; overflow-wrap: anywhere;
            }
            .list td:last-child { border-bottom: 0; }
            .list td::before {
                content: attr(data-label); flex: 0 0 auto; text-align: left;
                color: var(--muted); font-size: 11px; font-weight: 600;
                text-transform: uppercase; letter-spacing: .04em;
            }
            .list td:not([data-label])::before { content: none; }
            .list td.empty { display: block; text-align: center; padding: 14px 0; }
            .list .num { text-align: right; }
            .row-actions .btn-outline, .row-actions .btn-ghost { flex: 1 1 auto; }
            .result-label { font-size: 20px; }
        }
    </style>
</head>
<body>
<div class="shell">
    <header class="topbar">
        <div class="brand"><span class="dot"></span> GMO Payment Gateway Demo</div>
        <nav class="nav">
            <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}">Overview</a>
            <a href="{{ route('checkout.create') }}" class="{{ request()->routeIs('checkout.*') ? 'active' : '' }}">Checkout</a>
            <a href="{{ route('cards.index') }}" class="{{ request()->routeIs('cards.*') ? 'active' : '' }}">Card Vault</a>
            <a href="{{ route('payments.index') }}" class="{{ request()->routeIs('payments.*') ? 'active' : '' }}">Payments</a>
            <a href="{{ route('api.docs') }}" class="{{ request()->routeIs('api.*') ? 'active' : '' }}">JSON API</a>
        </nav>
        <span class="env-badge">{{ app()->environment('production') ? 'Production' : 'Test environment' }}</span>
    </header>

    <main class="container">
        @if (session('status'))
            <div class="alert alert-ok">{{ session('status') }}</div>
        @endif

        @yield('content')
    </main>

    <footer class="footer">PG Multi-Payment Service / idPass &middot; 3-D Secure 2.0 &middot; Laravel demo</footer>
</div>
@yield('scripts')
</body>
</html>
