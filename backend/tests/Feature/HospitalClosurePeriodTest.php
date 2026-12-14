<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HospitalClosurePeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_closure_period_uses_inclusive_start_and_end_dates(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-02', 'end_date' => '2027-01-04'])->assertCreated();
        $calendar = $this->getJson('/api/shifts?month=2027-01')->assertOk()->json('meta.calendar');
        $closed = collect($calendar)->where('closure.is_closed', true)->pluck('date')->all();

        $this->assertSame(['2027-01-02', '2027-01-03', '2027-01-04'], $closed);
    }

    public function test_multiple_non_overlapping_closure_periods_per_year_are_allowed(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-01', 'end_date' => '2027-01-02'])->assertCreated();
        $this->postJson('/api/hospital-closure-periods', ['start_date' => '2027-12-30', 'end_date' => '2028-01-02'])->assertCreated();
        $this->getJson('/api/hospital-closure-periods?year=2027')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_closure_period_rejects_end_before_start(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-03', 'end_date' => '2027-01-02'])->assertUnprocessable();
    }

    public function test_closure_routes_require_an_authenticated_head_nurse(): void
    {
        $this->getJson('/api/hospital-closure-periods?year=2027')->assertUnauthorized();
        $this->actingAs($this->user('employee'))->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-01', 'end_date' => '2027-01-02'])->assertForbidden();
    }

    public function test_closure_period_rejects_overlaps_including_shared_boundary_date(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-01', 'end_date' => '2027-01-05'])->assertCreated();
        $this->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-05', 'end_date' => '2027-01-07'])->assertUnprocessable();
    }

    public function test_overlapping_closure_update_is_rejected_without_changing_saved_periods(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-01', 'end_date' => '2027-01-05'])->assertCreated();
        $secondId = $this->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-10', 'end_date' => '2027-01-15'])->assertCreated()->json('data.id');
        $this->patchJson("/api/hospital-closure-periods/{$secondId}", ['start_date' => '2027-01-05', 'end_date' => '2027-01-15'])->assertUnprocessable();
        $this->assertSame('2027-01-10', DB::table('hospital_closure_periods')->where('id', $secondId)->value('start_date'));
    }

    public function test_closure_create_warns_when_existing_occurrences_intersect(): void
    {
        $this->actingAs($this->user())->postJson('/api/shifts', ['date' => '2027-01-03', 'shift_code' => 'weekend_morning'])->assertCreated();
        $this->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-03', 'end_date' => '2027-01-04'])->assertCreated()->assertJsonPath('warnings.0.date', '2027-01-03');
    }

    public function test_closure_edit_warns_when_existing_occurrences_intersect(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-01', 'end_date' => '2027-01-02'])->assertCreated();
        $this->actingAs($this->user())->postJson('/api/shifts', ['date' => '2027-01-03', 'shift_code' => 'weekend_morning'])->assertCreated();
        $id = DB::table('hospital_closure_periods')->value('id');
        $this->patchJson("/api/hospital-closure-periods/{$id}", ['start_date' => '2027-01-03', 'end_date' => '2027-01-04'])->assertOk()->assertJsonPath('warnings.0.date', '2027-01-03');
    }

    public function test_closure_changes_do_not_modify_existing_or_published_occurrences(): void
    {
        $this->actingAs($this->user())->postJson('/api/shifts', ['date' => '2027-01-03', 'shift_code' => 'weekend_morning'])->assertCreated();
        DB::table('shift_occurrences')->where('roster_date', '2027-01-03')->update(['status' => 'published']);
        $version = DB::table('shift_occurrences')->where('roster_date', '2027-01-03')->value('shift_definition_version_id');
        $this->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-03', 'end_date' => '2027-01-04'])->assertCreated();
        $this->assertSame($version, DB::table('shift_occurrences')->where('roster_date', '2027-01-03')->value('shift_definition_version_id'));
        $this->assertSame('published', DB::table('shift_occurrences')->where('roster_date', '2027-01-03')->value('status'));
    }

    public function test_closure_takes_priority_over_holiday_weekend_and_weekday_for_generation(): void
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = 'head_nurse';
        $user->save();
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([['date' => '2027-01-01', 'name' => 'New Year', 'countryCode' => 'RO', 'nationalHoliday' => true, 'holidayTypes' => ['Public']]])]);
        $this->actingAs($user)->getJson('/api/shifts?month=2027-01')->assertOk();
        $this->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-01', 'end_date' => '2027-01-01'])->assertCreated();
        $day = collect($this->getJson('/api/shifts?month=2027-01')->assertOk()->json('meta.calendar'))->firstWhere('date', '2027-01-01');
        $this->assertSame('hospital_closure', $day['classification']);
        $this->assertSame('weekend_holiday', $day['underlying_day_class']);
        $this->assertTrue($day['is_public_holiday']);
        $this->assertFalse($day['automatic_generation_allowed']);
    }

    public function test_closure_date_disallows_automatic_generation(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-04', 'end_date' => '2027-01-04'])->assertCreated();
        $day = collect($this->getJson('/api/shifts?month=2027-01')->assertOk()->json('meta.calendar'))->firstWhere('date', '2027-01-04');
        $this->assertFalse($day['automatic_generation_allowed']);
    }

    public function test_manual_shift_remains_allowed_during_closure_and_uses_underlying_day_pattern(): void
    {
        $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-04', 'end_date' => '2027-01-04'])->assertCreated();
        $this->postJson('/api/shifts', ['date' => '2027-01-04', 'shift_code' => 'weekday_morning'])->assertCreated()->assertJsonPath('data.shift_code', 'weekday_morning');
    }

    public function test_closure_period_can_be_deleted(): void
    {
        $id = $this->actingAs($this->user())->postJson('/api/hospital-closure-periods', ['start_date' => '2027-01-04', 'end_date' => '2027-01-04'])->assertCreated()->json('data.id');

        $this->deleteJson("/api/hospital-closure-periods/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('hospital_closure_periods', ['id' => $id]);
    }

    private function user(string $role = 'head_nurse'): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([])]);

        return $user;
    }
}
