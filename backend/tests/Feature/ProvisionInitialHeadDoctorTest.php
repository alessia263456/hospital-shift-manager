<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProvisionInitialHeadDoctorTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_admin_can_provision_the_initial_head_doctor_without_exposing_the_password(): void
    {
        $password = 'a long passphrase with spaces';

        $this->artisan('accounts:provision-initial-head-doctor', [
            '--name' => 'Dr Initial',
            '--email' => 'head-doctor@example.test',
        ])
            ->expectsQuestion('Initial password', $password)
            ->expectsOutputToContain('Head Doctor account created')
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);

        $user = DB::table('users')->where('email', 'head-doctor@example.test')->first();

        $this->assertNotNull($user);
        $this->assertSame('head_doctor', $user->application_role);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
    }

    public function test_duplicate_email_is_rejected_without_overwriting_the_existing_account(): void
    {
        $existingPassword = Hash::make('existing account passphrase');
        $existingId = DB::table('users')->insertGetId([
            'name' => 'Existing Employee',
            'email' => 'duplicate@example.test',
            'password' => $existingPassword,
            'application_role' => 'employee',
        ]);

        $this->artisan('accounts:provision-initial-head-doctor', [
            '--name' => 'Dr Collision',
            '--email' => 'duplicate@example.test',
        ])
            ->expectsQuestion('Initial password', 'candidate initial passphrase')
            ->expectsOutputToContain('email is already in use')
            ->assertExitCode(1);

        $this->assertSame(1, DB::table('users')->count());
        $this->assertDatabaseHas('users', [
            'id' => $existingId,
            'name' => 'Existing Employee',
            'email' => 'duplicate@example.test',
            'password' => $existingPassword,
            'application_role' => 'employee',
        ]);
    }

    public function test_missing_empty_and_short_passwords_are_rejected_without_creating_an_account(): void
    {
        foreach ([
            ['', 'password field is required'],
            [str_repeat('a', 14), 'at least 15 characters'],
        ] as $index => [$password, $expectedMessage]) {
            $this->artisan('accounts:provision-initial-head-doctor', [
                '--name' => 'Dr Invalid '.$index,
                '--email' => "invalid-{$index}@example.test",
            ])
                ->expectsQuestion('Initial password', $password)
                ->expectsOutputToContain($expectedMessage)
                ->assertExitCode(1);
        }

        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_provisioning_accepts_a_64_character_multibyte_password(): void
    {
        $password = str_repeat('é', 64);

        $this->artisan('accounts:provision-initial-head-doctor', [
            '--name' => 'Dr Long Passphrase',
            '--email' => 'long-passphrase@example.test',
        ])
            ->expectsQuestion('Initial password', $password)
            ->assertExitCode(0);

        $hash = DB::table('users')->where('email', 'long-passphrase@example.test')->value('password');
        $this->assertTrue(Hash::check($password, $hash));
    }

    public function test_repeated_provisioning_does_not_overwrite_or_create_another_head_doctor(): void
    {
        $this->artisan('accounts:provision-initial-head-doctor', [
            '--name' => 'Dr Initial',
            '--email' => 'head-doctor@example.test',
        ])
            ->expectsQuestion('Initial password', 'initial passphrase for doctor')
            ->assertExitCode(0);

        $original = DB::table('users')->where('email', 'head-doctor@example.test')->first();

        $this->artisan('accounts:provision-initial-head-doctor', [
            '--name' => 'Replacement Name',
            '--email' => 'replacement@example.test',
        ])
            ->expectsOutputToContain('initial Head Doctor account already exists')
            ->assertExitCode(1);

        $this->assertSame(1, DB::table('users')->count());
        $this->assertDatabaseHas('users', [
            'id' => $original->id,
            'name' => $original->name,
            'email' => $original->email,
            'password' => $original->password,
            'application_role' => 'head_doctor',
        ]);
    }

    public function test_factory_requires_explicit_application_role(): void
    {
        $this->assertArrayNotHasKey('application_role', User::factory()->raw());
    }
}
