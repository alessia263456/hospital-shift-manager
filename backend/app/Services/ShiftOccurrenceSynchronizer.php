<?php

namespace App\Services;

use App\Models\ShiftDefinitionVersion;
use App\Models\ShiftOccurrence;

class ShiftOccurrenceSynchronizer
{
    public function synchronizeDrafts(ShiftDefinitionVersion $version): void
    {
        $occurrences = ShiftOccurrence::query()
            ->where('shift_definition_id', $version->shift_definition_id)
            ->whereDate('roster_date', '>=', $version->effective_from)
            ->where('status', 'draft')
            ->lockForUpdate()
            ->get();

        foreach ($occurrences as $occurrence) {
            $occurrence->shift_definition_version_id = $version->id;
            $occurrence->save();

            $existing = $occurrence->places()->with('requirement.professionalRole')->orderBy('id')->get()->groupBy(fn ($place): int => (int) $place->professional_role_id);
            foreach ($version->requirements()->orderBy('professional_role_id')->get() as $requirement) {
                $roleId = (int) $requirement->professional_role_id;
                $current = $existing->get($roleId, collect())->values();
                for ($number = 1; $number <= (int) $requirement->required_count; $number++) {
                    if ($current->has($number - 1)) {
                        $current[$number - 1]->shift_staffing_requirement_id = $requirement->id;
                        $current[$number - 1]->place_number = $number;
                        $current[$number - 1]->save();
                    } else {
                        $occurrence->places()->create([
                            'professional_role_id' => $roleId,
                            'place_number' => $number,
                            'shift_staffing_requirement_id' => $requirement->id,
                        ]);
                    }
                }
                $current->slice((int) $requirement->required_count)->each->delete();
            }
            foreach ($existing as $roleId => $places) {
                if (! $version->requirements()->where('professional_role_id', $roleId)->exists()) {
                    $places->each->delete();
                }
            }
        }
    }

    public function createPlaces(ShiftOccurrence $occurrence): void
    {
        foreach ($occurrence->version->requirements()->where('required_count', '>', 0)->get() as $requirement) {
            for ($number = 1; $number <= (int) $requirement->required_count; $number++) {
                $occurrence->places()->create([
                    'professional_role_id' => $requirement->professional_role_id,
                    'place_number' => $number,
                    'shift_staffing_requirement_id' => $requirement->id,
                ]);
            }
        }
    }
}
