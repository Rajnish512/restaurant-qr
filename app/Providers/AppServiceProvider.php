<?php

namespace App\Providers;

use App\Models\DiningTable;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Limit guest orders per table rather than per IP address, because a
     * whole dining room on the restaurant Wi-Fi shares one public IP.
     */
    protected function configureRateLimiting(): void
    {
        $token = function (Request $request): string {
            $table = $request->route('table');

            return $table instanceof DiningTable ? $table->token : (string) $table;
        };

        RateLimiter::for('table-orders', fn (Request $request): array => [
            Limit::perMinute(6)->by('orders-table:'.$token($request)),
            Limit::perMinute(60)->by('orders-ip:'.$request->ip()),
        ]);

        // "Call waiter" and "Ask for the bill" taps, counted apart from orders.
        RateLimiter::for('table-requests', fn (Request $request): array => [
            Limit::perMinute(5)->by('requests-table:'.$token($request)),
            Limit::perMinute(30)->by('requests-ip:'.$request->ip()),
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // The public demo wipes and reseeds itself nightly, so it needs migrate:fresh.
        DB::prohibitDestructiveCommands(
            app()->isProduction() && ! config('restaurant.demo'),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
