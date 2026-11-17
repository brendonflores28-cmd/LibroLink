<?php

namespace App\Providers;

use App\Models\Record;
use App\Models\Setting;
use App\Models\User;
use App\Policies\V1\RecordPolicy;
use App\Policies\V1\SettingPolicy;
use App\Policies\V1\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        // Record models are protected by RecordPolicy
        // 120 requests per minute per signed-in user (or per IP for guests)
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));

        // Login and register: 5 tries per minute per e-mail and IP, 20 per IP (brute force protection)
        RateLimiter::for('auth', fn (Request $r) => [
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(20)->by($r->ip()),
        ]);

        // PDF uploads are expensive (OCR and embeddings)
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));

        Gate::policy(Record::class, RecordPolicy::class);
        // User models are protected by UserPolicy
        Gate::policy(User::class, UserPolicy::class);
        // Settings are protected by SettingPolicy
        Gate::policy(Setting::class, SettingPolicy::class);
    }
}
