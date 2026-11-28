{{-- OBS browser source for this game: link, options and a live preview. $game --}}
@php
    $overlay = route('overlay.show', $game);
    $variants = [
        'Default' => $overlay,
        'With game title' => route('overlay.show', ['game' => $game, 'title' => 1]),
        'No background' => route('overlay.show', ['game' => $game, 'bg' => 0]),
        'Always rounds' => route('overlay.show', ['game' => $game, 'score' => 'rounds']),
        'Always maps won' => route('overlay.show', ['game' => $game, 'score' => 'maps']),
    ];
@endphp
<div class="panel" id="overlay">
    <h2>🎥 OBS overlay <small>live scoreboard for your stream</small></h2>
    <p class="hint">
        Shows <b>{{ $game->teamA->name }} [score] vs [score] {{ $game->teamB->name }}</b> in our fonts and updates by itself every 2 seconds.
        {{ $game->best_of == 1 ? 'BO1: the big numbers are the map\'s rounds.' : 'BO3: the big numbers are maps won, with the current map\'s rounds underneath.' }}
    </p>

    <div class="overlay-preview" aria-label="Preview">
        <iframe src="{{ $overlay }}" title="Overlay preview" loading="lazy"></iframe>
    </div>

    <h3>Browser source URL</h3>
    @include('partials.copy-link', ['url' => $overlay, 'label' => 'Overlay URL'])

    <h3>More overlays</h3>
    <div class="overlay-variants">
        @foreach ([
            'veto' => ['🗺️ Map veto', 'live bans & picks with map images · 1280×360'],
            'starting' => ['⏳ Starting soon', 'countdown to the start time · 1280×720'],
            'result' => ['🏆 Result card', 'winner, MVP and K/D/A once the game is finished · 1280×720'],
        ] as $kind => [$label, $hint])
            <div class="overlay-variant">
                <span>{{ $label }} <small class="hint" style="text-transform:none;letter-spacing:0;font-weight:500">{{ $hint }}</small></span>
                @include('partials.copy-link', ['url' => route('overlay.show', ['game' => $game, 'kind' => $kind]), 'label' => $label.' overlay URL'])
            </div>
        @endforeach
    </div>

    <details class="overlay-help">
        <summary>How to add it in OBS · other versions</summary>
        <ol class="flow-steps">
            <li>In OBS: <b>Sources → + → Browser</b>, paste the URL above.</li>
            <li>Width <b>1280</b>, height <b>220</b>. Leave “Custom CSS” as it is (the page is already transparent).</li>
            <li>Tick <b>Refresh browser when scene becomes active</b>.</li>
        </ol>
        <div class="overlay-variants">
            @foreach ($variants as $label => $url)
                <div class="overlay-variant">
                    <span>{{ $label }}</span>
                    @include('partials.copy-link', ['url' => $url, 'label' => $label.' overlay URL'])
                </div>
            @endforeach
        </div>
        <p class="hint">Add <code>&amp;scale=1.5</code> (0.5–3) to any link to make it bigger or smaller. The score changes as soon as a moderator saves the rounds.</p>
    </details>
</div>
