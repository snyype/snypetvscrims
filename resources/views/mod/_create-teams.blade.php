{{-- Step after creating a game: make its two teams (or copy the last game's). $game, $copySource --}}
<section class="panel create-teams" id="teams">
    <div class="step-badge">Step 2 of 3</div>
    <h2>Create the two teams</h2>
    <p class="hint">Every game has its own teams. Name them here, then drag players into each one. The toss, veto and scores unlock once the teams exist.</p>

    <form method="POST" action="{{ route('mod.games.teams.store', $game) }}" class="create-teams-grid">
        @csrf
        @foreach (['a' => ['red', 'Team Red'], 'b' => ['blue', 'Team Blue']] as $key => [$side, $placeholder])
            <div class="new-team {{ $side }}">
                <span class="side-chip {{ $side }}">{{ $key === 'a' ? 'Side A' : 'Side B' }}</span>
                <label for="team_{{ $key }}_name">Team name</label>
                <div class="form-row">
                    <input type="text" id="team_{{ $key }}_name" name="team_{{ $key }}_name" required maxlength="40"
                           value="{{ old("team_{$key}_name") }}" placeholder="{{ $placeholder }}" autocomplete="off">
                    <input type="color" name="team_{{ $key }}_color" value="{{ old("team_{$key}_color", \App\Models\Team::SIDES[$side]) }}" aria-label="Colour for side {{ strtoupper($key) }}">
                </div>
            </div>
            @if ($key === 'a')<div class="vs" aria-hidden="true">vs</div>@endif
        @endforeach
        <div class="create-teams-actions">
            <button type="submit" class="btn btn-primary">Create teams</button>
        </div>
    </form>

    @if ($copySource)
        <form method="POST" action="{{ route('mod.games.teams.store', $game) }}" class="copy-teams">
            @csrf
            <input type="hidden" name="copy_from" value="{{ $copySource->id }}">
            <span class="hint">Same squads as last time?</span>
            <button type="submit" class="btn btn-ghost btn-xs">
                Copy <b style="color: {{ $copySource->teamA->color }}">{{ $copySource->teamA->name }}</b> vs <b style="color: {{ $copySource->teamB->color }}">{{ $copySource->teamB->name }}</b> from {{ $copySource->title }}
            </button>
        </form>
    @endif
</section>
