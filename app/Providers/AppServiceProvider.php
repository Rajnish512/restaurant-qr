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
        RateLimiter::for('table-orders', function (Request $request): array {
            $table = $request->route('table');
            $token = $table instanceof DiningTable ? $table->token : (string) $table;

            return [
                Limit::perMinute(6)->by('table:'.$token),
                Limit::perMinute(60)->by('ip:'.$request->ip()),
            ];
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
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
