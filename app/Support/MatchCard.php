<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Support\Facades\File;

/**
 * The 1200×630 preview image for a match link (Discord, WhatsApp, X, … embeds):
 * team names in team colours, the score, status and maps, on the homepage banner, in our fonts.
 * Cached on disk per game state, so it's only drawn again when something changes.
 */
class MatchCard
{
    public const W = 1200;
    public const H = 630;

    /** Changes whenever anything on the card would change (used in the image URL so embeds refresh). */
    public static function version(Game $game): string
    {
        $game->loadMissing(['teamA', 'teamB', 'gameTitle', 'vetoes.map']);

        return substr(md5(implode('|', [
            $game->updated_at?->getTimestamp(), $game->status, $game->title, $game->best_of,
            $game->teamA?->name, $game->teamA?->color, $game->teamB?->name, $game->teamB?->color,
            $game->scheduled_at?->getTimestamp(), Site::get('home.banner'), Site::get('layout.brand_name'), 6,
        ])), 0, 12);
    }

    /** Path to the PNG, drawing it first if needed. */
    public static function path(Game $game): string
    {
        $dir = storage_path('app/match-cards');
        $file = "{$dir}/game-{$game->id}-".self::version($game).'.png';

        if (! is_file($file)) {
            File::ensureDirectoryExists($dir);
            foreach (glob("{$dir}/game-{$game->id}-*.png") ?: [] as $old) {
                @unlink($old); // older versions of this card
            }
            imagepng(self::draw($game), $file, 6);
        }

        return $file;
    }

    /** One line for embeds and the share text: "Reds 2 – 5 Blues · Live · CS2 · BO1". */
    public static function summary(Game $game): string
    {
        $game->loadMissing(['teamA', 'teamB', 'gameTitle', 'winner']);
        $wins = $game->mapWins();
        $score = $game->status === 'setup' && ! $game->vetoes()->exists()
            ? "{$game->teamA->name} vs {$game->teamB->name}"
            : "{$game->teamA->name} {$wins[$game->team_a_id]} – {$wins[$game->team_b_id]} {$game->teamB->name}";

        return collect([
            $score,
            self::statusText($game),
            $game->gameTitle?->name,
            'BO'.$game->best_of,
        ])->filter()->join(' · ');
    }

    public static function statusText(Game $game): string
    {
        return match (true) {
            $game->status === 'finished' && $game->winner => "{$game->winner->name} won",
            $game->status === 'live' => 'Live now',
            $game->status === 'veto' => 'Map veto in progress',
            $game->scheduled_at !== null => 'Starts '.$game->scheduled_at->format('D, M j · g:i A').' '.self::zone($game->scheduled_at),
            default => 'Coming up',
        };
    }

