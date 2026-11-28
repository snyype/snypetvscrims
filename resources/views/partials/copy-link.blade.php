{{-- Read-only link field with a Copy button. $url, $label (optional) --}}
<div class="copy-link">
    <input type="text" value="{{ $url }}" readonly aria-label="{{ $label ?? 'Link' }}" onclick="this.select()">
    <button type="button" class="btn btn-cyan btn-xs" data-copy="{{ $url }}">Copy link</button>
    <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-ghost btn-xs">Open</a>
</div>
@once
    @push('scripts')
    <script>
    document.addEventListener('click', async e => {
        const btn = e.target.closest('[data-copy]');
        if (!btn) return;
        const text = btn.dataset.copy;
        try {
            await navigator.clipboard.writeText(text);
        } catch (_) {
            const input = btn.parentElement.querySelector('input');
            input.select(); document.execCommand('copy');
        }
        const old = btn.textContent;
        btn.textContent = 'Copied ✓';
        setTimeout(() => (btn.textContent = old), 1500);
    });
    </script>
    @endpush
@endonce
