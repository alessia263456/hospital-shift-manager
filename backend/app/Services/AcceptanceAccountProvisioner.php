<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class AcceptanceAccountProvisioner
{
    public function provision(Command $command, string $role): int
    {
        $attributes = [
            'name' => $command->ask('Name'),
            'email' => $command->ask('Email'),
            'password' => $command->secret('Password'),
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
                $command->error($message);
            }

            return Command::FAILURE;
        }

        $provisioned = DB::transaction(function () use ($attributes, $role): bool {
            DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');

            if (User::query()->where('email', $attributes['email'])->exists()) {
                return false;
            }

            $user = new User;
            $user->name = $attributes['name'];
            $user->email = $attributes['email'];
            $user->application_role = $role;
            $user->password = $attributes['password'];
            $user->save();

            return true;
        });

        if (! $provisioned) {
            $command->error('The email is already in use.');

            return Command::FAILURE;
        }

        $command->info('Acceptance account created.');

        return Command::SUCCESS;
    }
}
