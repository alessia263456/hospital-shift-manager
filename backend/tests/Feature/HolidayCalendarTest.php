<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CalendarClassificationProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_holiday_import_filters_to_national_public_ro_entries(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([
            $this->holiday('2027-01-01', 'New Year', true, ['Public']),
            $this->holiday('2027-01-02', 'Regional', false, ['Public']),
            $this->holiday('2027-01-03', 'Bank only', true, ['Bank']),
            $this->holiday('2027-01-04', 'Wrong country', true, ['Public'], 'US'),
        ])]);

        $this->assertSame(0, Artisan::call('calendar:refresh-holidays', ['year' => 2027]), Artisan::output());

        $this->assertSame(['2027-01-01'], DB::table('legal_holidays')->orderBy('holiday_date')->pluck('holiday_date')->all());
    }

    public function test_holiday_import_includes_romania_statutory_and_orthodox_movable_dates_for_2026_and_2027(): void
    {
        $datesByYear = [2026 => ['2026-04-10', '2026-04-12', '2026-04-13'], 2027 => ['2027-04-30', '2027-05-02', '2027-05-03']];
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::sequence()
            ->push(array_map(fn (string $date): array => $this->holiday($date, 'Public Holiday', true, ['Public']), $datesByYear[2026]))
            ->push(array_map(fn (string $date): array => $this->holiday($date, 'Public Holiday', true, ['Public']), $datesByYear[2027]))]);
        foreach ($datesByYear as $year => $dates) {
            $this->assertSame(0, Artisan::call('calendar:refresh-holidays', ['year' => $year]));
            $this->assertSame($dates, DB::table('legal_holidays')->whereYear('holiday_date', $year)->orderBy('holiday_date')->pluck('holiday_date')->all());
        }
    }

    public function test_two_public_holidays_on_one_date_keep_both_names(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([
            $this->holiday('2026-06-01', "Children's Day", true, ['Public']),
            $this->holiday('2026-06-01', 'Whit Monday', true, ['Public']),
        ])]);

        $this->assertSame(0, Artisan::call('calendar:refresh-holidays', ['year' => 2026]), Artisan::output());
        $this->assertSame(1, DB::table('legal_holidays')->where('holiday_date', '2026-06-01')->count());
        $this->assertSame('Ziua Copilului / A doua zi de Rusalii', app(CalendarClassificationProvider::class)->forDate('2026-06-01')['metadata']['public_holiday_name']);
    }

    public function test_missing_romanian_translation_uses_provider_name_without_changing_classification(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([$this->holiday('2027-01-01', 'New Year’s Day', true, ['Public'])])]);
        $this->assertSame(0, Artisan::call('calendar:refresh-holidays', ['year' => 2027]));

        $calendar = app(CalendarClassificationProvider::class)->forDate('2027-01-01');
        $this->assertSame('weekend_holiday', $calendar['day_class']);
        $this->assertSame('public_holiday', $calendar['metadata']['classification']);
        $this->assertSame('New Year’s Day', $calendar['metadata']['public_holiday_name']);
    }

    public function test_refresh_failure_preserves_last_successful_holiday_year(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::sequence()->push([$this->holiday('2027-01-01', 'New Year', true, ['Public'])])->push([], 503)]);
        $this->assertSame(0, Artisan::call('calendar:refresh-holidays', ['year' => 2027]));
        $this->assertSame(1, Artisan::call('calendar:refresh-holidays', ['year' => 2027]));

        $this->assertSame(1, DB::table('legal_holidays')->whereYear('holiday_date', 2027)->count());
        $this->assertSame('public_holiday', app(CalendarClassificationProvider::class)->forDate('2027-01-01')['metadata']['classification']);
    }

    public function test_unknown_or_unavailable_holiday_data_never_defaults_to_weekday(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([], 503)]);

        $this->actingAs($this->user())->getJson('/api/shifts?month=2027-01')->assertStatus(503);
    }

    public function test_invalid_holiday_response_does_not_replace_local_year(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::sequence()->push([$this->holiday('2027-01-01', 'New Year', true, ['Public'])])->push([['date' => 'not-a-date']])]);
        $this->assertSame(0, Artisan::call('calendar:refresh-holidays', ['year' => 2027]));
        $this->assertSame(1, Artisan::call('calendar:refresh-holidays', ['year' => 2027]));

        $this->assertSame('New Year', DB::table('legal_holidays')->where('holiday_date', '2027-01-01')->value('provider_name'));
    }

    public function test_holiday_year_is_loaded_once_and_shift_reads_use_local_data(): void
    {
        Http::fake(['https://nagerholidays.com/api/v4/Holidays/RO/*' => Http::response([$this->holiday('2027-01-01', 'New Year', true, ['Public'])])]);
        $this->actingAs($this->user())->getJson('/api/shifts?month=2027-01')->assertOk();
        $this->getJson('/api/shifts?month=2027-01')->assertOk();

        Http::assertSentCount(1);
    }

    private function holiday(string $date, string $name, bool $national, array $types, string $country = 'RO'): array
    {
        return ['date' => $date, 'name' => $name, 'countryCode' => $country, 'nationalHoliday' => $national, 'holidayTypes' => $types];
    }

    private function user(): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = 'head_nurse';
        $user->save();

        return $user;
    }
}
