@extends('layouts.app')

@section('title', 'All games')
@section('description', 'Every game on '.\App\Support\Site::get('layout.brand_name').': live, coming up and results.')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">All</span><span class="block">Games</span></h1>
        <p>Live and upcoming games first, then every result. <a href="{{ route('calendar') }}" style="color:var(--cyan);font-weight:700">Calendar →</a></p>
    </div>

    <div class="stack">
        <form method="GET" class="matches-filters">
            <nav class="filter-tabs" aria-label="Show">
                @foreach ([null => 'Everything', 'upcoming' => 'Live & upcoming', 'finished' => 'Results'] as $key => $label)
                    <a href="{{ route('matches.index', array_filter(['status' => $key ?: null, 'title' => $title?->slug])) }}" @class(['active' => $status === ($key ?: null)])>{{ $label }}</a>
                @endforeach
            </nav>
            <select name="title" aria-label="Game" onchange="this.form.submit()">
                <option value="">All games</option>
                @foreach ($titles as $t)
                    <option value="{{ $t->slug }}" @selected($title?->is($t))>{{ $t->name }}</option>
                @endforeach
            </select>
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <noscript><button class="btn btn-ghost btn-xs" type="submit">Filter</button></noscript>
        </form>

        @if ($status !== 'finished')
            <section>
                <div class="section-head" style="margin-bottom:16px">
                    <h2><em>Live</em> &amp; upcoming</h2>
                    <p>{{ $upcoming->count() }} {{ Str::plural('game', $upcoming->count()) }}</p>
                </div>
                @if ($upcoming->isEmpty())
                    <div class="panel"><p class="hint">Nothing coming up{{ $title ? ' for '.$title->name : '' }} right now.</p></div>
                @else
                    <div class="home-games multi">
                        @foreach ($upcoming as $g)
                            @include('partials.home-game-card', ['game' => $g])
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if ($finished !== null)
            <section>
                <div class="section-head" style="margin-bottom:16px">
                    <h2><em>Results</em></h2>
                    <p>{{ $finished->total() }} {{ Str::plural('game', $finished->total()) }}</p>
                </div>
                @if ($finished->isEmpty())
                    <div class="panel"><p class="hint">No results{{ $title ? ' for '.$title->name : '' }} yet.</p></div>
                @else
                    <div class="home-games multi">
                        @foreach ($finished as $g)
                            @include('partials.home-game-card', ['game' => $g])
                        @endforeach
                    </div>
                    @include('partials.pager', ['p' => $finished])
                @endif
            </section>
        @endif
    </div>
</div>
@endsection
