<?php

namespace App\Providers;

use App\Observers\AuditObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        // Every record that is created, changed or deleted goes to the audit log.
        foreach ([\App\Models\Permit::class, \App\Models\HealthCard::class, \App\Models\Inspection::class, \App\Models\SanitaryOrder::class,
            \App\Models\Establishment::class, \App\Models\Personnel::class, \App\Models\User::class, \App\Models\DocumentFormat::class] as $model) {
            $model::observe(AuditObserver::class);
        }

        RateLimiter::for('login', function (Request $request) {
            $key = Str::lower($request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($key)->response(function () {
                return response()->json(['message' => 'Too many login attempts. Try again shortly.'], 429);
            });
        });
    }
}
