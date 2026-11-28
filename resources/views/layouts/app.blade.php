<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Scrims') — Ashim vs Mercy</title>
    <meta name="description" content="Ashim vs Mercy · Counter-Strike 2 scrims. Register as a player with Discord.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700;800&family=Yellowtail&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/scrims.css') }}?v={{ filemtime(public_path('css/scrims.css')) }}">
</head>
<body>
    <div class="sky"></div>
    <div class="sun"></div>
    <div class="grain"></div>
    <div class="palms left">{!! $icons['palm'] !!}</div>
    <div class="palms right">{!! $icons['palm'] !!}</div>

    @php($me = auth()->user())

    <nav>
        <div class="wrap">
            <a href="{{ route('home') }}" class="brand" aria-label="Scrims home">
                <span class="script">Scrims</span><span class="block">CS2</span>
            </a>

            @auth
                <div class="nav-links">
                    @if ($me->team_id)
                        <a href="{{ route('game') }}" @class(['active' => request()->routeIs('game')])>Game</a>
                    @endif
                    @if ($me->isStaff())
                        <a href="{{ route('mod.index') }}" @class(['active' => request()->routeIs('mod.*')])>Mod</a>
                    @endif
                    @if ($me->is_admin)
                        <a href="{{ route('admin.index') }}" @class(['active' => request()->routeIs('admin.*')])>Admin</a>
                    @endif
                </div>
            @endauth

            <div class="nav-right">
                <a href="{{ $links['kick'] }}" target="_blank" rel="noopener" class="btn btn-kick btn-sm">● Kick</a>
                <a href="{{ $links['youtube'] }}" target="_blank" rel="noopener" class="btn btn-yt btn-sm">{!! $icons['youtube'] !!} YouTube</a>
                @auth
                    <div class="user-chip">
                        @if ($me->avatar)
                            <img src="{{ $me->avatar }}" alt="" referrerpolicy="no-referrer">
                        @else
                            <div class="initial">{{ strtoupper(mb_substr($me->name, 0, 1)) }}</div>
                        @endif
                        <span>{{ $me->name }}</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Log out</button>
                        </form>
                    </div>
                @else
                    <a href="{{ route('sso.redirect') }}" class="btn btn-discord btn-sm">{!! $icons['discord'] !!} Sign in</a>
                @endauth
            </div>
        </div>
    </nav>

    <div class="wrap">
        @if (session('status'))
            <div class="flash ok" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="flash err" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="flash err" role="alert">{{ $errors->first() }}</div>
        @endif
    </div>

    @yield('content')

    <footer>
        <div class="brand"><span class="script">Scrims</span><span class="block">CS2</span></div>
        <p>PO vs Mercyless Gaming · Fan-run scrims. Not affiliated with Valve.</p>
    </footer>

    @stack('scripts')
</body>
</html>
