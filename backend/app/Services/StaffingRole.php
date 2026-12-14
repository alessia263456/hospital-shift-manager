<?php

namespace App\Services;

class StaffingRole
{
    public const CARE_ROLE = 'ingrijitor';

    public const CARE_ROLES = ['infirmier', 'ingrijitor'];

    public static function eligibleCodes(string $roleCode): array
    {
        return in_array($roleCode, self::CARE_ROLES, true) ? self::CARE_ROLES : [$roleCode];
    }

    public static function label(string $roleCode, string $roleName): string
    {
        return in_array($roleCode, self::CARE_ROLES, true) ? 'Infirmier/Îngrijitor' : $roleName;
    }
}
