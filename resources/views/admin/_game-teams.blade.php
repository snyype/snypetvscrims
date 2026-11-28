{{-- One game's two teams at a glance. $g = Game (teamA/teamB with players + captain, gameTitle, winner) --}}
<div class="game-teams">
    <div class="gt-head">
        <div>
            <b>{{ $g->title }}</b>
            <span class="hint">@include('partials.title-badge', ['t' => $g->gameTitle]) · {{ $g->scheduled_at?->format('M j, g:i A') ?? 'no start time' }}</span>
        </div>
        @if ($g->hasTeams())
            <a href="{{ route('mod.games.show', $g) }}#teams" class="btn btn-ghost btn-xs">{{ $g->status === 'finished' ? 'View' : 'Edit teams' }}</a>
        @else
            <a href="{{ route('mod.games.show', $g) }}#teams" class="btn btn-primary btn-xs">Create teams</a>
        @endif
    </div>
    @if ($g->hasTeams())
        <div class="gt-sides">
            @foreach ([$g->teamA, $g->teamB] as $t)
                <div class="gt-side" style="--tc: {{ $t->color }}">
                    <div class="gt-name">
                        <b style="color: {{ $t->color }}">{{ $t->name }}</b>
                        @if ($g->winner_id === $t->id)<span class="tag finished">🏆 won</span>@endif
                        <span class="hint">{{ $t->players->count() }} {{ Str::plural('player', $t->players->count()) }} · captain {{ $t->captain?->name ?? 'none' }}</span>
                    </div>
                    @if ($t->players->isNotEmpty())
                        <div class="gt-avatars">
                            @foreach ($t->players->take(8) as $p)
                                @if ($p->avatar)
                                    <img src="{{ $p->avatar }}" alt="{{ $p->name }}" title="{{ $p->name }}" referrerpolicy="no-referrer" loading="lazy">
                                @else
                                    <span class="initial" title="{{ $p->name }}">{{ strtoupper(mb_substr($p->name, 0, 1)) }}</span>
                                @endif
                            @endforeach
                            @if ($t->players->count() > 8)<span class="more">+{{ $t->players->count() - 8 }}</span>@endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <p class="hint">Teams not created yet.</p>
    @endif
</div>
