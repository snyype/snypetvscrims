@extends('layouts.admin')

@section('title', 'Admin · Teams')
@section('admin-title', 'Teams')
@section('admin-lede', 'Every game has its own two teams. Create them and drag players in from the game page.')

@section('admin')
        <section class="panel">
            <h2>Upcoming games <small>{{ $upcoming->count() }}</small></h2>
            @forelse ($upcoming as $g)
                @include('admin._game-teams', ['g' => $g])
            @empty
                <p class="hint">No upcoming games. <a href="{{ route('mod.index') }}" style="color:var(--cyan)">Create one on the Mod desk →</a></p>
            @endforelse
        </section>

        @if ($finished->isNotEmpty())
            <section class="panel">
                <h2>Recent results <small>teams are locked once a game is finished</small></h2>
                @foreach ($finished as $g)
                    @include('admin._game-teams', ['g' => $g])
                @endforeach
            </section>
        @endif
@endsection
