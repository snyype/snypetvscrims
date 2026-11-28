{{-- "Your server isn't listed?" -> contact button (link and text set in Admin → Site → Header & footer). --}}
@php($contactUrl = \App\Support\Site::get('layout.contact_url'))
@if (filled($contactUrl))
    <div class="contact-dev {{ $class ?? '' }}">
        <span class="hint">Server not in the list?</span>
        <a href="{{ $contactUrl }}" target="_blank" rel="noopener" class="btn btn-instagram btn-xs">{!! $icons['instagram'] !!} {{ \App\Support\Site::get('layout.contact_label') }}</a>
    </div>
@endif
