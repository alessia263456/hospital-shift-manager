<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Str;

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
        if (config('hashing.driver') !== 'argon2id' || ! in_array('argon2id', password_algos(), true)) {
            throw new RuntimeException('Argon2id password hashing is required and must be available in this PHP runtime.');
        }

        Gate::define('view-employee-directory', fn (User $user): bool => in_array(
            $user->application_role,
            ['head_nurse', 'head_doctor', 'admin'],
            true,
        ));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->input('email')));

            return Limit::perMinute(6)->by($email.'|'.$request->ip());
        });
    }
}
