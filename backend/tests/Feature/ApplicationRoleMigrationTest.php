<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApplicationRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_migration_does_not_assign_or_delete_existing_accounts(): void
    {
        $this->removeProductSchemaAndRoleColumn();

        $userId = DB::table('users')->insertGetId([
            'name' => 'Unclassified Existing Account',
            'email' => 'existing@example.test',
            'password' => 'legacy-hash',
        ]);

        try {
            $this->roleMigration()->up();
            $this->fail('The application-role migration must stop when users already exist.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('users table must be empty', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasColumn('users', 'application_role'));
        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'email' => 'existing@example.test',
            'password' => 'legacy-hash',
        ]);
    }

    public function test_role_migration_rolls_back_and_reapplies_without_assigning_a_default(): void
    {
        $this->removeProductSchemaAndRoleColumn();

        $migration = $this->roleMigration();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'application_role'));
        $column = collect(Schema::getColumns('users'))->firstWhere('name', 'application_role');
        $this->assertFalse($column['nullable']);
        $this->assertNull($column['default']);

        $migration->down();

        $this->assertFalse(Schema::hasColumn('users', 'application_role'));

        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'application_role'));
    }

    private function roleMigration(): object
    {
        $paths = glob(database_path('migrations/*_add_application_role_to_users_table.php'));
        $this->assertNotEmpty($paths, 'The separate application-role migration must exist.');

        return require end($paths);
    }

    private function removeProductSchemaAndRoleColumn(): void
    {
        foreach ([
            'shift_staffing_requirements',
            'shift_definition_versions',
            'shift_definitions',
            'employee_contracts',
            'employee_qualifications',
            'qualifications',
            'employees',
            'professional_roles',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn('users', 'application_role')) {
            $this->roleMigration()->down();
        }

        $this->assertSame(0, DB::table('users')->count());
    }
}
