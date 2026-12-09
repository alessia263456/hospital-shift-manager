<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SessionAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Gate::define('view-employee-directory', fn (User $user): bool => in_array(
            $user->application_role,
            ['head_nurse', 'head_doctor', 'admin'],
            true,
        ));

        Route::get('/api/test/employee-directory', fn () => response()->json(['data' => []]))
            ->middleware(['auth:sanctum', 'can:view-employee-directory']);
    }

    public function test_csrf_bootstrap_login_current_user_and_logout_follow_the_contract(): void
    {
        $user = $this->user('head_nurse');

        $this->get('/sanctum/csrf-cookie')->assertNoContent();

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'a sufficiently long passphrase',
        ])->assertNoContent();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'application_role' => 'head_nurse',
            ]]);

        $this->postJson('/logout')->assertNoContent();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_invalid_credentials_and_passwords_shorter_than_policy_are_rejected(): void
    {
        $user = $this->user('employee');

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'incorrect but long enough',
        ])->assertUnprocessable();

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'short',
        ])->assertUnprocessable();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $user = $this->user('employee');

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/login', [
                'email' => $user->email,
                'password' => 'incorrect but long enough',
            ])->assertUnprocessable();
        }

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'incorrect but long enough',
        ])->assertStatus(429);
    }

    public function test_protected_api_requires_authentication_and_directory_gate_uses_approved_roles(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->getJson('/api/test/employee-directory')->assertUnauthorized();

        $employee = $this->user('employee');
        $this->actingAs($employee)->getJson('/api/test/employee-directory')->assertForbidden();

        foreach (['head_nurse', 'head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))
                ->getJson('/api/test/employee-directory')
                ->assertOk()
                ->assertExactJson(['data' => []]);
        }
    }

    public function test_session_inactivity_timeout_is_thirty_minutes(): void
    {
        $this->assertSame(30, config('session.lifetime'));
    }

    private function user(string $role): User
    {
        $user = User::factory()->make([
            'password' => Hash::make('a sufficiently long passphrase'),
        ]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
