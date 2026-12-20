<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // The initializer is idempotent and preserves existing custom records.
        // Re-run it for upgraded databases where some required references are absent.
        $initializer = require __DIR__.'/2026_12_14_000002_initialize_required_reference_data.php';
        $initializer->up();
    }

    public function down(): void
    {
        // Keep initialized references and any later customizations on rollback.
    }
};
