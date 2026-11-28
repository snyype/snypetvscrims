@extends('layouts.app')

@section('title', $title->name.' history')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1 class="title-hero" style="--tc: {{ $title->color }}">
            @if ($title->iconUrl())
                <img src="{{ $title->iconUrl() }}" alt="" width="64" height="64">
            @endif
            <span>
                <span class="script">History</span>
                <span @class(['block', 'long' => mb_strlen($title->name) > 22])>{{ $title->name }}</span>
            </span>
        </h1>
        <p>Every finished {{ $title->short }} scrim, newest first. <a href="{{ route('titles.show', $title) }}" style="color:var(--cyan);font-weight:700">← Back to {{ $title->name }}</a></p>
    </div>

    <div class="stack">
        <form method="GET" class="panel form-row history-filters">
            <label class="check" for="f-team">Winner</label>
            <select id="f-team" name="team" onchange="this.form.submit()">
                <option value="">Any team</option>
                @foreach ($teams as $t)
                    <option value="{{ $t->id }}" @selected(($filters['team'] ?? null) == $t->id)>{{ $t->sideLabel() }} · {{ $t->name }}</option>
                @endforeach
            </select>
            <label class="check" for="f-month">Month</label>
            <select id="f-month" name="month" onchange="this.form.submit()">
                <option value="">All time</option>
                @foreach ($months as $m)
                    <option value="{{ $m }}" @selected(($filters['month'] ?? null) === $m)>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->format('F Y') }}</option>
                @endforeach
            </select>
            <noscript><button class="btn btn-primary btn-xs" type="submit">Filter</button></noscript>
            @if (array_filter($filters))
                <a href="{{ route('titles.history', $title) }}" class="btn btn-ghost btn-xs">Clear filters</a>
            @endif
        </form>

        <section class="panel">
            <h2>Results <small>{{ $games->total() }} {{ Str::plural('game', $games->total()) }}</small></h2>
            @forelse ($games as $g)
                @include('partials.game-summary', ['g' => $g])
            @empty
                <p class="hint">No finished games{{ array_filter($filters) ? ' match these filters' : ' yet' }}.</p>
            @endforelse
            @include('partials.pager', ['p' => $games])
        </section>
    </div>
</div>
@endsection
