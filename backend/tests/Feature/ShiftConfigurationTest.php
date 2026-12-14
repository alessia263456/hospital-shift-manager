<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CalendarClassificationProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftConfigurationTest extends TestCase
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
                return ['day_class' => 'weekday', 'metadata' => ['classification' => 'weekday', 'underlying_day_class' => 'weekday']];
            }
        });
    }

    public function test_default_configuration_contains_all_five_d010_patterns_with_exact_times_and_counts(): void
    {
        $headNurse = $this->user('head_nurse');

        $response = $this->actingAs($headNurse)->getJson('/api/shift-definitions')->assertOk();

        $this->assertSame(['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'], collect($response->json('data'))->pluck('code')->all());
        $this->assertSame('După-amiază lucrătoare', collect($response->json('data'))->firstWhere('code', 'weekday_afternoon')['name']);
        $this->assertSame([
            ['starts_local' => '07:00:00', 'ends_local' => '15:00:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false, 'day_class' => 'weekday'],
            ['starts_local' => '15:00:00', 'ends_local' => '23:00:00', 'ends_next_day' => false, 'shift_period' => 'afternoon', 'is_night' => false, 'day_class' => 'weekday'],
            ['starts_local' => '23:00:00', 'ends_local' => '07:00:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true, 'day_class' => 'weekday'],
            ['starts_local' => '07:00:00', 'ends_local' => '19:00:00', 'ends_next_day' => false, 'shift_period' => 'morning', 'is_night' => false, 'day_class' => 'weekend_holiday'],
            ['starts_local' => '19:00:00', 'ends_local' => '07:00:00', 'ends_next_day' => true, 'shift_period' => 'night', 'is_night' => true, 'day_class' => 'weekend_holiday'],
        ], collect($response->json('data'))->map(fn (array $definition): array => collect($definition)->only(['starts_local', 'ends_local', 'ends_next_day', 'shift_period', 'is_night', 'day_class'])->all())->all());
        $countSets = collect($response->json('data'))->map(fn (array $definition): array => collect($definition['requirements'])->mapWithKeys(fn (array $requirement): array => [$requirement['role_code'] => $requirement['required_count']])->filter(fn (int $count): bool => $count > 0)->sortKeys()->all())->all();
        $this->assertSame([
            ['asistent-medical' => 3, 'asistenta-sefa' => 1, 'brancardier' => 1, 'ingrijitor' => 1, 'registrator' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
        ], $countSets);
    }

    public function test_configuration_requires_authenticated_head_nurse(): void
    {
        $this->getJson('/api/shift-definitions')->assertUnauthorized();

        foreach (['employee', 'head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/shift-definitions')->assertForbidden();
            $this->putJson('/api/shift-definitions', ['definitions' => []])->assertForbidden();
        }
    }

    public function test_configuration_returns_existing_roles_qualifications_and_numbered_places(): void
    {
        $response = $this->actingAs($this->user('head_nurse'))->getJson('/api/shift-definitions')->assertOk();

        $this->assertContains('brancardier', collect($response->json('meta.professional_roles'))->pluck('code')->all());
        $morning = collect($response->json('data'))->firstWhere('code', 'weekday_morning');
        $brancardier = collect($morning['requirements'])->firstWhere('role_code', 'brancardier');
        $this->assertSame([['number' => 1]], $brancardier['places']);
        $this->assertIsArray($brancardier['qualifications']);
    }

    public function test_infirmier_and_ingrijitor_share_one_editable_requirement_and_either_role_is_eligible(): void
    {
        $this->actingAs($this->user('head_nurse'));
        $initial = $this->getJson('/api/shift-definitions')->assertOk();
        $morning = collect($initial->json('data'))->firstWhere('code', 'weekday_morning');
        $shared = collect($morning['requirements'])->firstWhere('role_code', 'ingrijitor');
        $this->assertSame('Infirmier/Îngrijitor', $shared['role_name']);
        $this->assertSame(['infirmier', 'ingrijitor'], $shared['eligible_role_codes']);
        $this->assertCount(1, collect($morning['requirements'])->whereIn('role_code', ['infirmier', 'ingrijitor']));

        $this->putJson('/api/shift-definitions', ['definitions' => $this->definitions(['weekday_morning' => ['ingrijitor' => 3]])])->assertOk();
        $saved = collect($this->getJson('/api/shift-definitions')->json('data'))->firstWhere('code', 'weekday_morning');
        $this->assertSame(3, collect($saved['requirements'])->firstWhere('role_code', 'ingrijitor')['required_count']);
        $this->assertSame(3, DB::table('shift_staffing_requirements')->join('professional_roles', 'professional_roles.id', '=', 'shift_staffing_requirements.professional_role_id')->where('professional_roles.code', 'ingrijitor')->where('shift_staffing_requirements.shift_definition_version_id', $saved['version']['id'])->value('required_count'));
        $this->assertSame(0, DB::table('shift_staffing_requirements')->join('professional_roles', 'professional_roles.id', '=', 'shift_staffing_requirements.professional_role_id')->where('professional_roles.code', 'infirmier')->where('shift_staffing_requirements.shift_definition_version_id', $saved['version']['id'])->count());

        $occurrence = $this->postJson('/api/shifts', ['date' => '2027-01-05', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data');
        $place = collect($occurrence['staffing_requirements'])->firstWhere('role_code', 'ingrijitor');
        $this->assertSame(['infirmier', 'ingrijitor'], $place['eligible_role_codes']);
        $this->assertCount(3, $place['places']);
    }

    public function test_existing_infirmier_and_ingrijitor_counts_are_combined_without_rewriting_history(): void
    {
        $this->actingAs($this->user('head_nurse'));
        $definitionId = DB::table('shift_definitions')->where('code', 'weekday_morning')->value('id');
        $versionId = DB::table('shift_definition_versions')->where('shift_definition_id', $definitionId)->value('id');
        $infirmierId = DB::table('professional_roles')->where('code', 'infirmier')->value('id');
        DB::table('shift_staffing_requirements')->where('shift_definition_version_id', $versionId)->where('professional_role_id', $infirmierId)->update(['required_count' => 2]);

        $configuration = collect($this->getJson('/api/shift-definitions')->json('data'))->firstWhere('code', 'weekday_morning');
        $shared = collect($configuration['requirements'])->firstWhere('role_code', 'ingrijitor');
        $this->assertSame(3, $shared['required_count']);
        $this->assertCount(1, collect($configuration['requirements'])->whereIn('role_code', ['infirmier', 'ingrijitor']));

        $historical = $this->postJson('/api/shifts', ['date' => '2026-12-30', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data');
        $this->putJson('/api/shift-definitions', ['definitions' => $this->definitions()])->assertOk();
        $stillHistorical = collect($this->getJson('/api/shifts?month=2026-12')->json('data'))->firstWhere('id', $historical['id']);
        $this->assertCount(2, collect($stillHistorical['staffing_requirements'])->whereIn('role_code', ['infirmier', 'ingrijitor']));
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

    public function test_head_doctor_cannot_be_staffed_and_substitute_qualifications_are_employee_only(): void
    {
        $this->actingAs($this->user('head_nurse'));
        $doctor = $this->definitions(['weekday_morning' => ['medic-sef' => 1]]);
        $this->putJson('/api/shift-definitions', ['definitions' => $doctor])->assertUnprocessable();

        $qualifications = $this->definitions();
        $qualifications[0]['requirements'][0]['qualification_codes'] = ['head_nurse_substitute'];
        $this->putJson('/api/shift-definitions', ['definitions' => $qualifications])->assertUnprocessable();
    }

    public function test_invalid_count_role_qualification_or_definition_rolls_back_the_entire_save(): void
    {
        $this->actingAs($this->user('head_nurse'))->getJson('/api/shift-definitions')->assertOk();
        $initialVersions = DB::table('shift_definition_versions')->count();

        $definitions = $this->definitions(['weekday_morning' => ['unknown-role' => 1]]);
        $this->actingAs($this->user('head_nurse'))->putJson('/api/shift-definitions', ['definitions' => $definitions])->assertUnprocessable();

        $fixedPatternEdit = $this->definitions();
        $fixedPatternEdit[0]['starts_local'] = '08:00';
        $this->putJson('/api/shift-definitions', ['definitions' => $fixedPatternEdit])->assertUnprocessable();

        $unknownQualification = $this->definitions();
        $unknownQualification[0]['requirements'][0]['qualification_codes'] = ['not-in-catalogue'];
        $this->putJson('/api/shift-definitions', ['definitions' => $unknownQualification])->assertUnprocessable();

        $stringCount = $this->definitions(['weekday_morning' => ['ingrijitor' => '2']]);
        $this->putJson('/api/shift-definitions', ['definitions' => $stringCount])->assertUnprocessable();

        $unrepresentableCount = $this->definitions(['weekday_morning' => ['ingrijitor' => 32768]]);
        $this->putJson('/api/shift-definitions', ['definitions' => $unrepresentableCount])->assertUnprocessable();

        $this->assertSame($initialVersions, DB::table('shift_definition_versions')->count());
    }

    public function test_repeated_saves_preserve_version_history_and_select_latest_month_version(): void
    {
        $headNurse = $this->user('head_nurse');
        $this->actingAs($headNurse)->putJson('/api/shift-definitions', ['definitions' => $this->definitions()])->assertOk();
        $first = DB::table('shift_definition_versions')->where('effective_from', '2027-01-01')->max('version_number');

        $this->putJson('/api/shift-definitions', ['definitions' => $this->definitions(['weekday_morning' => ['ingrijitor' => 2]])])->assertOk();
        $this->assertSame($first + 1, DB::table('shift_definition_versions')->where('effective_from', '2027-01-01')->max('version_number'));
        $definitionId = DB::table('shift_definitions')->where('code', 'weekday_morning')->value('id');
        $this->assertSame(2, DB::table('shift_definition_versions')->where('shift_definition_id', $definitionId)->where('effective_from', '2027-01-01')->count());
        $latest = collect($this->getJson('/api/shift-definitions')->json('data'))->firstWhere('code', 'weekday_morning');
        $this->assertSame(2, collect($latest['requirements'])->firstWhere('role_code', 'ingrijitor')['required_count']);
    }

    public function test_configuration_save_updates_affected_drafts_and_preserves_matching_place_ids(): void
    {
        $headNurse = $this->user('head_nurse');
        $draftId = $this->actingAs($headNurse)->postJson('/api/shifts', ['date' => '2027-01-05', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');
        $publishedId = $this->postJson('/api/shifts', ['date' => '2027-01-06', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');
        $outsideId = $this->postJson('/api/shifts', ['date' => '2026-12-31', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');
        DB::table('shift_occurrences')->where('id', $publishedId)->update(['status' => 'published']);
        $matchingPlaceId = DB::table('shift_occurrence_places')->where('shift_occurrence_id', $draftId)->where('professional_role_id', DB::table('professional_roles')->where('code', 'ingrijitor')->value('id'))->value('id');
        $oldVersionId = DB::table('shift_occurrences')->where('id', $draftId)->value('shift_definition_version_id');

        $definitions = $this->definitions(['weekday_morning' => ['ingrijitor' => 2]]);
        $this->putJson('/api/shift-definitions', ['definitions' => $definitions])->assertOk();

        $this->assertNotSame($oldVersionId, DB::table('shift_occurrences')->where('id', $draftId)->value('shift_definition_version_id'));
        $placeIds = DB::table('shift_occurrence_places')->where('shift_occurrence_id', $draftId)->where('professional_role_id', DB::table('professional_roles')->where('code', 'ingrijitor')->value('id'))->orderBy('place_number')->pluck('id')->all();
        $this->assertSame($matchingPlaceId, $placeIds[0]);
        $this->assertCount(2, $placeIds);
        $this->assertSame($oldVersionId, DB::table('shift_occurrences')->where('id', $publishedId)->value('shift_definition_version_id'));
        $this->assertSame($oldVersionId, DB::table('shift_occurrences')->where('id', $outsideId)->value('shift_definition_version_id'));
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
            $definition = ['code' => $definition['code'], 'requirements' => collect($counts)->map(fn ($count, string $role): array => ['role_code' => $role, 'required_count' => $count, 'qualification_codes' => []])->values()->all()];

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
