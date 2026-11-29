{{--
    Streamer emblem: an animated Wi-Fi / broadcast signal. The dot pulses and the three arcs light up
    one after another, rippling outwards (CSS in scrims.css: .badge-streamer; still when reduced motion is on).
    $size = px (default 40). Gradient ids are unique per copy.
--}}
@php
    $u = 'st'.\Illuminate\Support\Str::random(6);
    $s = $size ?? 40;
@endphp
<svg class="badge-svg badge-streamer" width="{{ $s }}" height="{{ $s }}" viewBox="0 0 64 64" role="img" aria-label="Streamer badge" xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="{{ $u }}-shield" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#241046"/>
            <stop offset="1" stop-color="#0c0520"/>
        </linearGradient>
        <linearGradient id="{{ $u }}-rim" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#22d3ff"/>
            <stop offset=".55" stop-color="#9146ff"/>
            <stop offset="1" stop-color="#ff2e88"/>
        </linearGradient>
        <linearGradient id="{{ $u }}-wave" x1="0" y1="0" x2="1" y2="0">
            <stop offset="0" stop-color="#22d3ff"/>
            <stop offset=".5" stop-color="#b48bff"/>
            <stop offset="1" stop-color="#ff2e88"/>
        </linearGradient>
        <radialGradient id="{{ $u }}-dot" cx=".4" cy=".35" r=".7">
            <stop offset="0" stop-color="#ffffff"/>
            <stop offset=".45" stop-color="#7ee8ff"/>
            <stop offset="1" stop-color="#22a7ff"/>
        </radialGradient>
        <filter id="{{ $u }}-glow" x="-60%" y="-60%" width="220%" height="220%">
            <feGaussianBlur stdDeviation="1.4" result="b"/>
            <feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
        </filter>
    </defs>

    {{-- shield --}}
    <path d="M32 3 L56 11 V30 C56 45 46 55 32 61 C18 55 8 45 8 30 V11 Z" fill="url(#{{ $u }}-shield)" stroke="url(#{{ $u }}-rim)" stroke-width="2.6" stroke-linejoin="round"/>
    <path d="M32 7.5 L52 14.2 V30 C52 42.5 43.8 51 32 56.4 C20.2 51 12 42.5 12 30 V14.2 Z" fill="none" stroke="#9146ff" stroke-opacity=".3" stroke-width="1"/>

    {{-- faint "always there" arcs, so the shape reads even between pulses --}}
    <g fill="none" stroke="#ffffff" stroke-opacity=".1" stroke-width="3.6" stroke-linecap="round">
        <path d="M27.05 35.05 A7 7 0 0 1 36.95 35.05"/>
        <path d="M22.81 30.81 A13 13 0 0 1 41.19 30.81"/>
        <path d="M18.57 26.57 A19 19 0 0 1 45.43 26.57"/>
    </g>

    {{-- signal: dot + three arcs that light up outwards --}}
    <g filter="url(#{{ $u }}-glow)" fill="none" stroke="url(#{{ $u }}-wave)" stroke-width="3.6" stroke-linecap="round">
        <path class="wf wf-1" d="M27.05 35.05 A7 7 0 0 1 36.95 35.05"/>
        <path class="wf wf-2" d="M22.81 30.81 A13 13 0 0 1 41.19 30.81"/>
        <path class="wf wf-3" d="M18.57 26.57 A19 19 0 0 1 45.43 26.57"/>
    </g>
    <circle class="wf-ring" cx="32" cy="40" r="3.4" fill="none" stroke="#7ee8ff" stroke-width="1.2"/>
    <circle class="wf-dot" cx="32" cy="40" r="3.4" fill="url(#{{ $u }}-dot)" filter="url(#{{ $u }}-glow)"/>

    {{-- LIVE tag --}}
    <rect x="23.5" y="46" width="17" height="7.2" rx="2" fill="#ff2e55"/>
    <circle class="wf-live" cx="26.6" cy="49.6" r="1.1" fill="#fff"/>
    <text x="33.6" y="51.7" text-anchor="middle" font-family="Arial Black, Arial, sans-serif" font-weight="900" font-size="5.2" letter-spacing=".3" fill="#fff">LIVE</text>
</svg>
