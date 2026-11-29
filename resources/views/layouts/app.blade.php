<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php($brand = \App\Support\Site::get('layout.brand_name'))
    @php($metaTitle = trim($__env->yieldContent('title', 'Scrims')).' — '.$brand)
    @php($metaDescription = trim($__env->yieldContent('description')) ?: \App\Support\Site::get('seo.description'))
    @php($ogImage = trim($__env->yieldContent('og_image')) ?: \App\Support\Site::image('seo.image'))
    @php($ogTitle = trim($__env->yieldContent('og_title')) ?: $metaTitle)
    @php($themeColor = trim($__env->yieldContent('theme_color')) ?: \App\Support\Site::get('seo.theme_color'))
    <title>{{ $metaTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="theme-color" content="{{ $themeColor }}">
    <link rel="canonical" href="{{ url()->current() }}">
    {{-- Link previews (Discord, WhatsApp, X, etc.) --}}
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ trim($__env->yieldContent('og_image_alt')) ?: $brand.' — '.\App\Support\Site::get('layout.brand_tagline') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700;800&family=Yellowtail&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/scrims.css') }}?v={{ filemtime(public_path('css/scrims.css')) }}">
    <script>try { if (localStorage.getItem('scrims:large-text') === '1') document.documentElement.classList.add('large-text'); } catch (_) {}</script>
    <script src="{{ asset('js/select.js') }}?v={{ filemtime(public_path('js/select.js')) }}" defer></script>
</head>
<body>
    <div class="sky"></div>
    <div class="grain"></div>
    @include('partials.nepal-backdrop')

    @php($me = auth()->user())

    <nav class="site-nav" aria-label="Main">
        <div class="wrap">
            <a href="{{ route('home') }}" class="brand" aria-label="{{ $brand }} {{ \App\Support\Site::get('layout.brand_tagline') }} home">
                <span class="script">{{ $brand }}</span><span class="block">{{ \App\Support\Site::get('layout.brand_tagline') }}</span>
            </a>

            @auth
                <div class="nav-links">
                    @if ($me->team_id)
                        <a href="{{ route('game') }}" @class(['active' => request()->routeIs('game', 'game.lobby')])>Game</a>
                    @endif
                    @if ($me->isStaff())
                        <a href="{{ route('mod.index') }}" @class(['active' => request()->routeIs('mod.*')])>Mod</a>
                    @endif
                    @if ($me->is_admin)
                        <a href="{{ route('admin.index') }}" @class(['active' => request()->routeIs('admin.*')])>Admin</a>
                    @endif
                </div>
            @endauth

            <form method="GET" action="{{ route('search') }}" class="nav-search" role="search">
                <input type="search" name="q" placeholder="Search players & games" aria-label="Search players and games" maxlength="60" value="{{ request()->routeIs('search') ? request('q') : '' }}">
            </form>
            <a href="{{ route('calendar') }}" class="nav-cal" title="Calendar" aria-label="Calendar" @if (request()->routeIs('calendar')) aria-current="page" @endif>📅</a>

            <div class="nav-right">
                @auth
                    {{-- Account menu: click the chip for profile, settings and log out. --}}
                    <details class="user-menu" data-user-menu>
                        <summary class="user-chip" aria-label="Account menu for {{ $me->name }}">
                            @if ($me->avatar)
                                <img src="{{ $me->avatar }}" alt="" referrerpolicy="no-referrer">
                            @else
                                <div class="initial">{{ strtoupper(mb_substr($me->name, 0, 1)) }}</div>
                            @endif
                            <span>{{ $me->name }}</span>
                            <svg class="caret" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </summary>
                        <div class="user-menu-list">
                            <a href="{{ route('players.show', $me) }}" @if (request()->routeIs('players.show') && request()->route('user')?->is($me)) aria-current="page" @endif>
                                <span aria-hidden="true">👤</span> My profile
                            </a>
                            <a href="{{ route('settings') }}" @if (request()->routeIs('settings')) aria-current="page" @endif>
                                <span aria-hidden="true">⚙️</span> Settings
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"><span aria-hidden="true">⏻</span> Log out</button>
                            </form>
                        </div>
                    </details>
                @else
                    <a href="{{ route('sso.redirect') }}" class="btn btn-discord btn-sm">{!! $icons['discord'] !!} Sign in</a>
                @endauth
            </div>
        </div>
    </nav>

    @if (\App\Support\Site::bool('layout.notice_on') && filled(\App\Support\Site::get('layout.notice_text')))
        <div class="notice-bar" role="note">
            @if (filled(\App\Support\Site::get('layout.notice_url')))
                <a href="{{ \App\Support\Site::get('layout.notice_url') }}" target="_blank" rel="noopener">{{ \App\Support\Site::get('layout.notice_text') }} →</a>
            @else
                <span>{{ \App\Support\Site::get('layout.notice_text') }}</span>
            @endif
        </div>
    @endif

    {{-- Mod and admin pages: actions update the page in place (public/js/soft-forms.js). --}}
    @php($softForms = auth()->check() && auth()->user()->isStaff() && request()->routeIs('mod.*', 'admin.*'))
    @if ($softForms)
    <div data-soft-root>
    @endif
    <div class="wrap">
        @include('partials.breadcrumbs', ['crumbs' => \App\Support\Breadcrumbs::forRoute(request()->route())])
        @if (session('status'))
            <div class="flash ok" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="flash err" role="alert">{{ session('error') }}</div>
        @endif
        @if (session('sso_disabled'))
            <div class="flash err flash-action" role="alert">
                <span>SSO login is disabled. Ask the admin to enable it.</span>
                <a href="{{ \App\Support\Site::get('layout.contact_url') }}" target="_blank" rel="noopener" class="btn btn-instagram btn-xs">{!! $icons['instagram'] !!} Message admin</a>
            </div>
        @endif
        @if ($errors->any())
            <div class="flash err" role="alert">{{ $errors->first() }}</div>
        @endif
    </div>

    @yield('content')
    @if ($softForms)
    </div>
    @endif

    @if (config('app.dev_login'))
        <p class="wrap hint" style="text-align:center;padding:10px 0">🧪 Local testing: <a href="{{ route('dev.login') }}" style="color:var(--cyan);font-weight:700">sign in as another player</a></p>
    @endif
    <footer>
        <div class="brand"><span class="script">{{ $brand }}</span><span class="block">{{ \App\Support\Site::get('layout.brand_tagline') }}</span></div>
        <p>{{ \App\Support\Site::get('layout.footer_text') }}</p>
        @if (\App\Support\Site::bool('layout.show_contact') && filled(\App\Support\Site::get('layout.contact_url')))
            <a href="{{ \App\Support\Site::get('layout.contact_url') }}" target="_blank" rel="noopener" class="btn btn-instagram btn-xs footer-contact">{!! $icons['instagram'] !!} {{ \App\Support\Site::get('layout.contact_label') }}</a>
        @endif
        <button type="button" class="btn btn-ghost btn-xs text-size" data-text-size aria-pressed="false" title="Bigger text everywhere (good for streams and phones)">Aa · Large text</button>
    </footer>

    <script>
    // Touch screens can't hover: first tap on the brand shows the "Games and Scrims" tooltip, second tap follows the link.
    if (matchMedia('(hover: none)').matches) {
        document.querySelectorAll('.brand').forEach((brand) => {
            let timer = null;
            brand.addEventListener('click', (e) => {
                if (brand.classList.contains('show-tip')) return; // already showing -> let the tap through
                e.preventDefault();
                brand.classList.add('show-tip');
                clearTimeout(timer);
                timer = setTimeout(() => brand.classList.remove('show-tip'), 2500);
            });
        });
    }
    </script>
    <script>
    (() => {
        const btn = document.querySelector('[data-text-size]');
        if (!btn) return;
        const sync = () => btn.setAttribute('aria-pressed', document.documentElement.classList.contains('large-text'));
        btn.addEventListener('click', () => {
            const on = document.documentElement.classList.toggle('large-text');
            try { localStorage.setItem('scrims:large-text', on ? '1' : '0'); } catch (_) {}
            sync();
        });
        sync();
    })();
    </script>
    @auth
    <script>
    // Account menu: close on a click outside it or on Escape (it's a <details>, so it works without this too).
    (() => {
        const menu = document.querySelector('[data-user-menu]');
        if (!menu) return;
        document.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
        });
    })();
    </script>
    @include('partials.badge-reveal', ['unseen' => \App\Support\BadgeDrops::takeUnseen($me->id)])
    @include('partials.coin-flip')
    @endauth
    {{-- Page scripts sit in a marked box so soft-forms.js can run ones a morphed-in page adds. --}}
    <div data-page-scripts hidden>
    @stack('scripts')
    </div>
    @if ($softForms)
    <script src="{{ asset('js/vendor/idiomorph-0.8.0.min.js') }}"></script>
    <script src="{{ asset('js/soft-forms.js') }}?v={{ filemtime(public_path('js/soft-forms.js')) }}"></script>
    @endif
</body>
</html>
