{{-- One badge as a card. $badge = Badge (pivot optional), $new = bool (plays the unlock animation). --}}
<div @class(['pbadge', 'pbadge-new' => $new ?? false, 'rarity-'.$badge->rarity])
     style="--bc: {{ $badge->color }}; --rc: {{ $badge->rarityColor() }}" data-badge="{{ $badge->slug }}">
    <span class="pbadge-icon">@include($badge->iconView(), ['size' => 52])</span>
    <span class="pbadge-text">
        <span class="pbadge-rarity">{{ $badge->rarityLabel() }}</span>
        <b>{{ $badge->name }}</b>
        @if ($badge->description)<span>{{ $badge->description }}</span>@endif
        @if ($badge->pivot?->awarded_at)
            <small>{{ $badge->pivot->source === 'drop' ? 'Dropped' : 'Since' }} {{ \Illuminate\Support\Carbon::parse($badge->pivot->awarded_at)->format('M j, Y') }}</small>
        @elseif ($new ?? false)
            <small>Just unlocked</small>
        @endif
    </span>
</div>
