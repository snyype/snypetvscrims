<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Support\Redeem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Profile → Settings → Redeem a code. Answers JSON for the in-page form (so the badge appears instantly). */
class RedeemController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:60']]);
        $user = $request->user();

        try {
            $reward = Redeem::redeem($user, $data['code']);
        } catch (RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $e->getMessage()], 422)
                : back()->withInput()->with('error', $e->getMessage());
        }

        $badge = $reward['badge'];
        $message = "Unlocked the {$badge->name} badge!";
        Activity::log('badge', "{$user->name} redeemed a code: {$badge->name} badge.");

        return $request->expectsJson()
            ? response()->json([
                'ok' => true,
                'message' => $message,
                'type' => 'badge',
                'badge' => ['slug' => $badge->slug, 'name' => $badge->name, 'rarity' => $badge->rarityLabel(), 'color' => $badge->rarityColor()],
                'html' => view('partials.player-badge', ['badge' => $badge, 'new' => true])->render(),
                'icon' => view($badge->iconView(), ['size' => 140])->render(),
            ])
            : back()->with('status', $message);
    }
}
