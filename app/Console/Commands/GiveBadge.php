<?php

namespace App\Console\Commands;

use App\Models\Badge;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * php artisan badges:give snype-zeno snype           → one player (id, email or exact name)
 * php artisan badges:give snype-zeno 4 7 Mira        → several
 * php artisan badges:give snype-zeno --all-players   → everyone who has ever been on a team
 * php artisan badges:give snype-zeno Mira --revoke   → take it away
 */
class GiveBadge extends Command
{
    protected $signature = 'badges:give
        {badge : Badge slug}
        {users?* : User ids, emails or exact names}
        {--all-players : Everyone who has ever been on a team}
        {--revoke : Take the badge away instead}';

    protected $description = 'Give a badge to players directly (or take it away)';

    public function handle(): int
    {
        $badge = Badge::where('slug', $this->argument('badge'))->first();
        if (! $badge) {
            $this->error("No badge \"{$this->argument('badge')}\". Badges: ".Badge::pluck('slug')->join(', '));

            return self::FAILURE;
        }

        if ($this->option('all-players')) {
            $users = User::whereHas('teams')->get();
        } else {
            $keys = $this->argument('users');
            if (! $keys) {
                $this->error('Name at least one player, or pass --all-players.');

                return self::FAILURE;
            }
            $users = collect();
            foreach ($keys as $key) {
                $user = User::where('email', $key)->orWhere('name', $key)->when(ctype_digit($key), fn ($q) => $q->orWhere('id', $key))->first();
                $user ? $users->push($user) : $this->warn("No user matches \"{$key}\".");
            }
        }

        $changed = 0;
        foreach ($users as $user) {
            $has = $user->badges()->whereKey($badge->id)->exists();
            if ($this->option('revoke') && $has) {
                $user->badges()->detach($badge->id);
                $changed++;
            } elseif (! $this->option('revoke') && ! $has) {
                $user->badges()->attach($badge->id, ['source' => 'admin', 'awarded_at' => now()]); // unseen: revealed on their next page
                $changed++;
            }
        }

        $this->info(($this->option('revoke') ? 'Took' : 'Gave')." the {$badge->name} badge ".($this->option('revoke') ? 'from' : 'to')
            ." {$changed} ".($changed === 1 ? 'player' : 'players').($users->count() > $changed ? ' ('.($users->count() - $changed).' already '.($this->option('revoke') ? "didn't have it" : 'had it').')' : '').'.');

        return self::SUCCESS;
    }
}
