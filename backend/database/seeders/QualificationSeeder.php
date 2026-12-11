<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class QualificationSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('qualifications')->upsert([
            ['code' => 'head_nurse_substitute', 'name' => 'Înlocuitor asistentă șefă', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'registrar_substitute', 'name' => 'Înlocuitor registrator', 'created_at' => $now, 'updated_at' => $now],
        ], ['code'], ['name', 'updated_at']);
    }
}
