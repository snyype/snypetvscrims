{{-- Match / Lobby switcher at the top of the player's game pages. --}}
<nav class="wrap game-tabs" aria-label="Game pages">
    <a href="{{ route('game') }}" @class(['active' => request()->routeIs('game')]) @if (request()->routeIs('game')) aria-current="page" @endif>
        <span aria-hidden="true">⚔️</span> Match
    </a>
    <a href="{{ route('game.lobby') }}" @class(['active' => request()->routeIs('game.lobby')]) @if (request()->routeIs('game.lobby')) aria-current="page" @endif>
        <span aria-hidden="true">👥</span> Lobby
    </a>
</nav>
