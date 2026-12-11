<?php

use App\Models\User;
use App\Services\AcceptanceAccountProvisioner;
use Database\Seeders\LocalDemoEmployeeSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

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
