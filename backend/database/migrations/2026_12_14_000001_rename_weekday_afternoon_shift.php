<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('shift_definitions')
            ->where('code', 'weekday_afternoon')
            ->update(['name' => 'După-amiază lucrătoare']);
    }

    public function down(): void
    {
        DB::table('shift_definitions')
            ->where('code', 'weekday_afternoon')
            ->where('name', 'După-amiază lucrătoare')
            ->update(['name' => 'Seară lucrătoare']);
    }
};
