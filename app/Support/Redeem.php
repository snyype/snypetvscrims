<?php

namespace App\Support;

use App\Models\Badge;
use App\Models\RedeemCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Redeem codes: making them and cashing them in.
 *
 * A code is a type prefix + 12 random characters (a–z, 0–9), e.g. bdg-k-7f3k9x2m4q8w for a badge.
 * Codes are case-insensitive and unique. To add a new kind of reward later: give it a prefix in
 * PREFIXES and a branch in apply().
 */
class Redeem
{
    public const PREFIXES = ['badge' => 'bdg-k-'];

    public const LENGTH = 12;

    private const ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';

    /** "  BDG-K-ABC…  " → "bdg-k-abc…" */
    public static function normalize(string $input): string
    {
        return strtolower(preg_replace('/\s+/', '', $input));
    }

    /** Does this look like a code at all? (Any known prefix + 12 characters.) */
    public static function looksValid(string $code): bool
    {
        foreach (self::PREFIXES as $prefix) {
            if (preg_match('/^'.preg_quote($prefix, '/').'[a-z0-9]{'.self::LENGTH.'}$/', $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Make $count new badge codes.
     *
     * @return list<string>
     */
    public static function makeBadgeCodes(Badge $badge, int $count = 1, int $maxUses = 1, ?\DateTimeInterface $expires = null, ?string $note = null): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $code = self::uniqueCode(self::PREFIXES['badge']);
            RedeemCode::create([
                'code' => $code, 'type' => 'badge', 'badge_id' => $badge->id,
                'max_uses' => max(1, $maxUses), 'expires_at' => $expires, 'note' => $note,
            ]);
            $codes[] = $code;
        }

        return $codes;
    }

    private static function uniqueCode(string $prefix): string
    {
        do {
            $random = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $random .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = $prefix.$random;
        } while (RedeemCode::where('code', $code)->exists());

        return $code;
    }

    /**
     * Cash a code in for this user. Returns what they got; throws with a message fit to show them.
     *
     * @return array{type:string, badge?:Badge}
     */
    public static function redeem(User $user, string $input): array
    {
        $code = self::normalize($input);

        if (! self::looksValid($code)) {
            throw new RuntimeException("That doesn't look like a code. Badge codes look like bdg-k- followed by 12 letters and numbers.");
        }

        return DB::transaction(function () use ($user, $code) {
            $row = RedeemCode::where('code', $code)->lockForUpdate()->first();

            if (! $row) {
                throw new RuntimeException('That code doesn\'t exist. Check for typos.');
            }
            if ($row->expired()) {
                throw new RuntimeException('That code has expired.');
            }
            if ($row->redeemers()->whereKey($user->id)->exists()) {
                throw new RuntimeException('You\'ve already redeemed that code.');
            }
            if ($row->usedUp()) {
                throw new RuntimeException('That code has already been used.');
            }

            $reward = self::apply($row, $user);

            $row->redeemers()->attach($user->id, ['redeemed_at' => now()]);
            $row->increment('uses');

            return $reward;
        });
    }

    /** Hand out what the code gives. */
    private static function apply(RedeemCode $row, User $user): array
    {
        return match ($row->type) {
            'badge' => self::giveBadge($row, $user),
            default => throw new RuntimeException('That code can\'t be redeemed yet.'),
        };
    }

    private static function giveBadge(RedeemCode $row, User $user): array
    {
        $badge = $row->badge ?? throw new RuntimeException('That code\'s badge no longer exists.');

        if ($user->badges()->whereKey($badge->id)->exists()) {
            throw new RuntimeException("You already have the {$badge->name} badge.");
        }

        $user->badges()->attach($badge->id, ['source' => 'code', 'awarded_at' => now(), 'seen_at' => now()]); // revealed right there on the page

        return ['type' => 'badge', 'badge' => $badge];
    }
}
