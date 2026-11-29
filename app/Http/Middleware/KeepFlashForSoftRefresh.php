<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Background requests must not use up a one-time flash message ("Teams saved…") that belongs to an
 * action the user just took: the action's own page would then show no message.
 *
 * Background = the in-place page refresh on mod/admin pages (soft-forms.js sends X-Soft-Refresh)
 * and the JSON polls of live pages (game page, lobby). Their flash data is kept for the next request;
 * the soft refresh ignores flash messages itself, and the JSON polls don't render them.
 */
class KeepFlashForSoftRefresh
{
    public function handle(Request $request, Closure $next): Response
    {
        $background = $request->isMethod('GET') && ($request->headers->has('X-Soft-Refresh') || $request->expectsJson());

        if ($background && $request->hasSession()) {
            $request->session()->reflash();
        }

        return $next($request);
    }
}
