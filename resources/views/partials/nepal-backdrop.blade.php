{{--
    Page backdrop: Himalayan ranges along the bottom (with a small stupa on the near ridge)
    and strings of prayer flags across the top corners. Fixed behind everything, decorative only.
--}}
@php
    // Prayer flag colours, in their traditional order: sky, air, fire, water, earth.
    $flagColours = ['#2f6fd6', '#f4f1ea', '#d8323c', '#2e9e5b', '#f2c230'];
    // Flags hang along a sagging string: quadratic curve from (0,18) through (300,120) to (600,30).
    $flags = [];
    $n = 15;
    for ($i = 1; $i < $n; $i++) {
        $t = $i / $n;
        $x = (1 - $t) ** 2 * 0 + 2 * (1 - $t) * $t * 300 + $t ** 2 * 600;
        $y = (1 - $t) ** 2 * 18 + 2 * (1 - $t) * $t * 120 + $t ** 2 * 30;
        $flags[] = ['x' => round($x, 1), 'y' => round($y, 1), 'c' => $flagColours[($i - 1) % 5], 'd' => round(($i % 5) * 0.35, 2)];
    }
@endphp
<div class="prayer-flags left" aria-hidden="true">
    <svg viewBox="0 0 600 170" preserveAspectRatio="xMinYMin meet">
        <path d="M0 18 Q300 120 600 30" fill="none" stroke="#e9dcc6" stroke-opacity=".55" stroke-width="1.4"/>
        @foreach ($flags as $f)
            <g class="pf" style="--d: {{ $f['d'] }}s; transform-origin: {{ $f['x'] }}px {{ $f['y'] }}px">
                <rect x="{{ $f['x'] - 13 }}" y="{{ $f['y'] }}" width="26" height="32" rx="1.5" fill="{{ $f['c'] }}"/>
                <path d="M{{ $f['x'] - 8 }} {{ $f['y'] + 9 }} h16 M{{ $f['x'] - 8 }} {{ $f['y'] + 15 }} h16 M{{ $f['x'] - 8 }} {{ $f['y'] + 21 }} h11" stroke="#000" stroke-opacity=".18" stroke-width="1.4"/>
            </g>
        @endforeach
    </svg>
</div>
<div class="prayer-flags right" aria-hidden="true">
    <svg viewBox="0 0 600 170" preserveAspectRatio="xMinYMin meet">
        <path d="M0 18 Q300 120 600 30" fill="none" stroke="#e9dcc6" stroke-opacity=".55" stroke-width="1.4"/>
        @foreach ($flags as $f)
            <g class="pf" style="--d: {{ $f['d'] + 0.2 }}s; transform-origin: {{ $f['x'] }}px {{ $f['y'] }}px">
                <rect x="{{ $f['x'] - 13 }}" y="{{ $f['y'] }}" width="26" height="32" rx="1.5" fill="{{ $f['c'] }}"/>
                <path d="M{{ $f['x'] - 8 }} {{ $f['y'] + 9 }} h16 M{{ $f['x'] - 8 }} {{ $f['y'] + 15 }} h16 M{{ $f['x'] - 8 }} {{ $f['y'] + 21 }} h11" stroke="#000" stroke-opacity=".18" stroke-width="1.4"/>
            </g>
        @endforeach
    </svg>
</div>

<div class="himalaya" aria-hidden="true">
    <svg viewBox="0 0 1440 360" preserveAspectRatio="xMidYMax slice">
        <defs>
            <linearGradient id="hm-far" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3a1a63"/><stop offset="1" stop-color="#1f0c3a"/></linearGradient>
            <linearGradient id="hm-snow" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3e8ff" stop-opacity=".75"/><stop offset="1" stop-color="#f3e8ff" stop-opacity="0"/></linearGradient>
        </defs>
        {{-- far range: the big snow peaks --}}
        <path d="M0 220 L90 160 L150 185 L240 95 L300 140 L380 60 L440 120 L520 85 L590 150 L680 30 L760 115 L830 80 L910 150 L990 70 L1060 130 L1150 95 L1230 160 L1320 110 L1440 170 L1440 360 L0 360 Z" fill="url(#hm-far)"/>
        <path d="M380 60 L404 92 L392 90 L380 104 L367 92 L352 97 Z M680 30 L710 72 L694 68 L680 86 L666 70 L650 76 Z M990 70 L1014 102 L1001 99 L990 112 L978 101 L965 106 Z M240 95 L260 121 L248 119 L240 129 L231 120 L221 124 Z M1150 95 L1170 121 L1158 118 L1150 128 L1141 119 L1131 123 Z" fill="url(#hm-snow)"/>
        {{-- middle ridge --}}
        <path d="M0 270 L120 215 L200 245 L300 190 L390 235 L480 200 L570 245 L670 205 L760 250 L860 200 L950 240 L1060 195 L1160 240 L1260 205 L1360 245 L1440 215 L1440 360 L0 360 Z" fill="#160830"/>
        {{-- near hills, with a small stupa on the left ridge --}}
        <path d="M0 310 L140 270 L260 300 L380 265 L520 305 L660 275 L800 310 L940 270 L1080 305 L1220 272 L1340 300 L1440 280 L1440 360 L0 360 Z" fill="#0a0416"/>
        {{-- Dharahara (Bhimsen Tower), Kathmandu: slender tapering tower, balcony ring, domed crown and spire --}}
        <g fill="#0a0416" transform="translate(1185 283)">
            <rect x="-24" y="-8" width="48" height="12"/>
            <rect x="-18" y="-14" width="36" height="7"/>
            <path d="M-13 -14 L13 -14 L8.5 -128 L-8.5 -128 Z"/>
            <rect x="-15" y="-134" width="30" height="6" rx="1"/>
            <rect x="-15" y="-139" width="2" height="5"/><rect x="-6" y="-139" width="2" height="5"/>
            <rect x="4" y="-139" width="2" height="5"/><rect x="13" y="-139" width="2" height="5"/>
            <rect x="-16" y="-141" width="32" height="2.5" rx="1"/>
            <path d="M-7 -141 L7 -141 L6 -156 L-6 -156 Z"/>
            <path d="M-9 -156 C-9 -168 -4 -174 0 -177 C4 -174 9 -168 9 -156 Z"/>
            <rect x="-1.2" y="-193" width="2.4" height="17"/>
            <circle cx="0" cy="-195" r="2.4"/>
        </g>
        {{-- a few warm windows up the tower --}}
        <g fill="#ffb347" opacity=".55">
            <rect x="1184" y="191" width="2" height="5" rx="1"/>
            <rect x="1184" y="221" width="2" height="5" rx="1"/>
            <rect x="1184" y="251" width="2" height="5" rx="1"/>
        </g>
        <g fill="#0a0416" transform="translate(205 236)">
            <rect x="-34" y="44" width="68" height="8"/>
            <rect x="-28" y="38" width="56" height="7"/>
            <path d="M-24 38 A24 20 0 0 1 24 38 Z"/>
            <rect x="-8" y="10" width="16" height="9"/>
            <path d="M-6 10 L0 -18 L6 10 Z"/>
            <rect x="-1" y="-24" width="2" height="7"/>
        </g>
    </svg>
</div>
