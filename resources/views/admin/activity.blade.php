@extends('layouts.admin')

@section('title', 'Admin · Activity')
@section('admin-title', 'Activity')
@section('admin-lede', 'Who changed what, newest first: rosters, scores, results, streams, suspensions and settings.')

@section('admin')
        <nav class="filter-tabs" aria-label="Filter activity">
            <a href="{{ route('admin.activity') }}" @class(['active' => ! $action])>Everything</a>
            @foreach (\App\Support\Activity::LABELS as $key => $label)
                <a href="{{ route('admin.activity', ['action' => $key]) }}" @class(['active' => $action === $key])>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="panel">
            @if ($entries->isEmpty())
                <p class="hint">Nothing here yet.</p>
            @else
                <ol class="activity-list">
                    @foreach ($entries as $e)
                        @php($at = \Illuminate\Support\Carbon::parse($e->created_at))
                        <li>
                            <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->format('D, M j Y · g:i:s A') }}">{{ $at->diffForHumans() }}</time>
                            <span class="who" title="{{ $e->user_name ?? 'System' }}">{{ $e->user_name ?? 'System' }}</span>
                            <span class="what">
                                {{ $e->description }}
                                @if ($e->game_id && $e->game_title)
                                    <small><a href="{{ route('mod.games.show', $e->game_id) }}">{{ $e->game_title }}</a> · <a href="{{ route('admin.activity', ['game' => $e->game_id]) }}">this game only</a></small>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ol>
                @include('partials.pager', ['p' => $entries])
            @endif
        </div>
@endsection
