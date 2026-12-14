<?php

namespace App\Services;

class StaffingRuleResolver
{
    /**
     * Resolve recorded-state staffing changes without creating assignments or absence records.
     *
     * @param  array<string, array{required_count: int, qualification_codes?: array<int, string>}>  $requirements
     * @param  array{head_nurse_unavailable?: bool, registrar_unavailable?: bool, unassigned_designated_places?: array<string, int>, eligible_substitutes?: array<string, int>, brancardier_concediu_places?: int, unassigned_brancardier_places?: int}  $recordedState
     * @return array{requirements: array<string, array{required_count: int, qualification_codes?: array<int, string>}>, substitutions: array<string, array<string, mixed>>, shortages: array<string, int>}
     */
    public function resolve(array $requirements, array $recordedState): array
    {
        $resolved = $requirements;
        $substitutions = [];
        $shortages = [];

        foreach ([
            'asistenta-sefa' => ['unavailable' => 'head_nurse_unavailable', 'qualification' => 'head_nurse_substitute'],
            'registrator' => ['unavailable' => 'registrar_unavailable', 'qualification' => 'registrar_substitute'],
        ] as $role => $rule) {
            $count = (int) ($requirements[$role]['required_count'] ?? 0);
            if ($count === 0) {
                continue;
            }
            $unavailable = (bool) ($recordedState[$rule['unavailable']] ?? false);
            if (! $unavailable) {
                $unassigned = min($count, max(0, (int) ($recordedState['unassigned_designated_places'][$role] ?? 0)));
                if ($unassigned > 0) {
                    $shortages[$role] = $unassigned;
                }

                continue;
            }
            $eligible = (int) ($recordedState['eligible_substitutes'][$rule['qualification']] ?? 0);
            $substitutions[$role] = ['required_qualification' => $rule['qualification'], 'eligible_count' => $eligible];
            if ($eligible < $count) {
                $shortages[$role] = $count - $eligible;
            }
        }

        $configuredBrancardiers = (int) ($requirements['brancardier']['required_count'] ?? 0);
        $unassigned = min($configuredBrancardiers, max(0, (int) ($recordedState['unassigned_brancardier_places'] ?? 0)));
        if ($unassigned > 0) {
            $shortages['brancardier'] = $unassigned;
        }

        $affected = min($configuredBrancardiers - $unassigned, max(0, (int) ($recordedState['brancardier_concediu_places'] ?? 0)));
        if ($affected > 0) {
            $resolved['brancardier']['required_count'] = $configuredBrancardiers - $affected;
            $careRole = array_key_exists('ingrijitor', $requirements) && ! array_key_exists('infirmier', $requirements) ? StaffingRole::CARE_ROLE : 'infirmier';
            $resolved[$careRole]['required_count'] = (int) ($requirements[$careRole]['required_count'] ?? 0) + $affected;
        }

        return ['requirements' => $resolved, 'substitutions' => $substitutions, 'shortages' => $shortages];
    }
}
