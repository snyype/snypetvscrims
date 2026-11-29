@extends('layouts.admin')

@section('title', 'Admin · Badges')
@section('admin-title', 'Badges')
@section('admin-lede', 'Set each badge\'s rarity, choose which ones can drop after games, and make redeem codes.')

@section('admin')
    @if (session('codes'))
        <div class="panel" style="border-color: var(--cyan)">
            <h2>🎟️ New {{ session('codes')['badge'] }} codes <small>shown once, so copy them now</small></h2>
            <textarea readonly rows="{{ min(12, count(session('codes')['list'])) }}" style="width:100%; font-family: ui-monospace, Consolas, monospace" onclick="this.select()">{{ implode("\n", session('codes')['list']) }}</textarea>
        </div>
    @endif

    <div class="panel">
        <h2>🎲 How drops work</h2>
        <p class="hint">
            When a game finishes, every player who played gets <b>one roll</b>. Droppable badges they don't have yet are tried rarest first,
            each at its rarity's odds, and the first hit is theirs (so at most one badge per player per game). Re-declaring a winner never rolls again.
            The player sees a "Badge drop!" reveal on their next page. {{ $rolls }} {{ Str::plural('roll', $rolls) }} so far.
        </p>
        <div class="badge-odds" style="margin-top:10px">
            @foreach (\App\Models\Badge::RARITIES as $key => $r)
                <span style="--rc: {{ $r['color'] }}">{{ $r['label'] }} · {{ rtrim(rtrim(number_format($r['chance'] * 100, 1), '0'), '.') }}% a game</span>
            @endforeach
        </div>
    </div>

    <div class="panel">
        <h2>All badges <small>{{ $badges->count() }}</small></h2>
        @foreach ($badges as $badge)
            <div class="badge-admin-row" id="badge-{{ $badge->slug }}" style="--bc: {{ $badge->color }}; --rc: {{ $badge->rarityColor() }}">
                <span class="pbadge-icon">@include($badge->iconView(), ['size' => 60])</span>
                <span class="pbadge-text">
                    <span class="pbadge-rarity">{{ $badge->rarityLabel() }}{{ $badge->droppable ? ' · drops' : '' }}</span>
                    <b>{{ $badge->name }}</b>
                    @if ($badge->description)<span>{{ $badge->description }}</span>@endif
                    <small style="color: var(--muted)">
                        <code>{{ $badge->slug }}</code> · {{ $badge->users_count }} {{ Str::plural('holder', $badge->users_count) }}
                        · {{ $drops[$badge->id] ?? 0 }} dropped · {{ $unusedCodes[$badge->id] ?? 0 }} unused {{ Str::plural('code', $unusedCodes[$badge->id] ?? 0) }}
                    </small>
                </span>
                <div class="badge-admin-form">
                    <form method="POST" action="{{ route('admin.badges.update', $badge) }}" class="form-row">
                        @csrf
                        <label>Rarity
                            <select name="rarity">
                                @foreach (\App\Models\Badge::RARITIES as $key => $r)
                                    <option value="{{ $key }}" @selected($badge->rarity === $key)>{{ $r['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label><input type="checkbox" name="droppable" value="1" @checked($badge->droppable)> Drops after games</label>
                        <button type="submit" class="btn btn-xs">Save</button>
                    </form>
                    <form method="POST" action="{{ route('admin.badges.codes', $badge) }}" class="form-row">
                        @csrf
                        <label>Codes <input type="number" name="count" value="1" min="1" max="100" style="width:64px"></label>
                        <label>Uses each <input type="number" name="uses" value="1" min="1" max="10000" style="width:76px"></label>
                        <input type="text" name="note" placeholder="For… (optional)" maxlength="120" style="width:140px">
                        <button type="submit" class="btn btn-xs btn-primary">Make codes</button>
                    </form>
                </div>
            </div>
        @endforeach
        <p class="hint" style="margin-top:16px">
            From the command line: <code>php artisan badges:code streamer --count=20</code>, <code>php artisan badges:give snype-zeno Mira</code>.
        </p>
    </div>
@endsection