    /** @return \GdImage */
    private static function draw(Game $game)
    {
        $game->loadMissing(['teamA', 'teamB', 'gameTitle', 'winner', 'vetoes.map']);
        $anton = resource_path('fonts/Anton-Regular.ttf');
        $inter = resource_path('fonts/Inter.ttf');

        $im = imagecreatetruecolor(self::W, self::H);
        imagealphablending($im, true);
        imagesavealpha($im, false);

        // Background: the homepage banner, cropped to fill, then darkened so text stays readable.
        imagefilledrectangle($im, 0, 0, self::W, self::H, imagecolorallocate($im, 14, 8, 30));
        if ($bg = self::loadImage(public_path(Site::get('home.banner') ?: 'images/discord-scrims-games.webp'))) {
            $bw = imagesx($bg);
            $bh = imagesy($bg);
            $scale = max(self::W / $bw, self::H / $bh);
            $cw = (int) (self::W / $scale);
            $ch = (int) (self::H / $scale);
            // Blur it (shrink, then scale back up) so the banner's own text doesn't fight the score.
            $small = imagecreatetruecolor((int) (self::W / 4), (int) (self::H / 4));
            imagecopyresampled($small, $bg, 0, 0, (int) (($bw - $cw) / 2), (int) (($bh - $ch) / 2), imagesx($small), imagesy($small), $cw, $ch);
            for ($i = 0; $i < 12; $i++) {
                imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
            }
            imagecopyresampled($im, $small, 0, 0, 0, 0, self::W, self::H, imagesx($small), imagesy($small));
        }
        for ($y = 0; $y < self::H; $y++) { // dark, slightly purple wash, stronger in the middle
            $a = (int) (127 - 127 * (0.55 + 0.25 * sin(M_PI * $y / self::H)));
            imageline($im, 0, $y, self::W, $y, imagecolorallocatealpha($im, 12, 6, 26, max(0, min(127, $a))));
        }

        $white = imagecolorallocate($im, 255, 247, 236);
        $muted = imagecolorallocate($im, 201, 184, 230);
        $ca = self::color($im, $game->teamA->color);
        $cb = self::color($im, $game->teamB->color);

        // Team-colour bars top and bottom.
        imagefilledrectangle($im, 0, 0, (int) (self::W / 2), 9, $ca);
        imagefilledrectangle($im, (int) (self::W / 2), 0, self::W, 9, $cb);
        imagefilledrectangle($im, 0, self::H - 9, (int) (self::W / 2), self::H, $ca);
        imagefilledrectangle($im, (int) (self::W / 2), self::H - 9, self::W, self::H, $cb);

        // Top line: brand · game · format
        $top = mb_strtoupper(collect([Site::get('layout.brand_name'), $game->gameTitle?->name, 'BO'.$game->best_of])->filter()->join('  ·  '));
        self::text($im, 22, $inter, $top, 60, 78, $muted);

        // Game title
        self::text($im, self::fit(mb_strtoupper($game->title), $anton, 46, 1080), $anton, mb_strtoupper($game->title), 60, 150, $white);

        // Score row: TEAM A   2 : 5   TEAM B
        $wins = $game->mapWins();
        $hasScore = ! ($game->status === 'setup' && $game->vetoes->isEmpty());
        $mid = $hasScore ? "{$wins[$game->team_a_id]} : {$wins[$game->team_b_id]}" : 'VS';
        $midSize = $hasScore ? 120 : 84;
        $midW = self::width($mid, $anton, $midSize);
        $nameW = (self::W - 120 - $midW - 80) / 2;
        $nameA = mb_strtoupper($game->teamA->name);
        $nameB = mb_strtoupper($game->teamB->name);
        // Each name as big as it fits (a long name doesn't shrink the other one).
        $sizeA = self::fit($nameA, $anton, 78, $nameW);
        $sizeB = self::fit($nameB, $anton, 78, $nameW);
        // …but keep them looking like a pair: the bigger one at most ~1/3 bigger than the other.
        $sizeA = min($sizeA, $sizeB * 1.35);
        $sizeB = min($sizeB, $sizeA * 1.35);
        $rowY = 360;

        $aW = self::width($nameA, $anton, $sizeA);
        self::text($im, $sizeA, $anton, $nameA, (int) (60 + $nameW - $aW), $rowY, $ca, shadow: true);
        self::text($im, $midSize, $anton, $mid, (int) ((self::W - $midW) / 2), $rowY + ($hasScore ? 18 : 0), $white, shadow: true);
        self::text($im, $sizeB, $anton, $nameB, (int) (self::W - 60 - $nameW), $rowY, $cb, shadow: true);

        // Status pill
        $status = mb_strtoupper(self::statusText($game));
        $live = $game->status === 'live';
        $done = $game->status === 'finished';
        // Solid colours: a see-through pill would show darker patches where its rounded ends overlap.
        $pill = $live ? imagecolorallocate($im, 255, 46, 136) : ($done ? imagecolorallocate($im, 30, 70, 20) : imagecolorallocate($im, 58, 40, 92));
        $pw = self::width($status, $inter, 22) + 44;
        $px = (int) ((self::W - $pw) / 2);
        self::roundRect($im, $px, 430, $px + $pw, 478, 24, $pill);
        self::text($im, 22, $inter, $status, $px + 22, 463, $done ? imagecolorallocate($im, 201, 255, 179) : $white);

        // Maps played (with rounds)
        $maps = $game->vetoes->filter->isPlayed()->map(fn ($m) => $m->map?->name.($m->team_a_rounds !== null ? " {$m->team_a_rounds}–{$m->team_b_rounds}" : ''))->filter()->join('   ·   ');
        if ($maps !== '') {
            $mw = self::width($maps, $inter, 22);
            self::text($im, 22, $inter, $maps, (int) ((self::W - $mw) / 2), 530, $muted);
        }

        // Site address bottom right
        $host = preg_replace('/^www\./', '', (string) parse_url(config('app.url'), PHP_URL_HOST));
        if ($host) {
            self::text($im, 18, $inter, $host, (int) (self::W - 60 - self::width($host, $inter, 18)), self::H - 34, $muted);
        }

        return $im;
    }

    /** "NPT"-style zone name, or "GMT+5:45" where PHP has no short name. */
    private static function zone(\DateTimeInterface $at): string
    {
        $abbr = $at->format('T');
        if (! preg_match('/^[+-]\d{2,4}$/', $abbr)) {
            return $abbr;
        }
        $offset = $at->getOffset();
        $h = intdiv(abs($offset), 3600);
        $m = intdiv(abs($offset) % 3600, 60);

        return 'GMT'.($offset < 0 ? '-' : '+').$h.($m ? ':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }

    private static function loadImage(string $path)
    {
        if (! is_file($path)) {
            return null;
        }

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'webp' => @imagecreatefromwebp($path) ?: null,
            'png' => @imagecreatefrompng($path) ?: null,
            'jpg', 'jpeg' => @imagecreatefromjpeg($path) ?: null,
            default => null,
        };
    }

    private static function color($im, ?string $hex): int
    {
        $hex = ltrim((string) $hex, '#');
        if (! preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            $hex = 'ff2e88';
        }

        return imagecolorallocate($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private static function width(string $text, string $font, float $size): float
    {
        $box = imagettfbbox($size, 0, $font, $text);

        return abs($box[2] - $box[0]);
    }

    /** Largest size (≤ $max) at which $text fits in $maxWidth. */
    private static function fit(string $text, string $font, float $max, float $maxWidth): float
    {
        $size = $max;
        while ($size > 18 && self::width($text, $font, $size) > $maxWidth) {
            $size -= 2;
        }

        return $size;
    }

    private static function text($im, float $size, string $font, string $text, int $x, int $y, int $color, bool $shadow = false): void
    {
        if ($shadow) {
            imagettftext($im, $size, 0, $x + 3, $y + 4, imagecolorallocatealpha($im, 0, 0, 0, 60), $font, $text);
        }
        imagettftext($im, $size, 0, $x, $y, $color, $font, $text);
    }

    private static function roundRect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
        }
    }
}
