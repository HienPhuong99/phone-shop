<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Services\CartService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // A signed link (guest order, email verification) shared through
        // Facebook, Zalo or an ad comes back with trackers the shop never
        // signed; they must not void it. The signed fields stay checked.
        ValidateSignature::except(['fbclid', 'gclid', 'zarsrc', '_gl', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content']);

        // A page past the end (an old link, or the last row of the last page
        // just deleted) goes to the last page that has rows, instead of an
        // empty list that reads as "nothing found". Keeps the query string.
        Builder::macro('paginateToLastPage', function (int $perPage) {
            $page = $this->paginate($perPage)->withQueryString();

            if ($page->isEmpty() && $page->currentPage() > 1) {
                throw new HttpResponseException(redirect()->to($page->url(max(1, $page->lastPage()))));
            }

            return $page;
        });

        // Search boxes: "%" and "_" are typed text, not LIKE wildcards
        // ("!" escapes the same way in MySQL and SQLite).
        Builder::macro('whereContains', function (string $column, string $text, string $boolean = 'and') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);

            return $this->whereRaw("{$column} LIKE ? ESCAPE '!'", ['%'.$escaped.'%'], $boolean);
        });

        // The reset link carries a token that logs into the account, so its
        // host comes from APP_URL — never from the request's Host or
        // X-Forwarded-Host, which a client can set (all proxies are trusted).
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ], false));

        View::composer('layouts.shop', function ($view) {
            $view->with('cartItemCount', app(CartService::class)->itemCount(request()));
            $view->with('announcement', Announcement::current()->latest('id')->first());
        });
    }
}
