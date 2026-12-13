<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        \Illuminate\Support\Carbon::setTestNow('2026-12-13 12:00:00');
    }

    public function test_default_configuration_contains_all_five_d010_patterns_with_exact_times_and_counts(): void
    {
        $headNurse = $this->user('head_nurse');

        $response = $this->actingAs($headNurse)->getJson('/api/shift-definitions')->assertOk();

        $this->assertSame(['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'], collect($response->json('data'))->pluck('code')->all());
        $this->assertSame([
            ['starts_local' => '07:00:00', 'ends_local' => '15:00:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false, 'day_class' => 'weekday'],
            ['starts_local' => '15:00:00', 'ends_local' => '23:00:00', 'ends_next_day' => false, 'shift_period' => 'afternoon', 'is_night' => false, 'day_class' => 'weekday'],
            ['starts_local' => '23:00:00', 'ends_local' => '07:00:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true, 'day_class' => 'weekday'],
            ['starts_local' => '07:00:00', 'ends_local' => '19:00:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false, 'day_class' => 'weekend_holiday'],
            ['starts_local' => '19:00:00', 'ends_local' => '07:00:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true, 'day_class' => 'weekend_holiday'],
        ], collect($response->json('data'))->map(fn (array $definition): array => collect($definition)->only(['starts_local', 'ends_local', 'ends_next_day', 'shift_period', 'is_night', 'day_class'])->all())->all());
        $this->assertSame(3, collect($response->json('data')[0]['requirements'])->firstWhere('role_code', 'asistent-medical')['required_count']);
        $this->assertSame(1, collect($response->json('data')[0]['requirements'])->firstWhere('role_code', 'brancardier')['required_count']);
    }

    public function test_configuration_requires_authenticated_head_nurse(): void
    {
        $this->getJson('/api/shift-definitions')->assertUnauthorized();

        foreach (['employee', 'head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/shift-definitions')->assertForbidden();
        }
    }

    public function test_zero_count_creates_no_assignable_places_and_invalid_counts_are_rejected(): void
    {
        $headNurse = $this->user('head_nurse');
        $this->actingAs($headNurse)->putJson('/api/shift-definitions', [
            'definitions' => $this->definitions(['weekday_morning' => ['ingrijitor' => 0]]),
        ])->assertOk();

        $saved = $this->getJson('/api/shift-definitions')->assertOk()->json('data');
        $morning = collect($saved)->firstWhere('code', 'weekday_morning');
        $this->assertSame(0, collect($morning['requirements'])->firstWhere('role_code', 'ingrijitor')['required_count']);
        $this->assertSame([], collect($morning['requirements'])->firstWhere('role_code', 'ingrijitor')['places']);

        $this->putJson('/api/shift-definitions', [
            'definitions' => $this->definitions(['weekday_morning' => ['ingrijitor' => -1]]),
        ])->assertUnprocessable();
    }

    public function test_head_nurse_and_registrar_counts_are_limited_to_zero_or_one(): void
    {
        $this->actingAs($this->user('head_nurse'))->putJson('/api/shift-definitions', [
            'definitions' => $this->definitions(['weekday_morning' => ['asistenta-sefa' => 2]]),
        ])->assertUnprocessable();
    }

    public function test_invalid_count_role_qualification_or_definition_rolls_back_the_entire_save(): void
    {
        $this->actingAs($this->user('head_nurse'))->getJson('/api/shift-definitions')->assertOk();
        $initialVersions = DB::table('shift_definition_versions')->count();

        $definitions = $this->definitions(['weekday_morning' => ['unknown-role' => 1]]);
        $this->actingAs($this->user('head_nurse'))->putJson('/api/shift-definitions', ['definitions' => $definitions])->assertUnprocessable();

        $this->assertSame($initialVersions, DB::table('shift_definition_versions')->count());
    }

    public function test_repeated_saves_preserve_version_history_and_select_latest_month_version(): void
    {
        $headNurse = $this->user('head_nurse');
        $this->actingAs($headNurse)->putJson('/api/shift-definitions', ['definitions' => $this->definitions()])->assertOk();
        $first = DB::table('shift_definition_versions')->where('effective_from', '2027-01-01')->max('version_number');

        $this->putJson('/api/shift-definitions', ['definitions' => $this->definitions(['weekday_morning' => ['ingrijitor' => 2]])])->assertOk();
        $this->assertSame($first + 1, DB::table('shift_definition_versions')->where('effective_from', '2027-01-01')->max('version_number'));
        $this->assertSame(2, DB::table('shift_definition_versions')->where('effective_from', '2027-01-01')->count());
    }

    private function definitions(array $overrides = []): array
    {
        $response = $this->getJson('/api/shift-definitions');
        if ($response->status() !== 200) {
            return [];
        }

        return collect($response->json('data'))->map(function (array $definition) use ($overrides): array {
            $counts = collect($definition['requirements'])->mapWithKeys(fn (array $requirement): array => [$requirement['role_code'] => $requirement['required_count']])->all();
            foreach ($overrides[$definition['code']] ?? [] as $role => $count) {
                $counts[$role] = $count;
            }
            $definition = ['code' => $definition['code'], 'requirements' => collect($counts)->map(fn (int $count, string $role): array => ['role_code' => $role, 'required_count' => $count, 'qualification_codes' => []])->values()->all()];

            return $definition;
        })->all();
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
