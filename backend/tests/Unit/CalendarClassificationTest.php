<?php

namespace Tests\Unit;

use App\Services\CalendarClassificationProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalendarClassificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::fake(['nagerholidays.com/*' => Http::response([])]);
    }

    public function test_weekday_and_weekend_dates_select_the_matching_shift_patterns(): void
    {
        Http::fake(['nagerholidays.com/*' => Http::response([])]);
        $this->actingAs($this->headNurse())->getJson('/api/shifts?month=2027-01')->assertOk();
        $calendar = app(CalendarClassificationProvider::class);

        $this->assertSame('weekday', $calendar->forDate('2027-01-04')['day_class']);
        $this->assertSame('weekend_holiday', $calendar->forDate('2027-01-02')['day_class']);
    }

    public function test_public_holiday_on_a_weekday_selects_the_weekend_holiday_patterns(): void
    {
        Http::fake(['nagerholidays.com/*' => Http::response([['date' => '2027-01-01', 'name' => 'New Year', 'countryCode' => 'RO', 'nationalHoliday' => true, 'holidayTypes' => ['Public']]])]);
        $this->actingAs($this->headNurse())->getJson('/api/shifts?month=2027-01')->assertOk();

        $this->assertSame('weekend_holiday', app(CalendarClassificationProvider::class)->forDate('2027-01-01')['day_class']);
    }

    private function headNurse(): \App\Models\User
    {
        $user = \App\Models\User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = 'head_nurse';
        $user->save();

        return $user;
    }
}
