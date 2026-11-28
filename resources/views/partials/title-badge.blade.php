{{-- $t = GameTitle|null, $size = px (default 22) --}}
@if ($t)
    <span class="title-badge" style="--tc: {{ $t->color }}">
        @if ($t->iconUrl())
            <img src="{{ $t->iconUrl() }}" alt="" width="{{ $size ?? 22 }}" height="{{ $size ?? 22 }}">
        @else
            <span class="title-fallback" style="width: {{ $size ?? 22 }}px; height: {{ $size ?? 22 }}px">{{ mb_substr($t->short, 0, 1) }}</span>
        @endif
        <span>{{ ($full ?? false) ? $t->name : $t->short }}</span>
    </span>
@endif
