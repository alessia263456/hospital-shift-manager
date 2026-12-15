<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, "Migration initialization check failed: {$exception->getMessage()}\n");
    exit(1);
});

if (app()->environment() !== 'testing'
    || config('database.default') !== 'pgsql'
    || env('MIGRATION_CYCLE_DISPOSABLE') !== '1'
    || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
    fwrite(STDERR, "Migration initialization check requires its guarded disposable PostgreSQL test database.\n");
    exit(2);
}

$fail = static function (string $message): never {
    throw new RuntimeException($message);
};

$expect = static function (bool $condition, string $message) use ($fail): void {
    if (! $condition) {
        $fail($message);
    }
};

$phase = $argv[1] ?? '';
$codes = ['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'];
$expectedRoles = ['asistent-medical', 'asistenta-sefa', 'brancardier', 'infirmier', 'ingrijitor', 'medic-sef', 'registrator'];
$expectedQualifications = ['head_nurse_substitute', 'registrar_substitute'];

if ($phase === 'clear-before-reset') {
    foreach ([
        'shift_occurrence_places',
        'shift_occurrences',
        'shift_staffing_requirement_qualifications',
        'shift_staffing_requirements',
        'shift_definition_versions',
        'shift_definitions',
        'hospital_closure_periods',
        'legal_holidays',
        'holiday_calendar_years',
        'employee_contracts',
        'employee_qualifications',
        'employees',
        'qualifications',
        'professional_roles',
        'sessions',
        'password_reset_tokens',
        'users',
    ] as $table) {
        if (Schema::hasTable($table)) {
            DB::table($table)->delete();
        }
    }

    fwrite(STDOUT, "Cleared data from the guarded disposable migration database.\n");
    exit(0);
}

