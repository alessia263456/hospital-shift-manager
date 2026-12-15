<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class TestDatabaseSafetyGuard
{
    /** @return array{host: string, database: string, username: string} */
    public static function assertSafe(): array
    {
        $host = config('database.connections.pgsql.host');
        $allowedHost = $host === 'postgres-test' || ($host === '127.0.0.1' && getenv('GITHUB_ACTIONS') === 'true');
        if (! app()->environment('testing')
            || config('database.default') !== 'pgsql'
            || ! $allowedHost
            || config('database.connections.pgsql.database') !== 'shift_manager_test'
            || config('database.connections.pgsql.username') !== 'shift_manager_test'
            || config('database.connections.pgsql.url')) {
            throw new RuntimeException('Unsafe test database configuration; no test database operation was started.');
        }

        try {
            $identity = DB::connection()->selectOne('SELECT current_database() AS database_name, current_user AS role_name');
        } catch (Throwable $exception) {
            throw new RuntimeException('Test database identity could not be verified; no test database operation was started.', 0, $exception);
        }

        if ($identity?->database_name !== 'shift_manager_test' || $identity?->role_name !== 'shift_manager_test') {
            throw new RuntimeException('Unsafe PostgreSQL identity; no test database operation was started.');
        }

        return ['host' => $host, 'database' => $identity->database_name, 'username' => $identity->role_name];
    }
}
