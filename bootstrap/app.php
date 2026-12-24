<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UseRailwayClientIp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin' => EnsureUserIsAdmin::class]);
        // Before route-model binding: otherwise a customer gets 403 for an id
        // that exists and 404 for one that does not, and can map hidden
        // products, scheduled posts, orders and customers.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserIsAdmin::class);
        // Outermost, so pages refused early (413 too large, 503 maintenance) get the headers too.
        $middleware->prepend(SecurityHeaders::class);

        // Remembers the password hash in each session and signs the session
        // out once it no longer matches, so changing or resetting the
        // password ends every other login (a stolen cookie, a shared PC).
        $middleware->web(append: [AuthenticateSession::class]);

        // Railway (and most PaaS hosts) terminate TLS at the edge and
        // forward to the app over plain HTTP, adding X-Forwarded-* headers.
        // Without trusting the edge as a proxy, Laravel thinks every
        // request is http://, so asset()/@vite() URLs get generated as
        // http:// and browsers block them as mixed content on the https
        // page.
        // Only the headers Railway's edge overwrites: it passes a client's
        // X-Forwarded-Port through untouched, which would put a forged port
        // into generated links (e.g. in the email-changed notice). The port
        // then follows the forwarded scheme (443 for https).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO);
        // Must run before TrustProxies: see the class for why.
        $middleware->prepend(UseRailwayClientIp::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The 30-day guest order link ran out: point the customer at the
        // lookup form instead of a bare "forbidden".
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('orders.guest-show')) {
                return redirect()->route('orders.lookup')
                    ->with('error', 'Đường dẫn xem đơn đã hết hạn. Hãy tra cứu đơn bằng mã đơn và số điện thoại.');
            }
        });

        // The same form sent twice at once (two tabs, a retried request): both
        // pass the "unique" rule, then the database refuses the second. Show
        // what the rule would have said instead of an error page.
        $exceptions->map(function (UniqueConstraintViolationException $e) {
            foreach (['email', 'sku', 'code'] as $field) {
                if (request()->has($field) && (in_array($field, $e->columns, true) || str_ends_with((string) $e->index, "_{$field}_unique"))) {
                    $custom = "validation.custom.{$field}.unique";

                    return ValidationException::withMessages([
                        $field => trans()->has($custom) ? __($custom) : __('validation.unique', ['attribute' => __("validation.attributes.{$field}")]),
                    ]);
                }
            }

            return $e;
        });

        // The framework's own redirect back, minus array values: a text box
        // sent as email[]=a would come back through old('email') and crash
        // the form page. The real arrays are the post editor's FAQ rows and an
        // order's IMEI boxes, whose views check what they get back.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($e->response || $request->expectsJson()) {
                return null;
            }

            $input = Arr::except($request->input(), ['current_password', 'password', 'password_confirmation']);
            $errorBag = $request->input('_error_bag');

            return redirect($e->redirectTo ?? url()->previous())
                ->withInput(Arr::where($input, fn ($value, $key) => ! is_array($value) || in_array($key, ['faqs', 'imeis'], true)))
                ->withErrors($e->errors(), is_string($errorBag) ? $errorBag : $e->errorBag);
        });
    })->create();
