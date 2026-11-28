            <div class="titles">
                @foreach ($titles as $t)
                    <div class="title-card" style="--tc: {{ $t->color }}">
                        <div class="head">
                            @if ($t->iconUrl())
                                <img src="{{ $t->iconUrl() }}" alt="">
                            @else
                                <span class="title-fallback" style="--tc: {{ $t->color }}">{{ mb_substr($t->short, 0, 1) }}</span>
                            @endif
                            <div>
                                <b>{{ $t->name }}</b>
                                <small>{{ $t->short }} · {{ $t->maps_count }} {{ Str::plural('map', $t->maps_count) }} · {{ $t->games_count }} hosted{{ $t->is_default ? ' · built-in' : '' }}</small>
                            </div>
                        </div>
                        <details>
                            <summary>Edit</summary>
                            <form method="POST" action="{{ route('mod.titles.update', $t) }}" enctype="multipart/form-data" class="stack" style="gap:10px">
                                @csrf
                                <div class="form-row">
                                    <input type="text" name="name" value="{{ $t->name }}" required maxlength="60" aria-label="Name">
                                    <input type="text" name="short" value="{{ $t->short }}" required maxlength="12" aria-label="Short name" style="flex:0 0 80px">
                                    <input type="color" name="color" value="{{ $t->color }}" aria-label="Color">
                                </div>
                                <label class="check">Icon <input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                                <div class="form-row">
                                    <button type="submit" class="btn btn-primary btn-xs">Save</button>
                                </div>
                            </form>
                            @unless ($t->is_default)
                                <form method="POST" action="{{ route('mod.titles.destroy', $t) }}" onsubmit="return confirm('Delete {{ $t->name }} and all its maps?')" style="margin-top:8px">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                                </form>
                            @endunless
                        </details>
                    </div>
                @endforeach
            </div>

            <h3>Add a game</h3>
            <form method="POST" action="{{ route('mod.titles.store') }}" enctype="multipart/form-data" class="form-row">
                @csrf
                <input type="text" name="name" placeholder="Name (e.g. Rainbow Six Siege)" required maxlength="60" value="{{ old('name') }}">
                <input type="text" name="short" placeholder="Short (R6)" required maxlength="12" value="{{ old('short') }}" style="flex:0 0 110px">
                <input type="color" name="color" value="{{ old('color', '#ff2e88') }}" aria-label="Color">
                <input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif" aria-label="Icon">
                <button type="submit" class="btn btn-cyan btn-xs">+ Add game</button>
            </form>
            <p class="hint" style="margin-top:8px">Icon: PNG, JPG, WebP or GIF up to 1 MB.@unless (request()->routeIs('admin.*')) Maps for each game are managed in <a href="{{ route('admin.maps') }}" style="color:var(--cyan)">Admin → Maps</a> (admins only).@else Map pools are on the <a href="{{ route('admin.maps') }}" style="color:var(--cyan)">Maps</a> page.@endunless</p>
