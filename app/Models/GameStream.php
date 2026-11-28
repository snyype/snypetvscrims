<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A place a hosted game is streamed (YouTube, Kick, Twitch, …). */
class GameStream extends Model
{
    public const PLATFORMS = [
        'youtube' => 'YouTube',
        'kick' => 'Kick',
        'twitch' => 'Twitch',
        'other' => 'Stream',
    ];

    protected $fillable = ['game_id', 'platform', 'url', 'label'];

    protected $touches = ['game'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public static function detectPlatform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^(www\.|m\.)/', '', $host);

        return match (true) {
            in_array($host, ['youtube.com', 'youtu.be', 'music.youtube.com'], true) => 'youtube',
            $host === 'kick.com' => 'kick',
            in_array($host, ['twitch.tv', 'go.twitch.tv'], true) => 'twitch',
            default => 'other',
        };
    }

    public function platformName(): string
    {
        return self::PLATFORMS[$this->platform] ?? 'Stream';
    }

    /** Button text: custom label, else "kick.com/mercylesscs"-style short URL for Kick/Twitch, else platform name. */
    public function displayName(): string
    {
        if ($this->label) {
            return $this->label;
        }

        return $this->platformName();
    }

    public function shortUrl(): string
    {
        $host = preg_replace('/^www\./', '', (string) parse_url($this->url, PHP_URL_HOST));
        $path = rtrim((string) parse_url($this->url, PHP_URL_PATH), '/');

        return $host.($this->platform === 'youtube' ? '' : $path);
    }
}
