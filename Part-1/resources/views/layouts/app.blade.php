<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <style>
        :root { --fg:#1d2430; --muted:#667085; --line:#e4e7ec; --bg:#f7f8fa; --accent:#f59e0b; --danger:#b42318; --ok:#067647; }
        * { box-sizing: border-box; }
        body { margin:0; font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif; color:var(--fg); background:var(--bg); }
        header { background:#111827; color:#fff; }
        header .wrap { display:flex; align-items:center; gap:1.25rem; padding:.75rem 1rem; }
        header a { color:#e5e7eb; text-decoration:none; }
        header a:hover { color:#fff; }
        header .brand { font-weight:700; color:var(--accent); margin-right:auto; }
        header img { width:28px; height:28px; border-radius:50%; vertical-align:middle; object-fit:cover; }
        .wrap { max-width:960px; margin:0 auto; padding:1.5rem 1rem; }
        .card { background:#fff; border:1px solid var(--line); border-radius:10px; padding:1.25rem 1.5rem; margin-bottom:1.25rem; }
        .narrow { max-width:420px; margin:3rem auto; }
        h1 { font-size:1.5rem; margin:0 0 1rem; } h2 { font-size:1.1rem; margin:0 0 .75rem; }
        label { display:block; font-weight:600; margin:.75rem 0 .25rem; }
        input[type=text],input[type=email],input[type=password],input[type=file] { width:100%; padding:.55rem .7rem; border:1px solid #d0d5dd; border-radius:8px; font:inherit; }
        button,.btn { display:inline-block; background:#111827; color:#fff; border:0; border-radius:8px; padding:.55rem 1rem; font:inherit; font-weight:600; cursor:pointer; text-decoration:none; }
        .btn-light { background:#fff; color:var(--fg); border:1px solid #d0d5dd; }
        .btn-danger { background:var(--danger); }
        .linkbtn { background:none; color:#e5e7eb; padding:0; font-weight:400; }
        .actions { margin-top:1rem; display:flex; gap:.5rem; align-items:center; }
        .error { color:var(--danger); font-size:.875rem; margin:.25rem 0 0; }
        .status { background:#ecfdf3; border:1px solid #abefc6; color:var(--ok); padding:.6rem .9rem; border-radius:8px; margin-bottom:1rem; }
        .hint { color:var(--muted); font-size:.875rem; }
        table { width:100%; border-collapse:collapse; } th,td { text-align:left; padding:.55rem .5rem; border-bottom:1px solid var(--line); vertical-align:top; }
        th { font-size:.8rem; text-transform:uppercase; letter-spacing:.03em; color:var(--muted); }
        code { font-size:.85rem; background:#f2f4f7; padding:.1rem .35rem; border-radius:4px; word-break:break-all; }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:.25rem 1.5rem; }
        .avatar-lg { width:96px; height:96px; border-radius:50%; object-fit:cover; border:1px solid var(--line); background:#eee; }
    </style>
</head>
<body>
@auth
    <header>
        <div class="wrap">
            <a class="brand" href="{{ route('miners.index') }}">⛏ {{ config('app.name') }}</a>
            <a href="{{ route('miners.index') }}">Miners</a>
            <a href="{{ route('profile.edit') }}">
                @if (auth()->user()->avatar_path)
                    <img src="{{ route('profile.avatar.show') }}" alt="">
                @endif
                {{ auth()->user()->name }}
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="linkbtn" type="submit">Log out</button>
            </form>
        </div>
    </header>
@endauth

<main class="wrap">
    @if (session('status'))
        <div class="status">{{ [
            'two-factor-authentication-enabled' => 'Scan the QR code to finish enabling two-factor authentication.',
            'two-factor-authentication-confirmed' => 'Two-factor authentication is now enabled.',
            'two-factor-authentication-disabled' => 'Two-factor authentication has been disabled.',
            'recovery-codes-generated' => 'New recovery codes generated.',
        ][session('status')] ?? session('status') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>
