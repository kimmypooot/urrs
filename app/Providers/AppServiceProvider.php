<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // One gate per permission, so routes read `can:or.issue`.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->role->can($permission));
        }
    }
}
