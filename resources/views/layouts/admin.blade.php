{{--
    Admin shell: sidebar of admin pages + the page itself.
    Pages: @extends('layouts.admin'), set @section('title'), @section('admin-title'), @section('admin-lede'), @section('admin').
--}}
@extends('layouts.app')

@php
    $adminNav = [
        'Manage' => [
            ['admin.index', 'Overview', '📊'],
            ['admin.users', 'Users', '👥'],
            ['admin.teams', 'Teams', '🛡️'],
            ['admin.games', 'Games', '🎯'],
            ['admin.maps', 'Maps', '🗺️'],
            ['admin.seasons', 'Seasons', '🏁'],
            ['admin.badges', 'Badges', '🎖️'],
            ['admin.discord', 'Discord', '🤖'],
            ['admin.backups', 'Backups', '♻️'],
            ['admin.activity', 'Activity', '📜'],
        ],
        'Site' => collect(\App\Support\Site::pages())
            ->map(fn ($p, $key) => ['admin.site', $p['label'], $p['icon'], ['page' => $key]])
            ->values()->all(),
    ];
@endphp

@section('content')
<div class="wrap page admin-shell">
    <aside class="admin-nav" aria-label="Admin sections">
        @foreach ($adminNav as $group => $items)
            <div class="admin-nav-group">
                <span class="admin-nav-label">{{ $group }}</span>
                @foreach ($items as $item)
                    @php
                        [$route, $label, $icon] = $item;
                        $params = $item[3] ?? [];
                        $active = request()->routeIs($route) && (! $params || request()->route('page') === $params['page']);
                    @endphp
                    <a href="{{ route($route, $params) }}" @class(['active' => $active]) @if ($active) aria-current="page" @endif>
                        <span class="ico" aria-hidden="true">{{ $icon }}</span>{{ $label }}
                    </a>
                @endforeach
            </div>
        @endforeach
        <div class="admin-nav-group">
            <span class="admin-nav-label">Elsewhere</span>
            <a href="{{ route('mod.index') }}"><span class="ico" aria-hidden="true">🎮</span>Mod desk</a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener"><span class="ico" aria-hidden="true">↗</span>View site</a>
        </div>
    </aside>

    <div class="admin-main">
        <div class="page-head">
            <h1><span class="script">Admin</span><span class="block">@yield('admin-title')</span></h1>
            <p>@yield('admin-lede')</p>
        </div>
        <div class="stack">
            @yield('admin')
        </div>
    </div>
</div>
@endsection
