<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dashboard') - LaporFasilitas Admin</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f6f7f9; --card: #ffffff; --text: #1c1f24; --muted: #5b6470; --line: #d9dde3;
            --brand: #1f5fbf; --brand-text: #ffffff; --danger: #b3261e; --ok: #1b6e3c;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #14161a; --card: #1d2025; --text: #e8eaed; --muted: #9aa3ad; --line: #323840;
                --brand: #7fb0ff; --brand-text: #0b1a33; --danger: #ff8a80; --ok: #7bd88f;
            }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        a { color: var(--brand); }
        header.top { background: var(--card); border-bottom: 1px solid var(--line); }
        header.top .bar { max-width: 960px; margin: 0 auto; padding: 12px 16px; display: flex; flex-wrap: wrap; gap: 12px 20px; align-items: center; }
        header.top strong { font-size: 1.05rem; }
        header.top nav { display: flex; gap: 16px; flex: 1; }
        header.top nav a { text-decoration: none; padding: 4px 0; border-bottom: 2px solid transparent; }
        header.top nav a.active { border-bottom-color: var(--brand); font-weight: 600; }
        header.top form { margin: 0; display: flex; align-items: center; gap: 12px; }
        main { max-width: 960px; margin: 0 auto; padding: 20px 16px 48px; }
        h1 { font-size: 1.4rem; margin: 0 0 16px; }
        h2 { font-size: 1.05rem; margin: 0 0 8px; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 8px; padding: 16px; margin-bottom: 16px; }
        .muted { color: var(--muted); }
        .flash { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; border: 1px solid var(--line); background: var(--card); }
        .flash.ok { border-color: var(--ok); }
        .flash.err { border-color: var(--danger); }
        .field-error { color: var(--danger); margin: 4px 0 0; }
        label { display: block; font-weight: 600; margin: 12px 0 4px; }
        input[type=email], input[type=password], textarea { width: 100%; padding: 10px; font: inherit; color: inherit; background: var(--bg); border: 1px solid var(--line); border-radius: 6px; }
        textarea { resize: vertical; }
        .btn { font: inherit; padding: 10px 16px; border-radius: 6px; border: 1px solid var(--brand); background: var(--brand); color: var(--brand-text); cursor: pointer; }
        .btn.secondary { background: transparent; color: var(--brand); }
        .btn.danger { background: transparent; border-color: var(--danger); color: var(--danger); }
        .link-btn { font: inherit; background: none; border: 0; padding: 0; color: var(--brand); cursor: pointer; text-decoration: underline; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { font-size: .85rem; color: var(--muted); font-weight: 600; }
        .thumb { width: 72px; height: 72px; object-fit: cover; border-radius: 6px; background: var(--line); display: block; }
        .photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 8px; }
        .photos img { width: 100%; height: 180px; object-fit: cover; border-radius: 6px; background: var(--line); }
        .badge { display: inline-block; padding: 2px 8px; border: 1px solid var(--line); border-radius: 999px; font-size: .85rem; margin: 0 6px 6px 0; }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 16px; margin: 0; }
        dt { color: var(--muted); }
        dd { margin: 0; }
        .pager { display: flex; justify-content: space-between; margin-top: 12px; }
        .history { list-style: none; margin: 0; padding: 0; }
        .history li { padding: 8px 0; border-bottom: 1px solid var(--line); }
        .history li:last-child { border-bottom: 0; }
        .login { max-width: 400px; margin: 48px auto; }
    </style>
</head>
<body>
@auth
    <header class="top">
        <div class="bar">
            <strong>LaporFasilitas Admin</strong>
            <nav>
                <a href="{{ route('admin.queue') }}" @class(['active' => request()->routeIs('admin.queue')])>Antrean review</a>
                <a href="{{ route('admin.published') }}" @class(['active' => request()->routeIs('admin.published')])>Laporan terbit</a>
                <a href="{{ route('admin.hidden') }}" @class(['active' => request()->routeIs('admin.hidden')])>Disembunyikan</a>
            </nav>
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <span class="muted">{{ auth()->user()->name }}</span>
                <button type="submit" class="link-btn">Keluar</button>
            </form>
        </div>
    </header>
@endauth
<main>
    @if (session('status'))
        <div class="flash ok" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="flash err" role="alert">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>
