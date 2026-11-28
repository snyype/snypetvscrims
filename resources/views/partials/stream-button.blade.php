{{-- $s = GameStream, $sm = bool small, $prefix = optional text before the name --}}
@php($cls = ['youtube' => 'btn-yt', 'kick' => 'btn-kick', 'twitch' => 'btn-twitch', 'tiktok' => 'btn-tiktok'][$s->platform] ?? 'btn-ghost')
<a href="{{ $s->url }}" target="_blank" rel="noopener" class="btn stream-btn {{ $cls }} {{ ($sm ?? false) ? 'btn-sm' : '' }}">
    {!! $icons[$s->platform] ?? $icons['other'] !!} {{ $prefix ?? '' }}{{ $s->displayName() }}
</a>
