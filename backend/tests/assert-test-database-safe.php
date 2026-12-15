<?php

use App\Support\TestDatabaseSafetyGuard;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';

try {
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $identity = TestDatabaseSafetyGuard::assertSafe();
    fwrite(STDOUT, "Isolated test database identity verified: host={$identity['host']}, database={$identity['database']}, username={$identity['username']}.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "Test database preflight rejected the target: {$exception->getMessage()}\n");
    exit(1);
}
