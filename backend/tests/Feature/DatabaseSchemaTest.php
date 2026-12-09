<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_product_tables_and_fixed_application_role_exist(): void
    {
        $expectedColumns = [
            'professional_roles' => ['id', 'code', 'name', 'created_at', 'updated_at'],
            'employees' => ['id', 'user_id', 'professional_role_id', 'created_at', 'updated_at'],
            'qualifications' => ['id', 'code', 'name', 'created_at', 'updated_at'],
            'employee_qualifications' => ['employee_id', 'qualification_id', 'assigned_by_user_id', 'assigned_at'],
            'employee_contracts' => ['id', 'employee_id', 'weekly_hours', 'effective_from', 'effective_to', 'created_at', 'updated_at'],
            'shift_definitions' => ['id', 'code', 'name', 'created_by_user_id', 'created_at', 'updated_at'],
            'shift_definition_versions' => ['id', 'shift_definition_id', 'version_number', 'effective_from', 'day_class', 'starts_local', 'ends_local', 'ends_next_day', 'shift_period', 'is_night', 'created_by_user_id', 'created_at'],
            'shift_staffing_requirements' => ['id', 'shift_definition_version_id', 'professional_role_id', 'required_count', 'designated_employee_id', 'created_at'],
        ];

        foreach ($expectedColumns as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Missing approved table: {$table}");
            $this->assertTrue(Schema::hasColumns($table, $columns), "Missing documented columns from {$table}");
        }

        $this->assertTrue(Schema::hasColumn('users', 'application_role'));

        $column = collect(Schema::getColumns('users'))->firstWhere('name', 'application_role');
        $this->assertFalse($column['nullable']);
        $this->assertNull($column['default']);
    }

    public function test_role_check_accepts_only_the_four_fixed_values(): void
    {
        foreach (['employee', 'head_nurse', 'head_doctor', 'admin'] as $index => $role) {
            DB::table('users')->insert([
                'name' => 'Role '.$role,
                'email' => "role-{$index}@example.test",
                'password' => 'not-used-by-this-schema-test',
                'application_role' => $role,
            ]);
        }

        try {
            DB::transaction(fn () => DB::table('users')->insert([
                'name' => 'Invalid role',
                'email' => 'invalid-role@example.test',
                'password' => 'not-used-by-this-schema-test',
                'application_role' => 'super_admin',
            ]));
            $this->fail('PostgreSQL accepted an unapproved application role.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('users', ['email' => 'invalid-role@example.test']);
        }
    }

    public function test_postgres_extension_and_contract_period_exclusion_constraint_exist(): void
    {
        $extension = DB::selectOne("select 1 from pg_extension where extname = 'btree_gist'");
        $this->assertNotNull($extension);

        $constraint = DB::selectOne(<<<'SQL'
            select conname
            from pg_constraint
            where conrelid = 'employee_contracts'::regclass
              and contype = 'x'
            SQL);

        $this->assertNotNull($constraint);
    }

    public function test_database_seeder_adds_the_approved_qualifications_without_creating_a_placeholder_account(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertSame(0, DB::table('users')->count());
        $this->assertDatabaseHas('qualifications', [
            'code' => 'head_nurse_substitute',
            'name' => 'head_nurse_substitute',
        ]);
        $this->assertDatabaseHas('qualifications', [
            'code' => 'registrar_substitute',
            'name' => 'registrar_substitute',
        ]);
    }

    public function test_all_approved_tables_have_the_documented_foreign_keys_and_unique_indexes(): void
    {
        $expectedForeignKeys = [
            'employees' => ['users', 'professional_roles'],
            'employee_qualifications' => ['employees', 'qualifications', 'users'],
            'employee_contracts' => ['employees'],
            'shift_definitions' => ['users'],
            'shift_definition_versions' => ['shift_definitions', 'users'],
            'shift_staffing_requirements' => ['shift_definition_versions', 'professional_roles', 'employees'],
        ];

        foreach ($expectedForeignKeys as $table => $referencedTables) {
            $foreignKeys = Schema::getForeignKeys($table);
            $actualTables = array_column($foreignKeys, 'foreign_table');

            foreach ($referencedTables as $referencedTable) {
                $this->assertContains($referencedTable, $actualTables, "{$table} must reference {$referencedTable}");
            }
        }

        foreach (['professional_roles' => ['code'], 'qualifications' => ['code'], 'employees' => ['user_id'], 'shift_definitions' => ['code']] as $table => $columns) {
            $indexes = Schema::getIndexes($table);
            $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === $columns), "Missing unique index on {$table} (".implode(', ', $columns).')');
        }

        foreach ([
            ['employee_qualifications', ['employee_id', 'qualification_id']],
            ['shift_definition_versions', ['shift_definition_id', 'version_number']],
            ['shift_definition_versions', ['shift_definition_id', 'effective_from']],
            ['shift_staffing_requirements', ['id', 'shift_definition_version_id']],
        ] as [$table, $columns]) {
            $indexes = Schema::getIndexes($table);
            $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === $columns), "Missing documented unique key on {$table}");
        }
    }
}
