<?php

namespace App\Console\Commands;

use App\Models\GameTitle;
use App\Support\Activity;
use App\Support\Seasons;
use Illuminate\Console\Command;

/**
 * php artisan reset:leaderboard              → end the current season of every game, start the next
 * php artisan reset:leaderboard s1           → end S1 for every game that is on S1 (they move to S2)
 * php artisan reset:leaderboard s3 --game=cs2 → only CS2, and only if it's on S3
 *
 * Nothing is deleted: old seasons' games and leaderboards stay viewable.
 */
class ResetLeaderboard extends Command
{
    protected $signature = 'reset:leaderboard
        {season? : Season to end, e.g. s1 (default: each game\'s current season)}
        {--game=* : Only these games (slug, e.g. cs2 or valorant); repeatable}
        {--force : Don\'t ask for confirmation}';

    protected $description = 'End a leaderboard season and start the next one (per game)';

    public function handle(): int
    {
        $season = null;
        if ($this->argument('season') !== null) {
            $season = Seasons::parse($this->argument('season'));
            if (! $season) {
                $this->error("\"{$this->argument('season')}\" isn't a season. Use something like s1 or s10.");

                return self::FAILURE;
            }
        }

        $titles = GameTitle::orderByDesc('is_default')->orderBy('name')->get();

        if ($slugs = $this->option('game')) {
            $unknown = array_diff($slugs, $titles->pluck('slug')->all());
            if ($unknown) {
                $this->error('Unknown game: '.implode(', ', $unknown).'. Known: '.$titles->pluck('slug')->join(', ').'.');

                return self::FAILURE;
            }
            $titles = $titles->whereIn('slug', $slugs)->values();

            if ($season && ($wrong = $titles->where('season', '!=', $season))->isNotEmpty()) {
                foreach ($wrong as $t) {
                    $this->error("{$t->name} is on {$t->seasonLabel()}, not ".Seasons::label($season).'.');
                }

                return self::FAILURE;
            }
        } elseif ($season) {
            $titles = $titles->where('season', $season)->values();
        }

        if ($titles->isEmpty()) {
            $this->error('No game is on '.Seasons::label($season).' right now.');
            $this->currentSeasons();

            return self::FAILURE;
        }

        $this->table(['Game', 'Ends', 'Starts'], $titles->map(fn ($t) => [$t->name, $t->seasonLabel(), Seasons::label($t->season + 1)])->all());

        if (! $this->option('force') && ! $this->confirm('Reset these leaderboards?', true)) {
            $this->line('Nothing changed.');

            return self::SUCCESS;
        }

        foreach ($titles as $t) {
            $old = $t->seasonLabel();
            $new = Seasons::label(Seasons::reset($t, $t->season, 'console'));
            Activity::log('season', "{$t->name} leaderboard reset: {$old} ended, {$new} started (console).");
            $this->info("{$t->name}: {$old} ended, {$new} started.");
        }

        return self::SUCCESS;
    }

    private function currentSeasons(): void
    {
        $this->table(['Game', 'Current season'], GameTitle::orderBy('name')->get()->map(fn ($t) => [$t->name.' ('.$t->slug.')', $t->seasonLabel()])->all());
    }
}
