<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Services\CartService;
use Illuminate\Auth\Notifications\ResetPassword;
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
