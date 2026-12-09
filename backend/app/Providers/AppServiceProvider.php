<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use RuntimeException;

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
    }
}
