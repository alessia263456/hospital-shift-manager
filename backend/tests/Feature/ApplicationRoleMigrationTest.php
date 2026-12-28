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

    public function test_role_migration_refuses_rollback_when_users_exist_and_preserves_role_data(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Provisioned Account',
            'email' => 'provisioned@example.test',
            'password' => 'existing-hash',
            'application_role' => 'head_doctor',
        ]);

        // The current reference-data migration creates valid zero-count placeholders;
        // clear the disposable schema fixture before exercising the older positive-only rollback constraint.
        DB::table('shift_staffing_requirements')->delete();
        DB::table('shift_definition_versions')->delete();
        DB::table('shift_definitions')->delete();

        $this->emergencyReplacementMigration()->down();
        $this->classifiedAbsenceMigration()->down();
        $this->attendanceMigration()->down();
        $this->marketplaceMigration()->down();
        $this->rosterEnhancementMigration()->down();
        $this->lifecycleMigration()->down();
        $this->configurationExtensionMigration()->down();
        $this->rosterInputsMigration()->down();
        $this->accountManagementMigration()->down();
        $this->productMigration()->down();

        $this->assertFalse(Schema::hasTable('employees'));
        $this->assertFalse(Schema::hasTable('professional_roles'));

        try {
            $this->roleMigration()->down();
            $this->fail('The application-role migration must not drop role data for existing users.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('users table must be empty', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('users', 'application_role'));
        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'email' => 'provisioned@example.test',
            'application_role' => 'head_doctor',
        ]);
    }

    private function roleMigration(): object
    {
        $paths = glob(database_path('migrations/*_add_application_role_to_users_table.php'));
        $this->assertNotEmpty($paths, 'The separate application-role migration must exist.');

        return require end($paths);
    }

    private function productMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_account_and_shift_configuration_tables.php'));
        $this->assertNotEmpty($paths, 'The product-table migration must exist.');

        return require end($paths);
    }

    private function configurationExtensionMigration(): object
    {
        $paths = glob(database_path('migrations/*_extend_shift_configuration_for_d058.php'));
        $this->assertNotEmpty($paths, 'The D-058 shift schema extension migration must exist.');

        return require end($paths);
    }

    private function rosterInputsMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_roster_inputs_table.php'));
        $this->assertNotEmpty($paths, 'The monthly roster-input migration must exist.');

        return require end($paths);
    }

    private function lifecycleMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_monthly_roster_lifecycle_tables.php'));
        $this->assertNotEmpty($paths, 'The monthly roster lifecycle migration must exist.');

        return require end($paths);
    }

    private function removeProductSchemaAndRoleColumn(): void
    {
        if (Schema::hasTable('emergency_replacement_chains')) {
            $this->emergencyReplacementMigration()->down();
        }
        if (Schema::hasTable('classified_absences')) {
            $this->classifiedAbsenceMigration()->down();
        }
        if (Schema::hasTable('attendances')) {
            $this->attendanceMigration()->down();
        }
        if (Schema::hasTable('monthly_rosters')) {
            $this->marketplaceMigration()->down();
            $this->rosterEnhancementMigration()->down();
            $this->lifecycleMigration()->down();
        }
        if (Schema::hasTable('employee_account_events')) {
            $this->accountManagementMigration()->down();
        }
        foreach ([
            'roster_inputs',
            'shift_occurrence_places',
            'shift_occurrences',
            'shift_staffing_requirement_qualifications',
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

    private function attendanceMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_attendance_tables.php'));
        $this->assertNotEmpty($paths, 'The attendance migration must exist.');

        return require end($paths);
    }

    private function classifiedAbsenceMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_classified_absences.php'));
        $this->assertNotEmpty($paths, 'The classified-absence migration must exist.');

        return require end($paths);
    }

    private function emergencyReplacementMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_emergency_replacement_chains.php'));
        $this->assertNotEmpty($paths, 'The emergency-replacement migration must exist.');

        return require end($paths);
    }

    private function accountManagementMigration(): object
    {
        $paths = glob(database_path('migrations/*_add_account_management_lifecycle.php'));
        $this->assertNotEmpty($paths, 'The account-management lifecycle migration must exist.');

        return require end($paths);
    }

    private function marketplaceMigration(): object
    {
        $paths = glob(database_path('migrations/*_create_shift_marketplace_tables.php'));
        $this->assertNotEmpty($paths, 'The marketplace migration must exist.');

        return require end($paths);
    }

    private function rosterEnhancementMigration(): object
    {
        $paths = glob(database_path('migrations/*_add_roster_overages_and_revisions.php'));
        $this->assertNotEmpty($paths, 'The roster overage and revision migration must exist.');

        return require end($paths);
    }
}
