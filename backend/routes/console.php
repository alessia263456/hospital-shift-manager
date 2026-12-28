<?php

use App\Models\User;
use App\Services\AcceptanceAccountProvisioner;
use App\Services\AttendanceService;
use App\Services\EmergencyReplacementService;
use Database\Seeders\December2026RosterSeeder;
use Database\Seeders\December2026WorkforceSeeder;
use Database\Seeders\LocalDemoEmployeeSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Schedule::command('attendance:estimate-missing-clock-outs')->everyMinute()->withoutOverlapping();
Schedule::command('attendance:rotate-code')->dailyAt('00:00')->timezone('Europe/Bucharest')->withoutOverlapping();
Schedule::command('emergency-replacements:expire-offers')->everyMinute()->withoutOverlapping();

Artisan::command('attendance:rotate-code', function (AttendanceService $service): int {
    $service->rotateDailyCode();
    $this->info('Attendance code rotated for the current local day.');

    return Command::SUCCESS;
})->purpose('Rotate the shared attendance code at the Europe/Bucharest day boundary');

Artisan::command('attendance:estimate-missing-clock-outs', function (AttendanceService $service): int {
    $count = $service->estimateMissingClockOuts();
    $this->info("Estimated clock-outs: {$count}.");

    return Command::SUCCESS;
})->purpose('Estimate scheduled-end clock-outs that require Head Nurse verification');

Artisan::command('emergency-replacements:expire-offers', function (EmergencyReplacementService $service): int {
    $count = $service->expireDueOffers();
    $this->info("Closed replacement offers/chains: {$count}.");

    return Command::SUCCESS;
})->purpose('Advance emergency replacement chains past expired offers');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('demo:seed-employees', function (LocalDemoEmployeeSeeder $seeder): int {
    if (! app()->environment('local')) {
        $this->error('Demo employees can only be seeded in the local environment.');

        return Command::FAILURE;
    }

    $seeder->run();
    $this->info('DS-007 demo employees are ready.');

    return Command::SUCCESS;
})->purpose('Seed fictional DS-007 employees for local design review');

Artisan::command('roster:seed-december-2026 {mapping} {--replace-generated-draft} {--replace-imported-source} {--previous-source=}', function (December2026RosterSeeder $seeder): int {
    $mappingPath = $this->argument('mapping');
    if (! is_string($mappingPath) || ! File::isFile($mappingPath)) {
        $this->error('Provide a readable JSON file with the explicit source-label-to-employee mapping.');

        return Command::FAILURE;
    }

    try {
        $mapping = json_decode(File::get($mappingPath), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($mapping)) {
            throw new InvalidArgumentException('Mapping JSON must be an object.');
        }
        $isolatedTestDatabase = app()->environment('testing')
            && config('database.connections.pgsql.host') === 'postgres-test'
            && config('database.connections.pgsql.database') === 'shift_manager_test';
        if ($this->option('replace-generated-draft') && ! app()->environment('local') && ! $isolatedTestDatabase) {
            throw new RuntimeException('Generated-draft replacement is restricted to the local development environment.');
        }
        if ($this->option('replace-imported-source') && ! app()->environment('local') && ! $isolatedTestDatabase) {
            throw new RuntimeException('Imported-source replacement is restricted to the local development environment.');
        }
        $previousSource = null;
        if ($this->option('previous-source') !== null) {
            if (! $this->option('replace-imported-source') || ! File::isFile($this->option('previous-source'))) {
                throw new InvalidArgumentException('Provide a readable previous source mirror with --replace-imported-source.');
            }
            $previousSource = json_decode(File::get($this->option('previous-source')), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($previousSource)) {
                throw new InvalidArgumentException('Previous source JSON must be an object.');
            }
        }
        $result = $seeder->seed($mapping, (bool) $this->option('replace-generated-draft'), (bool) $this->option('replace-imported-source'), $previousSource);
    } catch (JsonException|InvalidArgumentException|RuntimeException $exception) {
        $this->error($exception->getMessage());

        return Command::FAILURE;
    }

    $this->info("Source assignments: {$result['source_assignments']}; imported now: {$result['imported_assignments']}; planning inputs added: {$result['planning_inputs']}.");
    foreach ($result['findings'] as $category => $findings) {
        foreach ($findings as $finding) {
            $this->warn($category.': '.$finding['code'].' (occurrence '.($finding['occurrence_id'] ?? 'n/a').')');
        }
    }
    if ($result['validation_findings'] === 0) {
        $this->info('No roster validation findings.');
    }

    return Command::SUCCESS;
})->purpose('Import the anonymized December 2026 roster with an explicit employee mapping');

Artisan::command('roster:provision-december-workforce-2026', function (December2026WorkforceSeeder $seeder): int {
    try {
        $result = $seeder->seed();
        $path = storage_path('app/local-roster-mapping-2026-12.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($result['mapping'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    } catch (RuntimeException $exception) {
        $this->error($exception->getMessage());

        return Command::FAILURE;
    }

    $this->info("Roster workforce ready; created {$result['created']}, reused {$result['reused']}. Mapping saved for the separate import command.");

    return Command::SUCCESS;
})->purpose('Provision the exact local December 2026 roster workforce without importing assignments');

Artisan::command('accounts:provision-initial-head-doctor {--name=} {--email=}', function (): int {
    if (User::query()->where('application_role', 'head_doctor')->exists()) {
        $this->error('The initial Head Doctor account already exists.');

        return Command::FAILURE;
    }

    $attributes = [
        'name' => $this->option('name'),
        'email' => $this->option('email'),
        'password' => $this->secret('Initial password'),
    ];

    $validator = Validator::make($attributes, [
        'name' => ['required', 'string'],
        'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'string', Password::min(15)],
    ], [
        'email.unique' => 'The email is already in use.',
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return Command::FAILURE;
    }

    $provisioned = DB::transaction(function () use ($attributes): bool {
        DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');

        if (User::query()->where('application_role', 'head_doctor')->exists()
            || User::query()->where('email', $attributes['email'])->exists()) {
            return false;
        }

        $user = new User;
        $user->name = $attributes['name'];
        $user->email = $attributes['email'];
        $user->application_role = 'head_doctor';
        $user->password = $attributes['password'];
        $user->save();

        return true;
    });

    if (! $provisioned) {
        $message = User::query()->where('application_role', 'head_doctor')->exists()
            ? 'The initial Head Doctor account already exists.'
            : 'The email is already in use.';
        $this->error($message);

        return Command::FAILURE;
    }

    $this->info('Head Doctor account created. Give the initial password directly to the Head Doctor.');

    return Command::SUCCESS;
})->purpose('Provision the first Head Doctor account');

foreach ([
    'acceptance:provision-employee' => 'employee',
    'acceptance:provision-head-nurse' => 'head_nurse',
    'acceptance:provision-head-doctor' => 'head_doctor',
    'acceptance:provision-admin' => 'admin',
] as $commandName => $role) {
    Artisan::command($commandName, function (AcceptanceAccountProvisioner $provisioner) use ($role): int {
        return $provisioner->provision($this, $role);
    })->purpose('Provision one dedicated acceptance account');
}
