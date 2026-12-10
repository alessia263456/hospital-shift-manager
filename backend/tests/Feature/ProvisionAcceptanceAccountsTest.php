<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProvisionAcceptanceAccountsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function roleCommands(): array
    {
        return [
            'employee' => ['acceptance:provision-employee', 'employee'],
            'head nurse' => ['acceptance:provision-head-nurse', 'head_nurse'],
            'head doctor' => ['acceptance:provision-head-doctor', 'head_doctor'],
            'admin' => ['acceptance:provision-admin', 'admin'],
        ];
    }

    #[DataProvider('roleCommands')]
    public function test_each_fixed_role_command_interactively_provisions_one_account_without_exposing_password(
        string $command,
        string $role,
    ): void {
        $password = 'a secure acceptance passphrase';

        $this->artisan($command)
            ->expectsQuestion('Name', 'Acceptance User')
            ->expectsQuestion('Email', 'acceptance@example.test')
            ->expectsQuestion('Password', $password)
            ->expectsOutputToContain('Acceptance account created')
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);

        $user = DB::table('users')->where('email', 'acceptance@example.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('Acceptance User', $user->name);
        $this->assertSame($role, $user->application_role);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertSame('argon2id', Hash::info($user->password)['algoName']);
        $this->assertSame(1, DB::table('users')->count());
    }

    #[DataProvider('roleCommands')]
    public function test_duplicate_email_is_rejected_without_overwriting_existing_account(
        string $command,
        string $role,
    ): void {
        $passwordHash = Hash::make('existing account passphrase');
        $id = DB::table('users')->insertGetId([
            'name' => 'Existing User',
            'email' => 'duplicate@example.test',
            'password' => $passwordHash,
            'application_role' => $role === 'employee' ? 'admin' : 'employee',
        ]);

        $this->artisan($command)
            ->expectsQuestion('Name', 'Replacement User')
            ->expectsQuestion('Email', 'duplicate@example.test')
            ->expectsQuestion('Password', 'replacement secure passphrase')
            ->expectsOutputToContain('email is already in use')
            ->assertExitCode(1);

        $this->assertSame(1, DB::table('users')->count());
        $this->assertDatabaseHas('users', [
            'id' => $id,
            'name' => 'Existing User',
            'email' => 'duplicate@example.test',
            'password' => $passwordHash,
            'application_role' => $role === 'employee' ? 'admin' : 'employee',
        ]);
    }

    #[DataProvider('roleCommands')]
    public function test_invalid_password_is_rejected_and_password_argument_is_not_defined(
        string $command,
        string $role,
    ): void {
        $this->artisan($command)
            ->expectsQuestion('Name', 'Acceptance User')
            ->expectsQuestion('Email', 'invalid@example.test')
            ->expectsQuestion('Password', str_repeat('x', 14))
            ->expectsOutputToContain('at least 15 characters')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('users')->count());
        $definition = Artisan::all()[$command]->getDefinition();
        $this->assertFalse($definition->hasArgument('role'));
        $this->assertFalse($definition->hasOption('role'));
        $this->assertFalse($definition->hasOption('password'));
    }

    public function test_long_multibyte_passphrase_is_accepted_without_truncation(): void
    {
        $password = str_repeat('é', 64);

        $this->artisan('acceptance:provision-employee')
            ->expectsQuestion('Name', 'Acceptance Long Password')
            ->expectsQuestion('Email', 'long-passphrase@example.test')
            ->expectsQuestion('Password', $password)
            ->assertExitCode(0);

        $hash = DB::table('users')->where('email', 'long-passphrase@example.test')->value('password');
        $this->assertSame('argon2id', Hash::info($hash)['algoName']);
        $this->assertTrue(Hash::check($password, $hash));
    }
}
