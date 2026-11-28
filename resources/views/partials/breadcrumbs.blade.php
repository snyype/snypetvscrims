{{-- $crumbs = App\Support\Breadcrumbs::forRoute(...) — first item is Home, last item is the current page. --}}
@if (count($crumbs) > 1)
    @php($last = count($crumbs) - 1)
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <ol>
            @foreach ($crumbs as $i => $c)
                {{-- On phones the middle steps fold into "…" (all but Home, the parent and the current page). --}}
                <li @class(['crumb', 'crumb-home' => $i === 0, 'crumb-current' => $i === $last, 'crumb-mid' => $i > 0 && $i < $last - 1])>
                    @if ($i > 0)
                        <svg class="crumb-sep" viewBox="0 0 16 16" aria-hidden="true"><path d="M6 3.5 10.5 8 6 12.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @endif
                    @if ($i === $last)
                        <span class="crumb-chip" aria-current="page" title="{{ $c['label'] }}">{{ $c['label'] }}</span>
                    @elseif ($c['url'])
                        <a class="crumb-link" href="{{ $c['url'] }}" @if ($i === 0) aria-label="Home" title="Home" @endif>
                            @if ($i === 0)
                                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3.5 9.2 10 3.8l6.5 5.4V16a.8.8 0 0 1-.8.8h-3.4v-4.6H7.7v4.6H4.3a.8.8 0 0 1-.8-.8z" fill="currentColor"/></svg>
                            @else
                                {{ $c['label'] }}
                            @endif
                        </a>
                    @else
                        <span class="crumb-text">{{ $c['label'] }}</span>
                    @endif
                </li>
                @if ($i === 0 && $last > 2)
                    <li class="crumb crumb-fold" aria-hidden="true">
                        <svg class="crumb-sep" viewBox="0 0 16 16"><path d="M6 3.5 10.5 8 6 12.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="crumb-text">…</span>
                    </li>
                @endif
            @endforeach
        </ol>
    </nav>
    {{-- Lets search engines show the trail instead of a raw URL. --}}
    <script type="application/ld+json">{!! \App\Support\Breadcrumbs::jsonLd($crumbs, url()->current()) !!}</script>
@endif
