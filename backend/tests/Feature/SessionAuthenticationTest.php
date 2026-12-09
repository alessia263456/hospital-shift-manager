<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Tests\TestCase;

class SessionAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        Route::get('/api/test/employee-directory', fn () => response()->json(['data' => []]))
            ->middleware(['auth:sanctum', 'can:view-employee-directory']);
        Route::get('/api/test/session', fn (Request $request) => response()->json([
            'has_session' => $request->hasSession(),
        ]));
    }

    public function test_csrf_bootstrap_login_current_user_and_logout_follow_the_contract(): void
    {
        $user = $this->user('head_nurse');

        $this->login($user)->assertNoContent();

        $this->currentUser()
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'application_role' => 'head_nurse',
            ]]);

        $this->bootstrapCsrf();
        $logout = $this->postJson('/logout')->assertNoContent();
        $this->rememberSessionCookie($logout);
        $this->currentUser()->assertUnauthorized();
    }

    public function test_invalid_credentials_and_passwords_shorter_than_policy_are_rejected(): void
    {
        $user = $this->user('employee');

        $this->bootstrapCsrf();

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
        $this->bootstrapCsrf();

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
        $this->currentUser()->assertUnauthorized();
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

    public function test_active_csrf_middleware_rejects_a_state_changing_request_without_a_token(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/login', [
            'email' => 'employee@example.test',
            'password' => 'a sufficiently long passphrase',
        ])->assertStatus(419);
    }

    public function test_authenticated_api_activity_extends_the_idle_session_and_expiry_returns_401(): void
    {
        config(['session.driver' => 'database']);
        $this->app['session']->forgetDrivers();
        $user = $this->user('employee');

        $this->login($user)->assertNoContent();
        $this->assertSame('database', config('session.driver'));
        $this->assertNotNull(DB::table('sessions')->first());

        $this->withHeader('Origin', 'http://localhost')
            ->getJson('/api/test/session')
            ->assertExactJson(['has_session' => true]);

        $this->travel(29)->minutes();
        $this->currentUser()->assertOk();
        $this->assertSame(now()->timestamp, DB::table('sessions')->max('last_activity'));

        $this->travel(29)->minutes();
        $this->currentUser()->assertOk();

        $this->travel(30)->minutes();
        $this->travel(1)->second();
        $this->currentUser()->assertUnauthorized();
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

    private function login(User $user): \Illuminate\Testing\TestResponse
    {
        $this->bootstrapCsrf();

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'a sufficiently long passphrase',
        ]);

        $this->rememberSessionCookie($response);

        return $response;
    }

    private function bootstrapCsrf(): void
    {
        $response = $this->get('/sanctum/csrf-cookie');
        $response->assertNoContent();

        $sessionCookie = $response->getCookie(config('session.cookie'), false);
        $csrfCookie = $response->getCookie('XSRF-TOKEN', false);
        $token = urldecode($csrfCookie?->getValue() ?? '');

        if ($sessionCookie !== null) {
            $this->withCookie(config('session.cookie'), $sessionCookie->getValue());
        }

        $this->withCookie('XSRF-TOKEN', $token)->withHeader('X-XSRF-TOKEN', $token);
    }

    private function rememberSessionCookie(\Illuminate\Testing\TestResponse $response): void
    {
        $sessionCookie = $response->getCookie(config('session.cookie'), false);
        if ($sessionCookie !== null) {
            $this->withCookie(config('session.cookie'), $sessionCookie->getValue());
        }
    }

    private function currentUser(): \Illuminate\Testing\TestResponse
    {
        Auth::forgetGuards();

        return $this->withHeader('Origin', 'http://localhost')->getJson('/api/user');
    }
}
