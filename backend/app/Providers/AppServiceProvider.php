<?php

namespace App\Providers;

use App\Contracts\AssignmentNotifier;
use App\Services\AssignmentNotifierResolver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // El canal se resuelve en cada petición/job desde ASSIGNMENT_CHANNEL.
        $this->app->bind(
            AssignmentNotifier::class,
            fn ($app): AssignmentNotifier => $app->make(AssignmentNotifierResolver::class)->resolve()
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
