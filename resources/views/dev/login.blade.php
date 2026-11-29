@extends('layouts.app')

@section('title', 'Local sign-in')

@section('content')
<div class="wrap page">
    <div class="page-head">
        <h1><span class="script">Local</span><span class="block">Sign in as…</span></h1>
        <p>Testing only. This page exists because <code>APP_ENV=local</code> and <code>DEV_LOGIN=true</code>. Seed players with <code>php artisan db:seed --class=LocalPlayersSeeder</code>.</p>
    </div>

    <div class="panel">
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Player</th><th>Role</th><th>Team now</th><th></th></tr></thead>
                <tbody>
                    @forelse ($users as $u)
                        @php
                            $team = $u->team;
                        @endphp
                        <tr @class(['me' => auth()->id() === $u->id])>
                            <td><b>{{ $u->name }}</b> <span class="hint">{{ $u->email }}</span></td>
                            <td>
                                @if ($u->is_admin)<span class="tag cap">Admin</span>@elseif ($u->is_moderator)<span class="tag mod">Mod</span>@else<span class="tag">Player</span>@endif
                                @if ($team && $team->captain_id === $u->id)<span class="tag cap">Captain</span>@endif
                            </td>
                            <td>
                                @if ($team)
                                    <span style="color: {{ $team->color }}; font-weight:700">{{ $team->name }}</span>
                                @else
                                    <span class="hint">—</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                @if (auth()->id() === $u->id)
                                    <span class="hint">signed in</span>
                                @else
                                    <form method="POST" action="{{ route('dev.login.as', $u) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn btn-xs">Sign in</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="hint">No users yet. Run the seeder above.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
