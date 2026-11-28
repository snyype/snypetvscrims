@extends('layouts.app')

@section('title', $q !== '' ? 'Search: '.$q : 'Search')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Search</span><span @class(['block', 'long' => mb_strlen($q) > 22])>{{ $q !== '' ? $q : 'Players & games' }}</span></h1>
    </div>

    <form method="GET" action="{{ route('search') }}" class="panel search-big" role="search">
        <input type="search" name="q" value="{{ $q }}" placeholder="Player, team or game…" aria-label="Search" minlength="2" maxlength="60" autofocus>
        <button type="submit" class="btn btn-primary btn-xs">Search</button>
    </form>

    @if (mb_strlen($q) >= 2)
        @php($total = $players->count() + $games->count() + $titles->count())
        @if ($total === 0)
            <div class="panel" style="margin-top:20px"><p class="hint">Nothing found for “{{ $q }}”.</p></div>
        @else
            <div class="stack" style="margin-top:20px">
                @if ($titles->isNotEmpty())
                    <section class="panel">
                        <h2>Games <small>{{ $titles->count() }}</small></h2>
                        <div class="form-row">
                            @foreach ($titles as $t)
                                <a href="{{ route('titles.show', $t) }}">@include('partials.title-badge', ['t' => $t, 'full' => true])</a>
                            @endforeach
                        </div>
                    </section>
                @endif
                @if ($players->isNotEmpty())
                    <section class="panel">
                        <h2>Players <small>{{ $players->count() }}</small></h2>
                        <ul class="search-players">
                            @foreach ($players as $p)
                                <li>
                                    <a href="{{ route('players.show', $p) }}" class="who">
                                        @if ($p->avatar)<img src="{{ $p->avatar }}" alt="" referrerpolicy="no-referrer" loading="lazy">@else<span class="initial">{{ strtoupper(mb_substr($p->name, 0, 1)) }}</span>@endif
                                        <span>{{ $p->name }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
                @if ($games->isNotEmpty())
                    <section class="panel">
                        <h2>Matches <small>{{ $games->count() }}</small></h2>
                        @foreach ($games as $g)
                            <a class="search-game" href="{{ route('matches.show', $g) }}">
                                <b>{{ $g->title }}</b>
                                <span><span style="color: {{ $g->teamA->color }}">{{ $g->teamA->name }}</span> vs <span style="color: {{ $g->teamB->color }}">{{ $g->teamB->name }}</span></span>
                                <span class="tag {{ $g->status }}">{{ $g->statusLabel() }}</span>
                            </a>
                        @endforeach
                    </section>
                @endif
            </div>
        @endif
    @elseif ($q !== '')
        <p class="hint" style="margin-top:14px">Type at least 2 characters.</p>
    @endif
</div>
@endsection
