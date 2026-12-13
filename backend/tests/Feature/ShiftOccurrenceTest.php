<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\UnavailableCalendarClassificationProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftOccurrenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-12-13 12:00:00');
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = in_array(date('N', strtotime($date)), ['6', '7'], true) ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => [
                    'classification' => 'hospital_closure',
                    'underlying_day_class' => $dayClass,
                    'is_public_holiday' => false,
                    'public_holiday_name' => null,
                    'closure' => ['is_closed' => true],
                    'automatic_generation_allowed' => false,
                ]];
            }
        });
    }

    public function test_manual_normal_shift_can_be_created_during_a_closure_using_the_underlying_day_pattern(): void
    {
        $headNurse = $this->user('head_nurse');

        $response = $this->actingAs($headNurse)->postJson('/api/shifts', [
            'date' => '2026-12-14',
            'shift_code' => 'weekday_night',
        ])->assertCreated();

        $response->assertJsonPath('data.roster_date', '2026-12-14')
            ->assertJsonPath('data.shift_code', 'weekday_night')
            ->assertJsonPath('data.end_date', '2026-12-15')
            ->assertJsonPath('data.calendar.closure.is_closed', true);
    }

    public function test_duplicate_dated_shift_occurrence_is_rejected(): void
    {
        $headNurse = $this->user('head_nurse');
        $payload = ['date' => '2026-12-14', 'shift_code' => 'weekday_morning'];
        $this->actingAs($headNurse)->postJson('/api/shifts', $payload)->assertCreated();
        $this->postJson('/api/shifts', $payload)->assertStatus(409);
    }

    public function test_month_response_includes_calendar_metadata_from_the_provider(): void
    {
        $response = $this->actingAs($this->user('head_nurse'))->getJson('/api/shifts?month=2026-12')->assertOk();

        $response->assertJsonPath('data', [])
            ->assertJsonPath('meta.calendar.0.date', '2026-12-01')
            ->assertJsonPath('meta.calendar.0.underlying_day_class', 'weekday')
            ->assertJsonPath('meta.calendar.0.closure.is_closed', true);
    }

    public function test_patch_shift_cannot_bypass_configuration_with_custom_requirements(): void
    {
        $headNurse = $this->user('head_nurse');
        $occurrence = $this->actingAs($headNurse)->postJson('/api/shifts', ['date' => '2026-12-14', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');

        $this->patchJson("/api/shifts/{$occurrence}", [
            'date' => '2026-12-15',
            'shift_code' => 'weekday_morning',
            'requirements' => [],
        ])->assertUnprocessable();
    }

    public function test_post_shift_rejects_custom_staffing_requirements(): void
    {
        $this->actingAs($this->user('head_nurse'))->postJson('/api/shifts', [
            'date' => '2026-12-14',
            'shift_code' => 'weekday_morning',
            'requirements' => [],
        ])->assertUnprocessable();
    }

    public function test_published_occurrences_cannot_be_edited(): void
    {
        $headNurse = $this->user('head_nurse');
        $id = $this->actingAs($headNurse)->postJson('/api/shifts', ['date' => '2026-12-14', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');
        DB::table('shift_occurrences')->where('id', $id)->update(['status' => 'published']);

        $this->patchJson("/api/shifts/{$id}", ['date' => '2026-12-15', 'shift_code' => 'weekday_morning'])->assertStatus(409);
    }

    public function test_occurrence_routes_fail_explicitly_when_calendar_classification_is_unavailable(): void
    {
        $this->app->bind(CalendarClassificationProvider::class, UnavailableCalendarClassificationProvider::class);

        $this->actingAs($this->user('head_nurse'))->getJson('/api/shifts?month=2026-12')->assertStatus(503);
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
