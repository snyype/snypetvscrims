{{-- data-* for the coin toss animation (partials/coin-flip): both teams' names and colours. $game (teamA, teamB loaded) --}}
data-coin-a="{{ $game->teamA?->name }}" data-coin-a-color="{{ $game->teamA?->color }}" data-coin-b="{{ $game->teamB?->name }}" data-coin-b-color="{{ $game->teamB?->color }}"
