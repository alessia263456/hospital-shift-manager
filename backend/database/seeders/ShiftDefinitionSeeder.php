<?php

namespace Database\Seeders;

use App\Models\ProfessionalRole;
use App\Models\ShiftDefinition;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ShiftDefinitionSeeder extends Seeder
{
    private const DEFINITIONS = [
        ['code' => 'weekday_morning', 'name' => 'Zi lucrătoare', 'day_class' => 'weekday', 'starts_local' => '07:00', 'ends_local' => '15:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false],
        ['code' => 'weekday_afternoon', 'name' => 'După-amiază lucrătoare', 'day_class' => 'weekday', 'starts_local' => '15:00', 'ends_local' => '23:00', 'ends_next_day' => false, 'shift_period' => 'afternoon', 'is_night' => false],
        ['code' => 'weekday_night', 'name' => 'Noapte lucrătoare', 'day_class' => 'weekday', 'starts_local' => '23:00', 'ends_local' => '07:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true],
        ['code' => 'weekend_morning', 'name' => 'Zi de weekend / sărbătoare', 'day_class' => 'weekend_holiday', 'starts_local' => '07:00', 'ends_local' => '19:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false],
        ['code' => 'weekend_night', 'name' => 'Noapte de weekend / sărbătoare', 'day_class' => 'weekend_holiday', 'starts_local' => '19:00', 'ends_local' => '07:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true],
    ];

    public function run(): void
    {
        $roles = ProfessionalRole::query()->pluck('id', 'code');
        $defaultCounts = [
            'weekday_morning' => ['asistent-medical' => 3, 'asistenta-sefa' => 1, 'ingrijitor' => 1, 'brancardier' => 1, 'registrator' => 1],
            'weekday_afternoon' => ['asistent-medical' => 1, 'ingrijitor' => 1],
            'weekday_night' => ['asistent-medical' => 1, 'ingrijitor' => 1],
            'weekend_morning' => ['asistent-medical' => 1, 'ingrijitor' => 1],
            'weekend_night' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        ];

        DB::transaction(function () use ($roles, $defaultCounts): void {
            foreach (self::DEFINITIONS as $record) {
                $definition = ShiftDefinition::query()->firstOrCreate(
                    ['code' => $record['code']],
                    ['name' => $record['name'], 'created_by_user_id' => null],
                );
                if ($definition->versions()->exists()) {
                    continue;
                }

                $version = $definition->versions()->create([
                    'version_number' => 1,
                    'effective_from' => '2000-01-01',
                    'day_class' => $record['day_class'],
                    'starts_local' => $record['starts_local'],
                    'ends_local' => $record['ends_local'],
                    'ends_next_day' => $record['ends_next_day'],
                    'shift_period' => $record['shift_period'],
                    'is_night' => $record['is_night'],
                    'created_by_user_id' => null,
                ]);

                foreach ($roles as $code => $roleId) {
                    $version->requirements()->create([
                        'professional_role_id' => $roleId,
                        'required_count' => $defaultCounts[$record['code']][$code] ?? 0,
                        'designated_employee_id' => null,
                    ]);
                }
            }
        });
    }
}
