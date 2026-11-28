{{-- $backups = Collection<GameBackup> (game, author loaded), $showGame = bool --}}
@if ($backups->isEmpty())
    <p class="hint">No backups yet. One is saved automatically every time a game is restarted or restored.</p>
@else
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Saved</th>
                    @if ($showGame ?? false)<th>Game</th>@endif
                    <th>Why</th>
                    <th>What's in it</th>
                    <th>By</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($backups as $b)
                    <tr>
                        <td style="white-space:nowrap">{{ $b->created_at->format('M j, g:i:s A') }}</td>
                        @if ($showGame ?? false)
                            <td class="clip"><a href="{{ route('mod.games.show', $b->game) }}" style="color:var(--cyan);font-weight:700" title="{{ $b->game->title }}">#{{ $b->game->id }} {{ $b->game->title }}</a></td>
                        @endif
                        <td><span class="tag {{ $b->reason === 'restart' ? 'veto' : 'mod' }}">{{ $b->reasonLabel() }}</span></td>
                        <td>{{ $b->summary ?: '—' }}@if ($b->restored_at)<br><small class="hint">restored {{ $b->restored_at->format('M j, g:i A') }}</small>@endif</td>
                        <td>{{ $b->author?->name ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('mod.games.backups.restore', [$b->game_id, $b]) }}"
                                  onsubmit="return confirm('Restore this backup? The game\'s current state will be backed up first.')">
                                @csrf
                                <button type="submit" class="btn btn-cyan btn-xs">Restore</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
