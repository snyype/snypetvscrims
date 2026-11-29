<?php

namespace App\Console\Commands;

use App\Models\Badge;
use App\Support\Redeem;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * php artisan badges:code                         → one single-use code for the SnYpe / Zeno badge
 * php artisan badges:code snype-zeno --count=20   → twenty codes
 * php artisan badges:code snype-zeno --uses=50 --expires=2026-12-31 --note="Discord giveaway"
 */
class BadgeCodes extends Command
{
    protected $signature = 'badges:code
        {badge=snype-zeno : Badge slug}
        {--count=1 : How many codes}
        {--uses=1 : How many players can redeem each code}
        {--expires= : Last day the code works (YYYY-MM-DD)}
        {--note= : Who or what the codes are for}';

    protected $description = 'Make redeem codes (bdg-k-…) for a badge';

    public function handle(): int
    {
        $badge = Badge::where('slug', $this->argument('badge'))->first();
        if (! $badge) {
            $this->error("No badge \"{$this->argument('badge')}\". Badges: ".Badge::pluck('slug')->join(', '));

            return self::FAILURE;
        }

        $count = (int) $this->option('count');
        if ($count < 1 || $count > 500) {
            $this->error('--count must be 1 to 500.');

            return self::FAILURE;
        }

        $expires = null;
        if ($this->option('expires')) {
            try {
                $expires = Carbon::createFromFormat('Y-m-d', $this->option('expires'))->endOfDay();
            } catch (\Throwable) {
                $this->error('--expires must look like 2026-12-31.');

                return self::FAILURE;
            }
        }

        $codes = Redeem::makeBadgeCodes($badge, $count, (int) $this->option('uses'), $expires, $this->option('note'));

        $this->info("{$count} ".($count === 1 ? 'code' : 'codes')." for the {$badge->name} badge"
            .((int) $this->option('uses') > 1 ? ', each usable '.(int) $this->option('uses').' times' : ', single use')
            .($expires ? ', until '.$expires->format('M j, Y') : '').':');
        foreach ($codes as $code) {
            $this->line($code);
        }

        return self::SUCCESS;
    }
}
