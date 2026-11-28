{{-- $rows = Leaderboard::forTitle(...), $compact = bool --}}
@if ($rows->isEmpty())
    <p class="hint lb-empty">No ranked players yet — the board fills in once a game finishes and K/D/A is recorded.</p>
@else
    <div class="table-wrap">
        <table class="data lb">
            <thead>
                <tr>
                    <th class="num">#</th>
                    <th>Player</th>
                    <th class="num" title="Scrim Rating">SR</th>
                    <th class="num">GP</th>
                    @unless ($compact ?? false)
                        <th class="num">W</th>
                        <th class="num">Win %</th>
                        <th class="num">K</th>
                        <th class="num">D</th>
                        <th class="num">A</th>
                    @endunless
                    <th class="num">KDA</th>
                    @unless ($compact ?? false)
                        <th class="num">MVP</th>
                        <th class="num" title="Average match points">Avg pts</th>
                    @endunless
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr @class(['top' => $r->rank <= 3, 'me' => auth()->id() === $r->user->id])>
                        <td class="num"><span class="rank r{{ min($r->rank, 4) }}">{{ $r->rank }}</span></td>
                        <td>
                            <div class="who">
                                @if ($r->user->avatar)
                                    <img src="{{ $r->user->avatar }}" alt="" referrerpolicy="no-referrer">
                                @else
                                    <div class="initial">{{ strtoupper(mb_substr($r->user->name, 0, 1)) }}</div>
                                @endif
                                <a class="clip-name player-link" href="{{ route('players.show', $r->user) }}" title="{{ $r->user->name }}">{{ $r->user->name }}</a>
                            </div>
                        </td>
                        <td class="num"><b class="sr">{{ number_format($r->rating) }}</b></td>
                        <td class="num">{{ $r->games }}</td>
                        @unless ($compact ?? false)
                            <td class="num">{{ $r->wins }}</td>
                            <td class="num">{{ $r->win_rate }}%</td>
                            <td class="num">{{ $r->kills }}</td>
                            <td class="num">{{ $r->deaths }}</td>
                            <td class="num">{{ $r->assists }}</td>
                        @endunless
                        <td class="num">{{ number_format($r->kda, 2) }}</td>
                        @unless ($compact ?? false)
                            <td class="num">{{ $r->mvps ?: '–' }}</td>
                            <td class="num">{{ $r->avg_points }}</td>
                        @endunless
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