if ($phase === 'prepare-upgrade') {
    foreach (['users', 'employees', 'employee_qualifications', 'shift_occurrences', 'shift_occurrence_places', 'hospital_closure_periods'] as $table) {
        $expect(! DB::table($table)->exists(), "Refusing to alter non-empty disposable table {$table}.");
    }

    DB::transaction(function (): void {
        DB::table('shift_staffing_requirement_qualifications')->delete();
        DB::table('shift_staffing_requirements')->delete();
        DB::table('shift_definition_versions')->delete();
        DB::table('shift_definitions')->delete();
        DB::table('qualifications')->delete();
        DB::table('professional_roles')->delete();

        $now = now();
        $roleId = DB::table('professional_roles')->insertGetId([
            'code' => 'asistent-medical',
            'name' => 'Custom existing role',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('qualifications')->insert([
            'code' => 'head_nurse_substitute',
            'name' => 'Custom existing qualification',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $morningId = DB::table('shift_definitions')->insertGetId([
            'code' => 'weekday_morning',
            'name' => 'Custom weekday morning',
            'created_by_user_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $versionId = DB::table('shift_definition_versions')->insertGetId([
            'shift_definition_id' => $morningId,
            'version_number' => 4,
            'effective_from' => '2000-01-01',
            'day_class' => 'weekday',
            'starts_local' => '06:30',
            'ends_local' => '14:30',
            'ends_next_day' => false,
            'shift_period' => 'morning',
            'is_night' => false,
            'created_by_user_id' => null,
            'created_at' => $now,
        ]);
        DB::table('shift_staffing_requirements')->insert([
            'shift_definition_version_id' => $versionId,
            'professional_role_id' => $roleId,
            'required_count' => 8,
            'designated_employee_id' => null,
            'created_at' => $now,
        ]);
        $requirementId = DB::table('shift_staffing_requirements')
            ->where('shift_definition_version_id', $versionId)
            ->value('id');

        $userId = DB::table('users')->insertGetId([
            'name' => 'Migration Fixture Staff',
            'email' => 'migration-fixture@example.test',
            'password' => 'not-a-login-credential',
            'application_role' => 'employee',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $userId,
            'professional_role_id' => $roleId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $occurrenceId = DB::table('shift_occurrences')->insertGetId([
            'roster_date' => '2027-01-05',
            'shift_definition_id' => $morningId,
            'shift_definition_version_id' => $versionId,
            'status' => 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('shift_occurrence_places')->insert([
            'shift_occurrence_id' => $occurrenceId,
            'professional_role_id' => $roleId,
            'place_number' => 1,
            'shift_staffing_requirement_id' => $requirementId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('shift_definitions')->insert([
            'code' => 'weekday_afternoon',
            'name' => 'Custom weekday afternoon',
            'created_by_user_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    });

    fwrite(STDOUT, "Prepared a legacy-style database with missing references and preserved custom records.\n");
    exit(0);
}

$expect(in_array($phase, ['fresh', 'upgraded'], true), 'Expected phase fresh or upgraded.');

$expect(DB::table('professional_roles')->count() === count($expectedRoles), 'Expected all seven professional-role references.');
$expect(DB::table('qualifications')->count() === count($expectedQualifications), 'Expected both fixed qualification references.');
$expect(DB::table('shift_definitions')->count() === count($codes), 'Expected exactly five shift definitions.');
$expect(DB::table('shift_definition_versions')->count() === count($codes), 'Expected one initial or preserved version per definition.');
$expect(DB::table('professional_roles')->whereIn('code', $expectedRoles)->count() === count($expectedRoles), 'Professional-role codes are incomplete.');
$expect(DB::table('qualifications')->whereIn('code', $expectedQualifications)->count() === count($expectedQualifications), 'Qualification codes are incomplete.');
$expect(DB::table('shift_definitions')->whereIn('code', $codes)->count() === count($codes), 'Shift-definition codes are incomplete.');

if ($phase === 'fresh') {
    $expectedCounts = [
        'weekday_morning' => ['asistent-medical' => 3, 'asistenta-sefa' => 1, 'brancardier' => 1, 'ingrijitor' => 1, 'registrator' => 1],
        'weekday_afternoon' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        'weekday_night' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        'weekend_morning' => ['asistent-medical' => 1, 'ingrijitor' => 1],
        'weekend_night' => ['asistent-medical' => 1, 'ingrijitor' => 1],
    ];
    $expectedIntervals = [
        'weekday_morning' => ['weekday', '07:00:00', '15:00:00', false, 'morning', false],
        'weekday_afternoon' => ['weekday', '15:00:00', '23:00:00', false, 'afternoon', false],
        'weekday_night' => ['weekday', '23:00:00', '07:00:00', true, 'night', true],
        'weekend_morning' => ['weekend_holiday', '07:00:00', '19:00:00', false, 'morning', false],
        'weekend_night' => ['weekend_holiday', '19:00:00', '07:00:00', true, 'night', true],
    ];

    foreach ($codes as $code) {
        $definition = DB::table('shift_definitions')->where('code', $code)->first();
        $version = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->first();
        $expect($definition !== null && $version !== null, "Missing initial shift configuration for {$code}.");
        $expect((int) $version->version_number === 1 && $version->effective_from === '2000-01-01', "Unexpected initial version for {$code}.");
        $actualInterval = [$version->day_class, $version->starts_local, $version->ends_local, (bool) $version->ends_next_day, $version->shift_period, (bool) $version->is_night];
        $expect($actualInterval === $expectedIntervals[$code], "Unexpected default interval or classification for {$code}.");
        $requirements = DB::table('shift_staffing_requirements')
            ->join('professional_roles', 'professional_roles.id', '=', 'shift_staffing_requirements.professional_role_id')
            ->where('shift_definition_version_id', $version->id)
            ->pluck('required_count', 'professional_roles.code')
            ->map(fn ($count): int => (int) $count)
            ->all();
        $positive = array_filter($requirements, fn (int $count): bool => $count > 0);
        ksort($positive);
        $expectedPositive = $expectedCounts[$code];
        ksort($expectedPositive);
        $expect($positive === $expectedPositive, "Unexpected default staffing counts for {$code}.");
        $expect(! DB::table('shift_staffing_requirement_qualifications')->whereIn('shift_staffing_requirement_id', DB::table('shift_staffing_requirements')->where('shift_definition_version_id', $version->id)->select('id'))->exists(), "Initial shift qualification links must be empty for {$code}.");
    }
} else {
    $expect(DB::table('professional_roles')->where('code', 'asistent-medical')->value('name') === 'Custom existing role', 'Existing professional-role customization was overwritten.');
    $expect(DB::table('qualifications')->where('code', 'head_nurse_substitute')->value('name') === 'Custom existing qualification', 'Existing qualification customization was overwritten.');
    $expect(DB::table('shift_definitions')->where('code', 'weekday_morning')->value('name') === 'Custom weekday morning', 'Existing shift-definition customization was overwritten.');
    $expect(DB::table('shift_definitions')->where('code', 'weekday_afternoon')->value('name') === 'Custom weekday afternoon', 'Existing incomplete shift-definition customization was overwritten.');

    $customMorning = DB::table('shift_definitions')->where('code', 'weekday_morning')->first();
    $customVersion = DB::table('shift_definition_versions')->where('shift_definition_id', $customMorning->id)->first();
    $expect((int) $customVersion->version_number === 4 && $customVersion->starts_local === '06:30:00', 'Existing shift version was overwritten.');
    $expect((int) DB::table('shift_staffing_requirements')->where('shift_definition_version_id', $customVersion->id)->value('required_count') === 8, 'Existing staffing customization was overwritten.');

    $expect(DB::table('users')->where('email', 'migration-fixture@example.test')->count() === 1, 'Existing staff account was changed.');
    $employeeId = DB::table('employees')->where('user_id', DB::table('users')->where('email', 'migration-fixture@example.test')->value('id'))->value('id');
    $expect($employeeId !== null, 'Existing employee record was changed.');
    $occurrence = DB::table('shift_occurrences')->where('roster_date', '2027-01-05')->first();
    $expect($occurrence !== null && (int) $occurrence->shift_definition_version_id === (int) $customVersion->id, 'Existing schedule occurrence was changed.');
    $expect(DB::table('shift_occurrence_places')->where('shift_occurrence_id', $occurrence->id)->count() === 1, 'Existing schedule place was changed.');

    $partialDefinition = DB::table('shift_definitions')->where('code', 'weekday_afternoon')->first();
    $partialVersion = DB::table('shift_definition_versions')->where('shift_definition_id', $partialDefinition->id)->first();
    $expect((int) $partialVersion->version_number === 1 && $partialVersion->starts_local === '15:00:00', 'Missing initial version was not added to the existing definition.');

    $expectedUpgradeDefaults = [
        'weekday_afternoon' => ['weekday', '15:00:00', '23:00:00', false, 'afternoon', false, ['asistent-medical' => 1, 'ingrijitor' => 1]],
        'weekday_night' => ['weekday', '23:00:00', '07:00:00', true, 'night', true, ['asistent-medical' => 1, 'ingrijitor' => 1]],
        'weekend_morning' => ['weekend_holiday', '07:00:00', '19:00:00', false, 'morning', false, ['asistent-medical' => 1, 'ingrijitor' => 1]],
        'weekend_night' => ['weekend_holiday', '19:00:00', '07:00:00', true, 'night', true, ['asistent-medical' => 1, 'ingrijitor' => 1]],
    ];
    foreach ($expectedUpgradeDefaults as $code => [$dayClass, $starts, $ends, $endsNextDay, $period, $isNight, $expectedPositive]) {
        $definition = DB::table('shift_definitions')->where('code', $code)->first();
        $version = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->first();
        $actualInterval = [$version->day_class, $version->starts_local, $version->ends_local, (bool) $version->ends_next_day, $version->shift_period, (bool) $version->is_night];
        $expect((int) $version->version_number === 1 && $version->effective_from === '2000-01-01', "Missing baseline version for {$code}.");
        $expect($actualInterval === [$dayClass, $starts, $ends, $endsNextDay, $period, $isNight], "Unexpected default interval or classification for {$code}.");

        $positive = DB::table('shift_staffing_requirements')
            ->join('professional_roles', 'professional_roles.id', '=', 'shift_staffing_requirements.professional_role_id')
            ->where('shift_definition_version_id', $version->id)
            ->where('required_count', '>', 0)
            ->pluck('required_count', 'professional_roles.code')
            ->map(fn ($count): int => (int) $count)
            ->all();
        ksort($positive);
        ksort($expectedPositive);
        $expect($positive === $expectedPositive, "Unexpected default staffing counts for {$code}.");
    }
}

fwrite(STDOUT, "Verified {$phase} migration reference data without running seeders.\n");
