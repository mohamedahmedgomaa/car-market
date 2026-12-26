<?php

namespace App\Providers;

use App\Models\PassportClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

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
        Passport::useClientModel(PassportClient::class);

        // Per account, so visitors sharing one IP address don't lock each other out
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10)->by(
            $request->path() . '|' . mb_strtolower((string) $request->input('email')) . '|' . $request->ip()
        ));
    }
}
