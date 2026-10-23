<?php

namespace App\Providers;

use App\Models\Record;
use App\Models\User;
use App\Policies\V1\RecordPolicy;
use App\Policies\V1\UserPolicy;
use Illuminate\Support\Facades\Gate;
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
        Gate::policy(Record::class, RecordPolicy::class);
        // User models are protected by UserPolicy
        Gate::policy(User::class, UserPolicy::class);
    }
}
