<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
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
            'shift_staffing_requirement_qualifications' => ['shift_staffing_requirement_id', 'qualification_id'],
            'shift_occurrences' => ['id', 'roster_date', 'shift_definition_id', 'shift_definition_version_id', 'status', 'created_at', 'updated_at'],
            'shift_occurrence_places' => ['id', 'shift_occurrence_id', 'professional_role_id', 'place_number', 'shift_staffing_requirement_id', 'created_at', 'updated_at'],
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

    public function test_attendance_schema_retains_assignment_revision_and_correction_provenance(): void
    {
        $this->assertTrue(Schema::hasColumns('attendance_codes', ['id', 'encrypted_code', 'code_hash', 'local_date']));
        $this->assertTrue(Schema::hasColumns('attendances', [
            'employee_id', 'roster_assignment_id', 'monthly_roster_id', 'roster_version', 'shift_occurrence_id', 'place_key',
            'assignment_snapshot', 'scheduled_starts_at', 'scheduled_ends_at', 'clocked_in_at', 'clocked_out_at',
            'clock_out_estimated', 'verified', 'version',
        ]));
        $this->assertTrue(Schema::hasColumns('attendance_corrections', ['attendance_id', 'attendance_version', 'previous_values', 'replacement_values', 'actor_user_id', 'created_at']));
        $this->assertTrue(Schema::hasColumns('attendance_absences', ['employee_id', 'roster_assignment_id', 'monthly_roster_id', 'roster_version', 'assignment_snapshot', 'reported_by_user_id']));
        $this->assertContains('employees', array_column(Schema::getForeignKeys('attendances'), 'foreign_table'));
        $this->assertContains('users', array_column(Schema::getForeignKeys('attendance_corrections'), 'foreign_table'));
        $this->assertNotContains('roster_assignments', array_column(Schema::getForeignKeys('attendances'), 'foreign_table'));
    }

    public function test_pontaj_persists_unique_month_and_immutable_version_snapshots(): void
    {
        $this->assertTrue(Schema::hasColumns('pontaj_reports', ['report_month', 'status', 'current_version', 'last_actor_user_id']));
        $this->assertTrue(Schema::hasColumns('pontaj_report_versions', ['pontaj_report_id', 'version', 'status', 'snapshot', 'source_fingerprint', 'submitted_by_user_id', 'submitted_at']));
        $this->assertTrue(Schema::hasColumns('pontaj_report_returns', ['pontaj_report_version_id', 'returned_by_user_id', 'returned_at', 'reason']));
        $this->assertTrue(Schema::hasColumns('pontaj_report_approvals', ['pontaj_report_version_id', 'approved_by_user_id', 'approved_at']));
        $this->assertContains('pontaj_reports', array_column(Schema::getForeignKeys('pontaj_report_versions'), 'foreign_table'));
    }

    public function test_emergency_replacement_chains_keep_ordered_offers_and_append_only_history(): void
    {
        $this->assertTrue(Schema::hasColumns('emergency_replacement_chains', [
            'classified_absence_id', 'classified_absence_assignment_id', 'started_by_user_id', 'status', 'current_position', 'version',
        ]));
        $this->assertTrue(Schema::hasColumns('emergency_replacement_offers', [
            'emergency_replacement_chain_id', 'candidate_employee_id', 'position', 'state', 'offered_at', 'deadline_at', 'responded_at', 'reviewed_at', 'version',
        ]));
        $this->assertTrue(Schema::hasColumns('emergency_replacement_history', [
            'emergency_replacement_chain_id', 'emergency_replacement_offer_id', 'actor_user_id', 'event', 'details', 'created_at',
        ]));
        $trigger = DB::selectOne("select 1 from pg_trigger where tgname = 'emergency_replacement_history_append_only' and not tgisinternal");
        $this->assertNotNull($trigger);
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

    public function test_product_primary_keys_use_bigint_generated_by_default_as_identity(): void
    {
        $columns = DB::select(<<<'SQL'
            select table_name, is_identity, identity_generation
            from information_schema.columns
            where table_schema = 'public'
              and column_name = 'id'
              and table_name in (
                'professional_roles', 'employees', 'qualifications', 'employee_contracts',
                'shift_definitions', 'shift_definition_versions', 'shift_staffing_requirements', 'shift_occurrences', 'shift_occurrence_places'
              )
            SQL);

        $this->assertCount(9, $columns);

        foreach ($columns as $column) {
            $this->assertSame('YES', $column->is_identity, "{$column->table_name}.id must be an identity column");
            $this->assertSame('BY DEFAULT', $column->identity_generation);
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
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, DB::table('users')->count());
        $this->assertDatabaseHas('qualifications', [
            'code' => 'head_nurse_substitute',
            'name' => 'Înlocuitor asistentă șefă',
        ]);
        $this->assertDatabaseHas('qualifications', [
            'code' => 'registrar_substitute',
            'name' => 'Înlocuitor registrator',
        ]);
    }

    public function test_database_seeder_registers_the_ds_007_professional_roles_with_stable_ascii_codes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame([
            'asistent-medical' => 'Asistent medical',
            'asistenta-sefa' => 'Asistentă șefă',
            'brancardier' => 'Brancardier',
            'infirmier' => 'Infirmier',
            'ingrijitor' => 'Îngrijitor',
            'medic-sef' => 'Medic șef',
            'registrator' => 'Registrator',
        ], DB::table('professional_roles')->orderBy('code')->pluck('name', 'code')->all());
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
            'shift_staffing_requirement_qualifications' => ['shift_staffing_requirements', 'qualifications'],
            'shift_occurrences' => ['shift_definitions', 'shift_definition_versions'],
            'shift_occurrence_places' => ['shift_occurrences', 'professional_roles', 'shift_staffing_requirements'],
        ];

        foreach ($expectedForeignKeys as $table => $referencedTables) {
            $foreignKeys = Schema::getForeignKeys($table);
            $actualTables = array_column($foreignKeys, 'foreign_table');

            foreach ($referencedTables as $referencedTable) {
                $this->assertContains($referencedTable, $actualTables, "{$table} must reference {$referencedTable}");
            }

            foreach ($foreignKeys as $foreignKey) {
                $this->assertSame('restrict', strtolower($foreignKey['on_delete']), "{$table} foreign keys must restrict deletion");
            }
        }

        foreach (['users' => ['email'], 'professional_roles' => ['code'], 'qualifications' => ['code'], 'employees' => ['user_id'], 'shift_definitions' => ['code']] as $table => $columns) {
            $indexes = Schema::getIndexes($table);
            $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === $columns), "Missing unique index on {$table} (".implode(', ', $columns).')');
        }

        foreach ([
            ['employee_qualifications', ['employee_id', 'qualification_id']],
            ['shift_definition_versions', ['shift_definition_id', 'version_number']],
            ['shift_staffing_requirements', ['id', 'shift_definition_version_id']],
            ['shift_staffing_requirement_qualifications', ['shift_staffing_requirement_id', 'qualification_id']],
            ['shift_occurrences', ['roster_date', 'shift_definition_id']],
            ['shift_occurrence_places', ['shift_occurrence_id', 'professional_role_id', 'place_number']],
        ] as [$table, $columns]) {
            $indexes = Schema::getIndexes($table);
            $this->assertTrue(collect($indexes)->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === $columns), "Missing documented unique key on {$table}");
        }
        $versionIndexes = Schema::getIndexes('shift_definition_versions');
        $this->assertFalse(collect($versionIndexes)->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['shift_definition_id', 'effective_from']));

        $checkNames = array_column(DB::select("select conname from pg_constraint where contype = 'c'"), 'conname');
        foreach ([
            'users_application_role_check',
            'employee_contracts_weekly_hours_check',
            'employee_contracts_effective_dates_check',
            'shift_definition_versions_number_check',
            'shift_definition_versions_day_class_check',
            'shift_definition_versions_period_check',
            'shift_definition_versions_local_times_check',
            'shift_staffing_requirements_count_check',
            'shift_staffing_requirements_designated_count_check',
        ] as $checkName) {
            $this->assertContains($checkName, $checkNames);
        }

        $indexDefinitions = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->pluck('indexdef', 'indexname');
        $this->assertStringContainsString('effective_to IS NULL', $indexDefinitions['employee_contracts_one_current_idx']);
        $this->assertStringStartsWith('CREATE UNIQUE INDEX', $indexDefinitions['employee_contracts_one_current_idx']);
        $this->assertStringContainsString('effective_from DESC', $indexDefinitions['employee_contracts_employee_effective_from_idx']);
        $this->assertStringContainsString('WHERE (designated_employee_id IS NOT NULL)', $indexDefinitions['shift_staffing_requirements_designated_unique']);
        $this->assertStringStartsWith('CREATE UNIQUE INDEX', $indexDefinitions['shift_staffing_requirements_designated_unique']);
        $this->assertStringContainsString('effective_from DESC', $indexDefinitions['shift_definition_versions_effective_from_idx']);
    }
}
