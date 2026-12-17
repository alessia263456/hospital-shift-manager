<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RosterLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_roster_read_requires_a_head_nurse_and_valid_month(): void
    {
        $this->getJson('/api/rosters?month=2027-01')->assertUnauthorized();

        foreach (['employee', 'head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/rosters?month=2027-01')->assertForbidden();
        }

        $this->actingAs($this->user('head_nurse'))
            ->getJson('/api/rosters?month=2027-13')->assertUnprocessable();
    }

    public function test_head_nurse_can_read_an_empty_month_roster(): void
    {
        $this->actingAs($this->user('head_nurse'))
            ->getJson('/api/rosters?month=2027-01')
            ->assertOk()
            ->assertJsonPath('data.month', '2027-01')
            ->assertJsonPath('data.status', 'empty');
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
