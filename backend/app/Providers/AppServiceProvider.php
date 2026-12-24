<?php

namespace App\Providers;

use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\HolidayClosureCalendarClassificationProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CalendarClassificationProvider::class, HolidayClosureCalendarClassificationProvider::class);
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

        RateLimiter::for('attendance', fn (Request $request): Limit => Limit::perMinute(12)
            ->by('attendance|'.($request->user()?->id ?? $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->json(['message' => 'Ați încercat prea des. Reîncercați peste un minut.'], 429, $headers)));
    }
}
