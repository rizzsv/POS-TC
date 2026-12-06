<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\OwnerGuard;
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
        // Otorisasi per objek untuk User.
        Gate::policy(User::class, UserPolicy::class);

        // Menonaktifkan user wajib menjaga minimal satu Owner aktif per business.
        Gate::define('deactivate', function (User $actor, User $target): bool {
            $guard = app(OwnerGuard::class);

            return ! $guard->isActiveOwner($target)
                || $guard->countOtherActiveOwners($target) > 0;
        });
    }
}
