@extends('layouts.admin')

@section('title', 'Admin · Maps')
@section('admin-title', 'Maps')
@section('admin-lede', 'Each game has its own map pool. Maps marked "In pool" are used for pick/ban.')

@section('admin')
        <nav class="filter-tabs" aria-label="Filter maps by game">
            <a href="{{ route('admin.maps') }}" @class(['active' => ! $selected])>All games <span>{{ $titles->sum('maps_count') }}</span></a>
            @foreach ($titles as $t)
                <a href="{{ route('admin.maps', ['title' => $t->slug]) }}" @class(['active' => $selected?->is($t)]) style="--tc: {{ $t->color }}">{{ $t->short }} <span>{{ $t->active_maps_count }}/{{ $t->maps_count }}</span></a>
            @endforeach
        </nav>

        <div class="panel" id="maps">
            <h2>{{ $selected ? $selected->name.' maps' : 'Map pools' }} <small>used for pick/ban</small></h2>
            <form method="POST" action="{{ route('admin.maps.store') }}" class="form-row" style="margin-bottom: 18px">
                @csrf
                <select name="game_title_id" aria-label="Game" required>
                    @foreach ($titles as $t)
                        <option value="{{ $t->id }}" @selected(old('game_title_id', $selected?->id) == $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="name" placeholder="Map name (e.g. Overpass)" required maxlength="60" value="{{ old('name') }}">
                <input type="url" name="image_url" placeholder="Image URL (optional)" maxlength="500" value="{{ old('image_url') }}">
                <button class="btn btn-cyan btn-xs" type="submit">+ Add map</button>
            </form>

            @foreach ($shown as $t)
                <div class="map-group">
                    <h3>@include('partials.title-badge', ['t' => $t, 'full' => true]) <span class="hint" style="text-transform:none;letter-spacing:0">{{ $t->maps->where('is_active', true)->count() }} active</span></h3>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr><th>Map</th><th>Image URL</th><th>Active</th><th></th></tr>
                            </thead>
                            <tbody>
                                @forelse ($t->maps as $map)
                                    <tr>
                                        <td>
                                            <form id="m{{ $map->id }}" method="POST" action="{{ route('admin.maps.update', $map) }}">@csrf @method('PATCH')</form>
                                            <input type="text" name="name" value="{{ $map->name }}" form="m{{ $map->id }}" required maxlength="60" aria-label="Map name">
                                        </td>
                                        <td><input type="url" name="image_url" value="{{ $map->image_url }}" form="m{{ $map->id }}" placeholder="https://…" maxlength="500" aria-label="Image URL" style="width:100%;min-width:180px"></td>
                                        <td>
                                            <input type="hidden" name="is_active" value="0" form="m{{ $map->id }}">
                                            <label class="check"><input type="checkbox" name="is_active" value="1" form="m{{ $map->id }}" @checked($map->is_active)> In pool</label>
                                        </td>
                                        <td style="white-space:nowrap">
                                            <button type="submit" form="m{{ $map->id }}" class="btn btn-primary btn-xs">Save</button>
                                            <form method="POST" action="{{ route('admin.maps.destroy', $map) }}" class="inline" onsubmit="return confirm('Delete {{ $map->name }}? It will also disappear from past vetoes.')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="hint">No maps for {{ $t->name }} yet — add one above.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
@endsection
