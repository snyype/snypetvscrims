{{-- SnYpe / Zeno devil emblem. $size = px (default 40). Gradient ids are unique per copy so many can share a page. --}}
@php
    $u = 'dv'.\Illuminate\Support\Str::random(6);
    $s = $size ?? 40;
@endphp
<svg class="badge-svg badge-devil" width="{{ $s }}" height="{{ $s }}" viewBox="0 0 64 64" role="img" aria-label="Devil badge" xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="{{ $u }}-shield" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#3a0a1c"/>
            <stop offset="1" stop-color="#12030a"/>
        </linearGradient>
        <linearGradient id="{{ $u }}-rim" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#ffb347"/>
            <stop offset=".5" stop-color="#ff2e55"/>
            <stop offset="1" stop-color="#b3126b"/>
        </linearGradient>
        <linearGradient id="{{ $u }}-face" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#ff4b5c"/>
            <stop offset="1" stop-color="#a3001f"/>
        </linearGradient>
        <linearGradient id="{{ $u }}-horn" x1="0" y1="1" x2="0" y2="0">
            <stop offset="0" stop-color="#e8e0d0"/>
            <stop offset="1" stop-color="#fff7ec"/>
        </linearGradient>
        <radialGradient id="{{ $u }}-eye" cx=".5" cy=".5" r=".5">
            <stop offset="0" stop-color="#fffbe0"/>
            <stop offset=".55" stop-color="#ffd23f"/>
            <stop offset="1" stop-color="#ff8a00"/>
        </radialGradient>
        <filter id="{{ $u }}-glow" x="-50%" y="-50%" width="200%" height="200%">
            <feGaussianBlur stdDeviation="1.4" result="b"/>
            <feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
        </filter>
    </defs>

    {{-- shield --}}
    <path d="M32 3 L56 11 V30 C56 45 46 55 32 61 C18 55 8 45 8 30 V11 Z" fill="url(#{{ $u }}-shield)" stroke="url(#{{ $u }}-rim)" stroke-width="2.6" stroke-linejoin="round"/>
    <path d="M32 7.5 L52 14.2 V30 C52 42.5 43.8 51 32 56.4 C20.2 51 12 42.5 12 30 V14.2 Z" fill="none" stroke="#ff2e55" stroke-opacity=".25" stroke-width="1"/>

    {{-- horns --}}
    <path d="M20.5 26 C15 22 14 15.5 16.8 10.5 C17.6 15.6 20.6 18.6 25.6 20.6 Z" fill="url(#{{ $u }}-horn)" stroke="#5a1020" stroke-width=".8"/>
    <path d="M43.5 26 C49 22 50 15.5 47.2 10.5 C46.4 15.6 43.4 18.6 38.4 20.6 Z" fill="url(#{{ $u }}-horn)" stroke="#5a1020" stroke-width=".8"/>

    {{-- head, with a pointed chin --}}
    <path d="M32 18.5 C41.5 18.5 46 24.5 46 31.5 C46 39.5 40 45.5 32 50.5 C24 45.5 18 39.5 18 31.5 C18 24.5 22.5 18.5 32 18.5 Z" fill="url(#{{ $u }}-face)" stroke="#5a0014" stroke-width="1"/>
    {{-- widow's peak --}}
    <path d="M27 19.3 L32 24.5 L37 19.3" fill="#7a0018" opacity=".7"/>

    {{-- angry brows + glowing eyes --}}
    <path d="M22.6 29 L29.6 31.6" stroke="#2a0008" stroke-width="2.2" stroke-linecap="round"/>
    <path d="M41.4 29 L34.4 31.6" stroke="#2a0008" stroke-width="2.2" stroke-linecap="round"/>
    <g filter="url(#{{ $u }}-glow)">
        <path d="M23.6 32.6 L29.4 34.2 L27 36.6 Z" fill="url(#{{ $u }}-eye)"/>
        <path d="M40.4 32.6 L34.6 34.2 L37 36.6 Z" fill="url(#{{ $u }}-eye)"/>
    </g>

    {{-- grin with fangs --}}
    <path d="M24.8 39.6 C28.6 43.4 35.4 43.4 39.2 39.6 C36 41.2 28 41.2 24.8 39.6 Z" fill="#2a0008"/>
    <path d="M27.6 40.6 L28.8 43.3 L30 40.9 Z" fill="#fff7ec"/>
    <path d="M36.4 40.6 L35.2 43.3 L34 40.9 Z" fill="#fff7ec"/>

    {{-- shine --}}
    <path d="M24 22.5 C26.5 20.6 29.4 20 31.5 20.1" stroke="#fff" stroke-opacity=".35" stroke-width="1.4" stroke-linecap="round" fill="none"/>
</svg>
