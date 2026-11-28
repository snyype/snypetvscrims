{{--
    $game       Game (vetoes.map, vetoes.team loaded)
    $remaining  Collection<Map> still available
    $step       next step array|null
    $canAct     bool  — show ban/pick buttons on remaining maps
    $action     string route URL to POST map_id to
--}}
@php($verb = $step['action'] ?? null)
<div class="veto-board">
    @foreach ($game->vetoes as $v)
        <div class="map-card {{ $v->action }}" @if ($v->map->image_url) style="background-image: url('{{ $v->map->image_url }}')" @endif>
            <span class="map-name">{{ $v->map->name }}</span>
            <span class="map-meta">
                @switch($v->action)
                    @case('ban') ✕ Banned by {{ $v->team?->name ?? '—' }} @break
                    @case('pick') ✓ Picked by {{ $v->team?->name ?? '—' }} @break
                    @default ★ Decider
                @endswitch
            </span>
        </div>
    @endforeach

    @foreach ($remaining as $map)
        <div class="map-card" @if ($map->image_url) style="background-image: url('{{ $map->image_url }}')" @endif>
            <span class="map-name">{{ $map->name }}</span>
            <span class="map-meta">Available</span>
            @if ($canAct && $verb)
                <form method="POST" action="{{ $action }}">
                    @csrf
                    <input type="hidden" name="map_id" value="{{ $map->id }}">
                    <button type="submit" class="btn btn-xs {{ $verb === 'ban' ? 'btn-danger' : 'btn-cyan' }}">
                        {{ $verb === 'ban' ? 'Ban' : 'Pick' }}
                    </button>
                </form>
            @endif
        </div>
    @endforeach
</div>
