<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Railway's edge sends "X-Forwarded-For: <client>, <edge hop>" and puts the
 * client alone in X-Real-IP, overwriting whatever the client sent in either.
 * With trustProxies('*') Laravel takes the edge hop as request()->ip(), so
 * every visitor shared one throttle bucket and anyone could lock an account
 * out of login. Runs before TrustProxies and hands it the real client only.
 */
class UseRailwayClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $realIp = $request->headers->get('X-Real-IP');

        if ($request->headers->has('X-Railway-Edge') && filter_var($realIp, FILTER_VALIDATE_IP)) {
            $request->headers->set('X-Forwarded-For', $realIp);
        }

        return $next($request);
    }
}
