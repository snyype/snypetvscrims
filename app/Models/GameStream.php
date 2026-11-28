<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A place a hosted game is streamed. Only YouTube, Kick, TikTok and Twitch links are accepted. */
class GameStream extends Model
{
    /** Platforms a stream link may point to. */
    public const PLATFORMS = [
        'youtube' => 'YouTube',
        'kick' => 'Kick',
        'tiktok' => 'TikTok',
        'twitch' => 'Twitch',
    ];

    /** Exact hosts per platform ("www." and "m." are stripped first). Anything else is refused. */
    private const HOSTS = [
        'youtube' => ['youtube.com', 'youtu.be'],
        'kick' => ['kick.com'],
        'tiktok' => ['tiktok.com'], // only https://www.tiktok.com/@user/live (see TIKTOK_LIVE)
        'twitch' => ['twitch.tv'],
    ];

    /** TikTok: only a LIVE page, "@username/live" (usernames: letters, numbers, "_" and ".", up to 24). */
    private const TIKTOK_LIVE = '#^@([A-Za-z0-9_.]{2,24})/live$#';

    protected $fillable = ['game_id', 'platform', 'url', 'label'];

    protected $touches = ['game'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * The platform of a link, or null if it isn't a YouTube / Kick / TikTok / Twitch channel or video.
     * Matches the exact host, so "kick.com.evil.site" or "kick.com@evil.site" don't pass.
     */
    public static function detectPlatform(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = preg_replace('/^(www\.|m\.)/', '', strtolower($parts['host'] ?? ''));
        $path = trim($parts['path'] ?? '', '/');

        foreach (self::HOSTS as $platform => $hosts) {
            if (in_array($host, $hosts, true)) {
                if ($platform === 'tiktok') {
                    return preg_match(self::TIKTOK_LIVE, $path) ? 'tiktok' : null;
                }
                // Needs a channel or video, not just the site's homepage.
                return $path !== '' || ($platform === 'youtube' && str_contains($parts['query'] ?? '', 'v=')) ? $platform : null;
            }
        }

        return null;
    }

    /** The link as it's saved: TikTok lives become "https://www.tiktok.com/@user/live" (no tracking query). */
    public static function normalize(string $url): string
    {
        $url = trim($url);
        if (self::detectPlatform($url) === 'tiktok') {
            preg_match(self::TIKTOK_LIVE, trim((string) parse_url($url, PHP_URL_PATH), '/'), $m);

            return "https://www.tiktok.com/@{$m[1]}/live";
        }

        return $url;
    }

    /** Shown on the site only if the link itself still passes the rules (e.g. old non-live TikTok links don't). */
    public function isSupported(): bool
    {
        return isset(self::PLATFORMS[$this->platform]) && self::detectPlatform((string) $this->url) === $this->platform;
    }

    public function platformName(): string
    {
        return self::PLATFORMS[$this->platform] ?? 'Stream';
    }

    /** Button text: custom label, else the platform name. */
    public function displayName(): string
    {
        return $this->label ?: $this->platformName();
    }

    /** "kick.com/mercylesscs"-style short URL (YouTube: just the host). */
    public function shortUrl(): string
    {
        $host = preg_replace('/^www\./', '', (string) parse_url($this->url, PHP_URL_HOST));
        $path = rtrim((string) parse_url($this->url, PHP_URL_PATH), '/');

        return $host.($this->platform === 'youtube' ? '' : $path);
    }

    /** "@channel" / "/channel" handle shown under the button on the homepage. */
    public function handle(): string
    {
        $path = trim((string) parse_url($this->url, PHP_URL_PATH), '/');
        $first = explode('/', $path)[0] ?? '';

        return match ($this->platform) {
            'youtube' => str_starts_with($first, '@') ? $first : 'YouTube',
            'tiktok' => str_starts_with($first, '@') ? $first : 'TikTok',
            default => $first !== '' ? $first : $this->platformName(),
        };
    }
}
