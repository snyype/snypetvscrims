{{-- Simple prev / page x of y / next pager. $p = LengthAwarePaginator --}}
@if ($p->hasPages())
    <nav class="pager" aria-label="Pages">
        @if ($p->onFirstPage())
            <span class="btn btn-ghost btn-xs" aria-disabled="true">← Newer</span>
        @else
            <a class="btn btn-ghost btn-xs" href="{{ $p->previousPageUrl() }}" rel="prev">← Newer</a>
        @endif
        <span class="hint">Page {{ $p->currentPage() }} of {{ $p->lastPage() }} · {{ $p->total() }} {{ Str::plural('game', $p->total()) }}</span>
        @if ($p->hasMorePages())
            <a class="btn btn-ghost btn-xs" href="{{ $p->nextPageUrl() }}" rel="next">Older →</a>
        @else
            <span class="btn btn-ghost btn-xs" aria-disabled="true">Older →</span>
        @endif
    </nav>
@endif
