<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Privacy Policy – ' . $appName)</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #f3f6fb;
            --surface: #ffffff;
            --surface-alt: #f8fafd;
            --border: #e1e8f0;
            --text: #14243a;
            --muted: #5b6b82;
            --heading: #123e72;
            --accent: #1769aa;
            --accent-soft: #eef5fc;
            --warn-bg: #fff8eb;
            --warn-border: #f5d08a;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font: 16px/1.68 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Kantumruy Pro", sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .wrap {
            max-width: 880px;
            margin: 36px auto;
            padding: 0 18px 48px;
        }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: clamp(22px, 5vw, 48px);
            box-shadow: 0 12px 40px rgba(16, 42, 86, 0.07);
        }
        .brand-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding-bottom: 22px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 24px;
        }
        .brand-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .brand-left img {
            width: 64px;
            height: 64px;
            object-fit: contain;
            border-radius: 14px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            padding: 4px;
        }
        .eyebrow {
            margin: 0 0 2px;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--accent);
        }
        h1 {
            margin: 0;
            font-size: clamp(1.5rem, 3.2vw, 2rem);
            color: var(--heading);
            line-height: 1.25;
        }
        .header-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 999px;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--heading);
            font: 600 0.85rem/1.2 inherit;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .btn-pill:hover {
            background: var(--accent-soft);
            border-color: #b7d3ee;
        }
        .btn-pill.active {
            background: var(--accent);
            border-color: var(--accent);
            color: #fff;
        }
        .meta-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 0 0 22px;
        }
        .meta-pill {
            display: inline-flex;
            align-items: center;
            padding: 5px 12px;
            border-radius: 999px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            color: var(--muted);
            font-size: 0.86rem;
        }
        .meta-pill strong {
            color: var(--text);
            margin-right: 5px;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
            gap: 12px;
            margin: 22px 0 26px;
        }
        .summary-item {
            background: var(--accent-soft);
            border: 1px solid #d4e5f7;
            border-radius: 14px;
            padding: 14px 16px;
        }
        .summary-item strong {
            display: block;
            color: var(--heading);
            font-size: 0.94rem;
            margin-bottom: 4px;
        }
        .summary-item span {
            color: var(--muted);
            font-size: 0.88rem;
            line-height: 1.45;
            display: block;
        }
        .toc {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 0 0 28px;
            padding: 14px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 12px;
        }
        .toc a {
            color: var(--accent);
            text-decoration: none;
            font-size: 0.87rem;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 6px;
        }
        .toc a:hover {
            background: var(--accent-soft);
            text-decoration: underline;
        }
        h2 {
            color: var(--heading);
            font-size: 1.2rem;
            margin: 32px 0 10px;
            padding-top: 8px;
            border-top: 1px solid #eef2f7;
            scroll-margin-top: 18px;
        }
        h3 {
            color: var(--text);
            font-size: 1.02rem;
            margin: 18px 0 8px;
        }
        p { margin: 0 0 12px; }
        ul, ol {
            margin: 8px 0 16px;
            padding-left: 22px;
        }
        li { margin-bottom: 8px; }
        a { color: var(--accent); }
        .callout {
            background: var(--accent-soft);
            border-left: 4px solid var(--accent);
            border-radius: 10px;
            padding: 14px 16px;
            margin: 14px 0 18px;
            font-size: 0.95rem;
        }
        .callout.warn {
            background: var(--warn-bg);
            border-left-color: #d97706;
        }
        .table-wrap {
            overflow-x: auto;
            margin: 14px 0 18px;
            border: 1px solid var(--border);
            border-radius: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.92rem;
        }
        th, td {
            text-align: left;
            padding: 11px 14px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }
        th {
            background: var(--surface-alt);
            color: var(--heading);
            font-weight: 700;
        }
        tr:last-child td { border-bottom: none; }
        .policy-body img { max-width: 100%; height: auto; border-radius: 8px; }
        .policy-body table { border: 1px solid var(--border); }
        .policy-footer {
            margin-top: 36px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            color: var(--muted);
            font-size: 0.9rem;
        }
        .footer-links {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
        }
        .is-hidden { display: none !important; }
        @media (max-width: 600px) {
            .wrap { margin: 16px auto; padding: 0 12px 32px; }
            .brand-left img { width: 52px; height: 52px; }
        }
        @media print {
            body { background: #fff; }
            .wrap { margin: 0; padding: 0; max-width: 100%; }
            .card { border: none; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
            h2 { break-after: avoid; }
        }
    </style>
</head>
<body>
<main class="wrap">
    <article class="card">
        <header class="brand-bar">
            <div class="brand-left">
                <img src="{{ asset('assets/images/kneayerng-app-logo.png') }}" alt="{{ $appName }} logo">
                <div>
                    <p class="eyebrow">Official Privacy Policy</p>
                    <h1>@yield('page_title', 'Privacy Policy')</h1>
                </div>
            </div>
            <div class="header-actions no-print">
                @yield('header_actions')
                <button type="button" class="btn-pill" onclick="window.print()">Print / PDF</button>
            </div>
        </header>

        <div class="meta-pills">
            <span class="meta-pill"><strong>App:</strong> {{ $appName }}</span>
            <span class="meta-pill"><strong>Organization:</strong> {{ $companyName }}</span>
            <span class="meta-pill"><strong>Last updated:</strong> {{ $updated }}</span>
        </div>

        @yield('content')

        <footer class="policy-footer">
            <div>
                <strong>{{ $companyName }}</strong>
                @if(!empty($contactEmail))
                    · <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                @endif
            </div>
            <div class="footer-links no-print">
                @if(\Illuminate\Support\Facades\Route::has('app.download-page'))
                    <a href="{{ route('app.download-page') }}">Official Android App Download</a>
                @endif
                <a href="#top" onclick="window.scrollTo({top: 0, behavior: 'smooth'}); return false;">Back to top</a>
            </div>
        </footer>
    </article>
</main>
@stack('scripts')
</body>
</html>
