<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side hardening for every page: no framing by other sites (the
 * checkout and admin forms can't be overlaid for clickjacking), no MIME
 * sniffing of uploaded files, no full URLs leaked in Referer to other
 * sites, and HTTPS-only once a visitor has reached the site over HTTPS.
 */
class SecurityHeaders
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // PHP adds this itself (expose_php); it only tells attackers the version.
        header_remove('X-Powered-By');

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        // Only rules that cannot break the page: scripts/styles stay as they are
        // (Alpine and inline JSON-LD need them), and form-action is left out
        // because checkout redirects the form to VNPay.
        $response->headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");

        // A signed-in page (orders, addresses, profile), a guest order or VNPay result, or a
        // password-reset page (token in it) must not be kept by the browser: on a
        // shared phone, Back after logout would show it again.
        if ($request->user() || $request->routeIs('orders.guest-show', 'vnpay.return', 'password.reset')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
