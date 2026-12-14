<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PROFESSIONAL_ROLES = [
        ['code' => 'medic-sef', 'name' => 'Medic șef'],
        ['code' => 'asistenta-sefa', 'name' => 'Asistentă șefă'],
        ['code' => 'asistent-medical', 'name' => 'Asistent medical'],
        ['code' => 'ingrijitor', 'name' => 'Îngrijitor'],
        ['code' => 'brancardier', 'name' => 'Brancardier'],
        ['code' => 'registrator', 'name' => 'Registrator'],
        ['code' => 'infirmier', 'name' => 'Infirmier'],
    ];

    private const QUALIFICATIONS = [
        ['code' => 'head_nurse_substitute', 'name' => 'Înlocuitor asistentă șefă'],
        ['code' => 'registrar_substitute', 'name' => 'Înlocuitor registrator'],
    ];

    private const SHIFT_DEFINITIONS = [
        ['code' => 'weekday_morning', 'name' => 'Zi lucrătoare', 'day_class' => 'weekday', 'starts_local' => '07:00', 'ends_local' => '15:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false],
        ['code' => 'weekday_afternoon', 'name' => 'După-amiază lucrătoare', 'day_class' => 'weekday', 'starts_local' => '15:00', 'ends_local' => '23:00', 'ends_next_day' => false, 'shift_period' => 'afternoon', 'is_night' => false],
        ['code' => 'weekday_night', 'name' => 'Noapte lucrătoare', 'day_class' => 'weekday', 'starts_local' => '23:00', 'ends_local' => '07:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true],
        ['code' => 'weekend_morning', 'name' => 'Zi de weekend / sărbătoare', 'day_class' => 'weekend_holiday', 'starts_local' => '07:00', 'ends_local' => '19:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false],
        ['code' => 'weekend_night', 'name' => 'Noapte de weekend / sărbătoare', 'day_class' => 'weekend_holiday', 'starts_local' => '19:00', 'ends_local' => '07:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true],
    ];

    private const DEFAULT_COUNTS = [
        'weekday_morning' => ['asistent-medical' => 3, 'asistenta-sefa' => 1, 'ingrijitor' => 1, 'brancardier' => 1, 'registrator' => 1],
        'weekday_afternoon' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        'weekday_night' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        'weekend_morning' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        'weekend_night' => ['asistent-medical' => 1, 'ingrijitor' => 1],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $this->insertMissingCatalogue('professional_roles', self::PROFESSIONAL_ROLES, $now);
            $this->insertMissingCatalogue('qualifications', self::QUALIFICATIONS, $now);

            $roleIds = DB::table('professional_roles')->pluck('id', 'code');

            foreach (self::SHIFT_DEFINITIONS as $record) {
                DB::table('shift_definitions')->insertOrIgnore([
                    'code' => $record['code'],
                    'name' => $record['name'],
                    'created_by_user_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $definitionId = DB::table('shift_definitions')->where('code', $record['code'])->value('id');
                if (DB::table('shift_definition_versions')->where('shift_definition_id', $definitionId)->exists()) {
                    continue;
                }

                $versionId = DB::table('shift_definition_versions')->insertGetId([
                    'shift_definition_id' => $definitionId,
                    'version_number' => 1,
                    'effective_from' => '2000-01-01',
                    'day_class' => $record['day_class'],
                    'starts_local' => $record['starts_local'],
                    'ends_local' => $record['ends_local'],
                    'ends_next_day' => $record['ends_next_day'],
                    'shift_period' => $record['shift_period'],
                    'is_night' => $record['is_night'],
                    'created_by_user_id' => null,
                    'created_at' => $now,
                ]);

                foreach ($roleIds as $code => $roleId) {
                    DB::table('shift_staffing_requirements')->insert([
                        'shift_definition_version_id' => $versionId,
                        'professional_role_id' => $roleId,
                        'required_count' => self::DEFAULT_COUNTS[$record['code']][$code] ?? 0,
                        'designated_employee_id' => null,
                        'created_at' => $now,
                    ]);
                }
            }
        });
    }

    private function insertMissingCatalogue(string $table, array $records, mixed $now): void
    {
        foreach ($records as $record) {
            DB::table($table)->insertOrIgnore([
                ...$record,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Keep initialized reference data and any later customizations on rollback.
    }
};
