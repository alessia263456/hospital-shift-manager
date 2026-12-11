<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProfessionalRoleSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('professional_roles')->upsert([
            ['code' => 'medic-sef', 'name' => 'Medic șef', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'asistenta-sefa', 'name' => 'Asistentă șefă', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'asistent-medical', 'name' => 'Asistent medical', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'ingrijitor', 'name' => 'Îngrijitor', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'brancardier', 'name' => 'Brancardier', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'registrator', 'name' => 'Registrator', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'infirmier', 'name' => 'Infirmier', 'created_at' => $now, 'updated_at' => $now],
        ], ['code'], ['name', 'updated_at']);
    }
}
