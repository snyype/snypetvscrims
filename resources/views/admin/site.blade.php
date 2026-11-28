@extends('layouts.admin')

@php
    use App\Support\Site;
    $viewUrl = route('home');
@endphp

@section('title', 'Admin · '.$config['label'])
@section('admin-title', $config['label'])
@section('admin-lede', $config['description'])

@section('admin')
        <form method="POST" action="{{ route('admin.site.update', $pageKey) }}" enctype="multipart/form-data" class="stack site-form">
            @csrf
            @foreach ($groups as $group => $fields)
                <section class="panel">
                    <h2>{{ $group }}</h2>
                    <div class="site-fields">
                        @foreach ($fields as $name => $f)
                            @php
                                [$type, $label, $default] = $f;
                                $help = $f[3] ?? null;
                                $key = "{$pageKey}.{$name}";
                                $value = old($name, Site::get($key));
                                $custom = Site::isCustom($key);
                                $id = "f-{$name}";
                            @endphp

                            @if ($type === 'bool')
                                <div class="site-field site-field-bool">
                                    <input type="hidden" name="{{ $name }}" value="0">
                                    <label class="switch" for="{{ $id }}">
                                        <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value === '1' || $value === 1 || $value === true)>
                                        <span class="track" aria-hidden="true"></span>
                                        <span>{{ $label }}</span>
                                    </label>
                                    @if ($help)<small class="hint">{{ $help }}</small>@endif
                                </div>
                            @elseif ($type === 'image')
                                <div class="site-field site-field-image">
                                    <label for="{{ $id }}">{{ $label }} @if ($custom)<span class="tag mod">custom</span>@endif</label>
                                    <div class="image-row">
                                        <img src="{{ Site::image($key) }}" alt="" class="site-preview" data-preview="{{ $id }}">
                                        <div class="stack" style="gap:8px">
                                            <input type="file" id="{{ $id }}" name="{{ $name }}" accept="image/png,image/jpeg,image/webp">
                                            @if ($custom)
                                                <label class="check"><input type="checkbox" name="{{ $name }}_reset" value="1"> Go back to the default image</label>
                                            @endif
                                            @if ($help)<small class="hint">{{ $help }}</small>@endif
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="site-field">
                                    <label for="{{ $id }}">{{ $label }} @if ($custom)<span class="tag mod">custom</span>@endif</label>
                                    @if ($type === 'textarea')
                                        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="600" placeholder="{{ $default }}">{{ $value }}</textarea>
                                    @else
                                        <input type="{{ $type === 'url' ? 'url' : 'text' }}" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}"
                                               maxlength="{{ $type === 'url' ? 500 : 160 }}" placeholder="{{ $default }}">
                                    @endif
                                    @if ($help)<small class="hint">{{ $help }}</small>@endif
                                    @if ($custom && $type !== 'url')<small class="hint">Default: “{{ Str::limit($default, 90) }}”. Clear the field to use it again.</small>@endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endforeach

            <div class="panel site-actions">
                <button type="submit" class="btn btn-primary">Save {{ strtolower($config['label']) }}</button>
                <a href="{{ $viewUrl }}" target="_blank" rel="noopener" class="btn btn-ghost btn-xs">View site ↗</a>
            </div>
        </form>

        <form method="POST" action="{{ route('admin.site.reset', $pageKey) }}" onsubmit="return confirm('Reset every {{ strtolower($config['label']) }} setting to the default?')">
            @csrf
            <button type="submit" class="btn btn-danger btn-xs">Reset {{ strtolower($config['label']) }} to defaults</button>
        </form>

@push('scripts')
<script>
// Show a chosen image right away, before saving.
document.querySelectorAll('.site-field-image input[type=file]').forEach(input => {
    input.addEventListener('change', () => {
        const img = document.querySelector(`[data-preview="${input.id}"]`);
        if (img && input.files[0]) img.src = URL.createObjectURL(input.files[0]);
    });
});
</script>
@endpush
@endsection
