<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RosterInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_head_nurse_can_read_empty_and_saved_month_inputs_with_contract_shape(): void
    {
        $headNurse = $this->user('head_nurse');
        $employee = $this->employee();

        $this->actingAs($headNurse)->getJson('/api/roster-inputs?month=2027-01')
            ->assertOk()->assertExactJson(['data' => []]);

        $this->save([['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'C']]);
        $response = $this->getJson('/api/roster-inputs?month=2027-01')->assertOk();
        $this->assertSame(['data' => [['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'C']]], $response->json());
        $this->assertIsInt($response->json('data.0.employee_id'));
        $this->assertIsString($response->json('data.0.date'));
        $this->assertIsString($response->json('data.0.mark'));
    }

    public function test_only_head_nurse_can_read_or_replace_roster_inputs(): void
    {
        $this->getJson('/api/roster-inputs?month=2027-01')->assertUnauthorized();
        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => []])->assertUnauthorized();

        foreach (['employee', 'head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/roster-inputs?month=2027-01')->assertForbidden();
            $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => []])->assertForbidden();
        }

        $this->actingAs($this->user('head_nurse'));
        $this->getJson('/api/roster-inputs?month=2027-01')->assertOk();
        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => []])->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_invalid_month_or_entries_are_rejected_without_changing_saved_data(): void
    {
        $employee = $this->employee();
        $this->save([['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'C']]);

        foreach (['2027-1', '2027-13', 'not-a-month'] as $month) {
            $this->getJson("/api/roster-inputs?month={$month}")->assertUnprocessable();
            $this->putJson("/api/roster-inputs?month={$month}", ['entries' => []])->assertUnprocessable();
        }

        $invalidEntries = [
            [['employee_id' => $employee->id, 'date' => '2027-01-32', 'mark' => 'C']],
            [['employee_id' => $employee->id, 'date' => '2027-02-01', 'mark' => 'C']],
            [['employee_id' => 999999, 'date' => '2027-01-12', 'mark' => 'C']],
            [['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'I']],
            [
                ['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'C'],
                ['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'PD'],
            ],
        ];
        foreach ($invalidEntries as $entries) {
            $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => $entries])->assertUnprocessable();
        }
        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => ['malformed']])->assertUnprocessable();
        $this->getJson('/api/roster-inputs?month=2027-01')->assertJsonPath('data.0.mark', 'C');
    }

    public function test_month_replacement_erase_and_adjacent_month_isolation_persist(): void
    {
        $employee = $this->employee();
        $otherEmployee = $this->employee();
        $this->save([
            ['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'C'],
            ['employee_id' => $employee->id, 'date' => '2027-02-12', 'mark' => 'L'],
            ['employee_id' => $otherEmployee->id, 'date' => '2027-01-12', 'mark' => 'PN'],
        ]);

        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => [
            ['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'PA'],
        ]])->assertOk()->assertJsonPath('data.0.mark', 'PA');
        $this->getJson('/api/roster-inputs?month=2027-01')->assertOk()->assertExactJson(['data' => [['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'PA']]]);
        $this->getJson('/api/roster-inputs?month=2027-02')->assertOk()->assertJsonPath('data.0.mark', 'L');

        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => []])->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('/api/roster-inputs?month=2027-02')->assertOk()->assertJsonPath('data.0.mark', 'L');
    }

    public function test_failed_persistence_rolls_back_the_previous_month_set(): void
    {
        $employee = $this->employee();
        $this->save([['employee_id' => $employee->id, 'date' => '2027-01-12', 'mark' => 'C']]);
        DB::unprepared("CREATE FUNCTION reject_roster_input_test() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'forced roster input failure'; END; $$");
        DB::unprepared('CREATE TRIGGER reject_roster_input_test BEFORE INSERT ON roster_inputs FOR EACH ROW EXECUTE FUNCTION reject_roster_input_test()');

        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => [
            ['employee_id' => $employee->id, 'date' => '2027-01-13', 'mark' => 'L'],
        ]])->assertServerError();

        DB::unprepared('DROP TRIGGER reject_roster_input_test ON roster_inputs');
        DB::unprepared('DROP FUNCTION reject_roster_input_test()');
        $this->getJson('/api/roster-inputs?month=2027-01')->assertOk()->assertJsonPath('data.0.date', '2027-01-12')->assertJsonPath('data.0.mark', 'C');
    }

    public function test_database_enforces_mark_allowlist_and_employee_date_uniqueness(): void
    {
        $employee = $this->employee();
        $base = ['employee_id' => $employee->id, 'roster_date' => '2027-01-12', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()];
        DB::table('roster_inputs')->insert($base);

        try {
            DB::transaction(fn () => DB::table('roster_inputs')->insert($base + ['mark' => 'I']));
            $this->fail('The employee/date unique constraint should reject a second mark.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertSame(1, DB::table('roster_inputs')->where('employee_id', $employee->id)->count());
        }

        try {
            DB::transaction(fn () => DB::table('roster_inputs')->insert(['employee_id' => $employee->id, 'roster_date' => '2027-01-13', 'mark' => 'I', 'created_at' => now(), 'updated_at' => now()]));
            $this->fail('The allowed mark check should reject I.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertSame(1, DB::table('roster_inputs')->where('employee_id', $employee->id)->count());
        }

        $index = collect(DB::select("SELECT indexdef FROM pg_indexes WHERE tablename = 'roster_inputs'"))->pluck('indexdef')->implode("\n");
        $this->assertStringContainsString('roster_date', $index);
    }

    private function save(array $entries): void
    {
        $headNurse = $this->user('head_nurse');
        foreach (collect($entries)->groupBy(fn (array $entry): string => substr($entry['date'], 0, 7)) as $month => $monthEntries) {
            $this->actingAs($headNurse)
                ->putJson("/api/roster-inputs?month={$month}", ['entries' => $monthEntries->values()->all()])->assertOk();
        }
    }

    private function employee(): Employee
    {
        $user = $this->user('employee');
        return Employee::query()->create([
            'user_id' => $user->id,
            'professional_role_id' => DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'),
        ]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();
        return $user;
    }
}
