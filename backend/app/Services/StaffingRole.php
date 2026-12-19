<?php

namespace App\Services;

class StaffingRole
{
    public const CARE_ROLE = 'ingrijitor';

    public const CARE_ROLES = ['infirmier', 'ingrijitor'];

    public static function eligibleCodes(string $roleCode, ?string $shiftCode = null): array
    {
        if (in_array($roleCode, self::CARE_ROLES, true)) {
            return self::CARE_ROLES;
        }

        $eligible = [$roleCode];
        if ($roleCode === 'asistent-medical' && $shiftCode !== null && $shiftCode !== 'weekday_morning') {
            $eligible[] = 'asistenta-sefa';
        }
        if (self::substituteRoleCode($roleCode) !== null) {
            $eligible[] = 'asistent-medical';
        }

        return array_values(array_unique($eligible));
    }

    public static function substituteRoleCode(string $roleCode): ?string
    {
        return in_array($roleCode, ['asistenta-sefa', 'registrator'], true) ? 'asistent-medical' : null;
    }

    public static function substituteQualification(string $roleCode): ?string
    {
        return match ($roleCode) {
            'asistenta-sefa' => 'head_nurse_substitute',
            'registrator' => 'registrar_substitute',
            default => null,
        };
    }

    /** @param array<int, array{employee_id: int, professional_role_code: string}> $employees */
    public static function designatedEmployeeId(string $roleCode, array $employees): ?int
    {
        $matches = array_values(array_filter($employees, fn (array $employee): bool => $employee['professional_role_code'] === $roleCode));

        return count($matches) === 1 ? (int) $matches[0]['employee_id'] : null;
    }

    public static function label(string $roleCode, string $roleName): string
    {
        return in_array($roleCode, self::CARE_ROLES, true) ? 'Infirmier/Îngrijitor' : $roleName;
    }
}
