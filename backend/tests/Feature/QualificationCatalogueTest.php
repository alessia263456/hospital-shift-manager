<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QualificationCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_roles_can_read_the_fixed_two_item_catalogue(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['head_nurse', 'head_doctor', 'admin'] as $role) {
            $user = $this->user($role);
            $response = $this->actingAs($user)->getJson('/api/qualifications')->assertOk();
            $response->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.code', 'head_nurse_substitute')
                ->assertJsonPath('data.0.name', 'Înlocuitor asistentă șefă')
                ->assertJsonPath('data.1.code', 'registrar_substitute')
                ->assertJsonPath('data.1.name', 'Înlocuitor registrator');
        }
    }

    public function test_employees_cannot_read_the_department_catalogue(): void
    {
        $this->getJson('/api/qualifications')->assertUnauthorized();
        $this->actingAs($this->user('employee'))->getJson('/api/qualifications')->assertForbidden();
    }

    public function test_catalogue_has_no_dynamic_management_endpoint(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->postJson('/api/qualifications', [
            'code' => 'new-qualification',
            'name' => 'Atribuție nouă',
        ])->assertMethodNotAllowed();
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
