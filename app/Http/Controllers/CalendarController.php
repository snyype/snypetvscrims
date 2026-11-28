<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Support\Site;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Upcoming games: a page, one .ics file per game, and a feed calendars can subscribe to. */
class CalendarController extends Controller
{
    private const LENGTH_MINUTES = 90; // calendar entries need an end time

    public function index(): View
    {
        $games = Game::with(['gameTitle', 'teamA', 'teamB'])->withCount('signups')
            ->where('status', '!=', 'finished')
            ->orderByRaw('scheduled_at is null')->orderBy('scheduled_at')->orderBy('id')
            ->get();

        return view('calendar', [
            'scheduled' => $games->whereNotNull('scheduled_at')->groupBy(fn ($g) => $g->scheduled_at->format('Y-m-d')),
            'unscheduled' => $games->whereNull('scheduled_at'),
            'mine' => auth()->check() ? DB::table('game_signups')->where('user_id', auth()->id())->pluck('game_id')->map(fn ($id) => (int) $id)->all() : [],
        ]);
    }

    /** All scheduled games from the last 30 days on: subscribe once, stay up to date. */
    public function feed(): Response
    {
        $games = Game::with(['gameTitle', 'teamA', 'teamB'])->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', now()->subDays(30))->orderBy('scheduled_at')->get();

        return $this->ics($games, 'calendar.ics');
    }

    public function game(Game $game): Response
    {
        abort_unless($game->scheduled_at, 404);

        return $this->ics(collect([$game->loadMissing(['gameTitle', 'teamA', 'teamB'])]), "game-{$game->id}.ics");
    }

    /** "Add to Google Calendar" link for a scheduled game. */
    public static function googleUrl(Game $game): ?string
    {
        if (! $game->scheduled_at) {
            return null;
        }
        $start = $game->scheduled_at->copy()->utc();

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => self::summary($game),
            'dates' => $start->format('Ymd\THis\Z').'/'.$start->copy()->addMinutes(self::LENGTH_MINUTES)->format('Ymd\THis\Z'),
            'details' => self::details($game),
            'location' => route('matches.show', $game),
        ]);
    }

    private static function summary(Game $game): string
    {
        return $game->title.($game->hasTeams() ? " — {$game->teamA->name} vs {$game->teamB->name}" : '');
    }

    private static function details(Game $game): string
    {
        return trim(($game->gameTitle?->name ?? '').' · BO'.$game->best_of."\n".Site::get('layout.brand_name')."\n".($game->hasTeams() ? route('matches.show', $game) : route('calendar')));
    }

    private function ics(Collection $games, string $filename): Response
    {
        $esc = fn (string $s) => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $s);
        $fold = fn (string $line) => rtrim(chunk_split($line, 73, "\r\n "), "\r\n ");
        $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'scrims';

        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.$esc(Site::get('layout.brand_name')).'//Scrims//EN',
            'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.$esc(Site::get('layout.brand_name').' games'),
        ];
        foreach ($games as $g) {
            $start = $g->scheduled_at->copy()->utc();
            $lines = array_merge($lines, [
                'BEGIN:VEVENT',
                "UID:game-{$g->id}@{$host}",
                'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
                'DTSTART:'.$start->format('Ymd\THis\Z'),
                'DTEND:'.$start->copy()->addMinutes(self::LENGTH_MINUTES)->format('Ymd\THis\Z'),
                'SUMMARY:'.$esc(self::summary($g)),
                'DESCRIPTION:'.$esc(self::details($g)),
                'URL:'.($g->hasTeams() ? route('matches.show', $g) : route('calendar')),
                'STATUS:'.($g->status === 'finished' ? 'CONFIRMED' : 'TENTATIVE'),
                'END:VEVENT',
            ]);
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", array_map($fold, $lines))."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
