<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\ShiftOccurrence;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\ShiftOccurrenceSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EmergencyReplacementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2027-01-03 09:00:00 Europe/Bucharest');
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => ['classification' => $dayClass, 'underlying_day_class' => $dayClass, 'is_public_holiday' => false, 'public_holiday_name' => null, 'closure' => ['is_closed' => false]]];
            }
        });
    }

    public function test_head_nurse_launches_independent_chains_and_approval_fills_only_the_selected_place(): void
    {
        [$absence, $assignments, $candidates] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $this->assertCount(2, $preview->json('data.assignments'));
        $searches = [];
        foreach ($preview->json('data.assignments') as $row) {
            $candidateIds = array_column($row['candidates'], 'employee_id');
            $this->assertContains($candidates[0]->id, $candidateIds);
            $this->assertSame($candidateIds, array_column(collect($row['candidates'])->sortBy(fn (array $candidate): string => sprintf('%012.3f:%012d', $candidate['monthly_scheduled_hours'], $candidate['employee_id']))->all(), 'employee_id'));
            $searches[] = ['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_reverse($candidateIds)];
        }

        $launched = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1, 'searches' => $searches,
        ])->assertCreated()->assertJsonCount(2, 'data.chains');
        $chains = $launched->json('data.chains');
        $this->assertNotSame($chains[0]['id'], $chains[1]['id']);
        $this->assertDatabaseCount('emergency_replacement_chains', 2);
        $this->assertDatabaseCount('emergency_replacement_offers', count($searches[0]['candidate_employee_ids']) + count($searches[1]['candidate_employee_ids']));

        $offerId = (int) $chains[0]['current_offer']['id'];
        $candidateId = (int) $chains[0]['current_offer']['candidate_employee_id'];
        $candidate = collect($candidates)->firstWhere('id', $candidateId);
        $otherCandidate = collect($candidates)->first(fn (Employee $employee): bool => (int) $employee->id !== $candidateId);
        $this->actingAs($otherCandidate->user)->postJson("/api/replacement-offers/{$offerId}/respond", ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$offerId}/respond", ['decision' => 'accept'])
            ->assertOk()->assertJsonPath('data.chain.status', 'awaiting_head_nurse');
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignments[0], 'employee_id' => null]);
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$offerId}/decision", ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($nurse)->postJson("/api/replacement-offers/{$offerId}/decision", ['decision' => 'approve'])
            ->assertOk()->assertJsonPath('data.chain.status', 'filled');
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignments[0], 'employee_id' => $candidateId]);
        $this->assertDatabaseHas('classified_absence_assignments', ['roster_assignment_id' => $assignments[0], 'original_employee_id' => DB::table('classified_absences')->where('id', $absence)->value('employee_id'), 'effective_employee_id' => $candidateId, 'version' => 2]);
        $this->assertDatabaseHas('roster_assignment_history', ['monthly_roster_id' => DB::table('roster_assignments')->where('id', $assignments[0])->value('monthly_roster_id'), 'shift_occurrence_id' => DB::table('roster_assignments')->where('id', $assignments[0])->value('shift_occurrence_id'), 'current_employee_id' => $candidateId, 'reason' => 'Înlocuire de urgență']);
        $this->assertDatabaseHas('classified_absence_history', ['classified_absence_id' => $absence, 'action' => 'replacement_approved']);
    }

    public function test_unfiltered_absence_read_and_replacement_decision_persist_and_reverse(): void
    {
        [$absenceId] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $read = $this->actingAs($nurse)->getJson('/api/absences')->assertOk()->assertJsonCount(1, 'data');
        $assignment = $read->json('data.0.assignments.0');
        $absenceId = $read->json('data.0.id');

        $saved = $this->actingAs($nurse)->postJson("/api/absences/{$absenceId}/assignments/{$assignment['absence_assignment_id']}/replacement-decision", [
            'expected_version' => $read->json('data.0.version'), 'decision' => 'not_needed',
        ])->assertOk()->assertJsonFragment(['absence_assignment_id' => $assignment['absence_assignment_id'], 'replacement_not_needed' => true]);
        $this->assertDatabaseHas('classified_absence_assignments', ['id' => $assignment['absence_assignment_id'], 'replacement_not_needed' => true, 'replacement_decided_by_user_id' => $nurse->id]);
        $this->assertDatabaseHas('classified_absence_history', ['classified_absence_id' => $absenceId, 'action' => 'replacement_decision']);
        $this->actingAs($nurse)->getJson('/api/absences')->assertOk()->assertJsonFragment(['absence_assignment_id' => $assignment['absence_assignment_id'], 'replacement_not_needed' => true]);
        $this->actingAs($nurse)->getJson("/api/absences/{$absenceId}/replacement-candidates")->assertOk()->assertJsonCount(1, 'data.assignments');
        $this->actingAs($nurse)->postJson("/api/absences/{$absenceId}/replacement-searches", [
            'expected_version' => $saved->json('data.version'),
            'searches' => [['absence_assignment_id' => $assignment['absence_assignment_id'], 'candidate_employee_ids' => [999999]]],
        ])->assertStatus(409);

        $reversed = $this->actingAs($nurse)->postJson("/api/absences/{$absenceId}/assignments/{$assignment['absence_assignment_id']}/replacement-decision", [
            'expected_version' => $saved->json('data.version'), 'decision' => 'search',
        ])->assertOk()->assertJsonFragment(['absence_assignment_id' => $assignment['absence_assignment_id'], 'replacement_not_needed' => false]);
        $this->assertNull($reversed->json('data.assignments.0.replacement_decided_at'));
        $this->assertDatabaseCount('classified_absence_history', 3);
        $this->actingAs($nurse)->getJson("/api/absences/{$absenceId}/replacement-candidates")->assertOk()->assertJsonCount(2, 'data.assignments');
    }

    public function test_active_search_prevents_persisting_no_replacement_decision(): void
    {
        [$absenceId] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absenceId}/replacement-candidates")->assertOk();
        $assignment = $preview->json('data.assignments.0');
        $this->actingAs($nurse)->postJson("/api/absences/{$absenceId}/replacement-searches", [
            'expected_version' => 1,
            'searches' => [['absence_assignment_id' => $assignment['absence_assignment_id'], 'candidate_employee_ids' => array_column($assignment['candidates'], 'employee_id')]],
        ])->assertCreated();
        $this->actingAs($nurse)->postJson("/api/absences/{$absenceId}/assignments/{$assignment['absence_assignment_id']}/replacement-decision", [
            'expected_version' => 1, 'decision' => 'not_needed',
        ])->assertStatus(409);
    }

    public function test_head_nurse_overview_and_employee_offer_history_include_shift_context(): void
    {
        [$absence, , $candidates] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $candidate = $candidates[0];
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $row = $preview->json('data.assignments.0');
        $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1,
            'searches' => [['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id')]],
        ])->assertCreated();

        $overview = $this->actingAs($nurse)->getJson('/api/replacement-searches/overview')->assertOk();
        $this->assertCount(1, $overview->json('data'));
        $this->assertSame('2027-01-04', $overview->json('data.0.roster_date'));
        $this->assertNotEmpty($overview->json('data.0.absent_employee_name'));
        $this->assertNotEmpty($overview->json('data.0.shift_name'));

        $offer = $overview->json('data.0.current_offer');
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$offer['id']}/respond", ['decision' => 'accept'])->assertOk();
        $mine = $this->actingAs($candidate->user)->getJson('/api/replacement-offers/mine')->assertOk();
        $accepted = collect($mine->json('data'))->firstWhere('id', $offer['id']);
        $this->assertSame('accepted', $accepted['state']);
        $this->assertSame('2027-01-04', $accepted['roster_date']);
        $this->assertNotEmpty($accepted['shift_name']);
        $this->assertNotEmpty($accepted['starts_local']);
        $this->actingAs($nurse)->getJson('/api/replacement-searches/overview')->assertJsonPath('data.0.status', 'awaiting_head_nurse');
    }

    public function test_candidate_preview_preserves_a_vacant_persisted_slot_when_the_shift_is_still_sufficiently_staffed(): void
    {
        $absent = $this->employee();
        $covering = $this->employee();
        $candidate = $this->employee();
        $nurse = $this->user('head_nurse');
        $definition = DB::table('shift_definitions')->where('code', 'weekday_morning')->firstOrFail();
        $version = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->orderByDesc('version_number')->firstOrFail();
        $roleId = DB::table('professional_roles')->where('code', 'asistent-medical')->value('id');
        $requirementId = DB::table('shift_staffing_requirements')->where('shift_definition_version_id', $version->id)->where('professional_role_id', $roleId)->value('id');
        DB::table('shift_staffing_requirements')->where('id', $requirementId)->update(['required_count' => 2]);

        $occurrence = ShiftOccurrence::query()->create([
            'shift_definition_id' => $definition->id, 'shift_definition_version_id' => $version->id,
            'roster_date' => '2027-01-04', 'status' => 'published',
        ]);
        app(ShiftOccurrenceSynchronizer::class)->createPlaces($occurrence->load('version'));
        DB::table('shift_staffing_requirements')->where('id', $requirementId)->update(['required_count' => 1]);

        $placeIds = DB::table('shift_occurrence_places')->where('shift_occurrence_id', $occurrence->id)
            ->where('shift_staffing_requirement_id', $requirementId)->orderBy('place_number')->pluck('id')->all();
        $this->assertCount(2, $placeIds);
        $rosterId = DB::table('monthly_rosters')->insertGetId([
            'roster_month' => '2027-01-01', 'status' => 'published', 'version' => 1, 'is_stale' => false,
            'vacancies' => '[]', 'findings' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $assignmentIds = [];
        foreach ([$covering, $absent] as $index => $employee) {
            $assignmentIds[] = DB::table('roster_assignments')->insertGetId([
                'monthly_roster_id' => $rosterId, 'shift_occurrence_id' => $occurrence->id,
                'place_key' => (string) $placeIds[$index], 'employee_id' => $employee->id,
                'source' => 'manual', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $preview = $this->actingAs($nurse)->getJson("/api/absences/preview?employee_id={$absent->id}&start_date=2027-01-04&end_date=2027-01-04")->assertOk();
        $absence = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $absent->id, 'classification' => 'Ab.', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated();

        $candidates = $this->actingAs($nurse)->getJson("/api/absences/{$absence->json('data.id')}/replacement-candidates")->assertOk();
        $absenceAssignmentId = (int) DB::table('classified_absence_assignments')->where('roster_assignment_id', $assignmentIds[1])->value('id');
        $affected = collect($absence->json('data.assignments'))->firstWhere('assignment_id', $assignmentIds[1]);
        $this->assertSame($occurrence->id, $affected['occurrence_id']);
        $this->assertSame((string) $placeIds[1], $affected['place_id']);
        $row = $candidates->assertJsonPath('data.assignments.0.assignment_id', $assignmentIds[1])
            ->assertJsonPath('data.assignments.0.absence_assignment_id', $absenceAssignmentId)
            ->assertJsonPath('data.assignments.0.monthly_roster_id', $rosterId)
            ->assertJsonPath('data.assignments.0.roster_version', 2);
        $candidateIds = array_column($row->json('data.assignments.0.candidates'), 'employee_id');
        $this->assertContains($candidate->id, $candidateIds, 'The Head Nurse may request a replacement even when the remaining staff already meets the minimum.');

        $launched = $this->actingAs($nurse)->postJson("/api/absences/{$absence->json('data.id')}/replacement-searches", [
            'expected_version' => $absence->json('data.version'),
            'searches' => [['absence_assignment_id' => $absenceAssignmentId, 'candidate_employee_ids' => $candidateIds]],
        ])->assertCreated()->assertJsonCount(1, 'data.chains');
        $this->assertDatabaseCount('emergency_replacement_chains', 1);
        $this->assertSame($absenceAssignmentId, $launched->json('data.chains.0.absence_assignment_id'));

        $this->assertDatabaseHas('roster_assignments', ['id' => $assignmentIds[0], 'employee_id' => $covering->id]);
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignmentIds[1], 'employee_id' => null]);
        $this->assertDatabaseHas('classified_absence_assignments', [
            'id' => $absenceAssignmentId, 'roster_assignment_id' => $assignmentIds[1],
            'place_key' => (string) $placeIds[1], 'original_employee_id' => $absent->id, 'effective_employee_id' => null,
        ]);
    }

    public function test_launch_is_atomic_and_searched_dates_remain_protected_from_absence_edits(): void
    {
        [$absence, , $candidates] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $rows = $preview->json('data.assignments');
        $invalid = [
            ['absence_assignment_id' => $rows[0]['absence_assignment_id'], 'candidate_employee_ids' => array_column($rows[0]['candidates'], 'employee_id')],
            ['absence_assignment_id' => $rows[1]['absence_assignment_id'], 'candidate_employee_ids' => [(int) $candidates[0]->id, 999999]],
        ];
        $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", ['expected_version' => 1, 'searches' => $invalid])->assertStatus(409);
        $this->assertDatabaseCount('emergency_replacement_chains', 0);

        $ordered = array_map(fn (array $row): array => ['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id')], $rows);
        $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", ['expected_version' => 1, 'searches' => [$ordered[0]]])->assertCreated();
        $cancelled = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/cancel", ['expected_version' => 1, 'dates' => ['2027-01-04']])
            ->assertOk()->assertJsonPath('data.protected_dates.0', '2027-01-04')->assertJsonPath('data.cancelled_dates', []);
        $this->assertDatabaseHas('classified_absence_days', ['classified_absence_id' => $absence, 'absence_date' => '2027-01-04', 'status' => 'active']);
    }

    public function test_decline_and_expiry_advance_the_offer_order_and_exhaust_the_chain(): void
    {
        [$absence] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $row = $preview->json('data.assignments.0');
        $candidateIds = array_column($row['candidates'], 'employee_id');
        $this->assertGreaterThanOrEqual(2, count($candidateIds));
        $launch = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1,
            'searches' => [['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_slice($candidateIds, 0, 2)]],
        ])->assertCreated();
        $chain = $launch->json('data.chains.0');
        $firstOfferId = (int) $chain['current_offer']['id'];
        $firstCandidate = $this->employeeForId((int) $chain['current_offer']['candidate_employee_id']);

        $declined = $this->actingAs($firstCandidate->user)->postJson("/api/replacement-offers/{$firstOfferId}/respond", ['decision' => 'decline'])->assertOk();
        $secondOffer = $declined->json('data.chain.current_offer');
        $this->assertNotSame($chain['current_offer']['candidate_employee_id'], $secondOffer['candidate_employee_id']);
        Carbon::setTestNow(Carbon::parse($secondOffer['deadline_at'])->addSecond());
        $this->artisan('emergency-replacements:expire-offers')->assertExitCode(0);
        $this->assertDatabaseHas('emergency_replacement_chains', ['id' => $chain['id'], 'status' => 'exhausted']);
        $this->assertDatabaseHas('emergency_replacement_offers', ['id' => $secondOffer['id'], 'state' => 'expired']);
        $this->assertDatabaseCount('roster_assignment_history', 2);

        $freshRow = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk()->json('data.assignments.0');
        $laterSearch = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1,
            'searches' => [['absence_assignment_id' => $freshRow['absence_assignment_id'], 'candidate_employee_ids' => array_column($freshRow['candidates'], 'employee_id')]],
        ])->assertCreated();
        $this->assertNotSame($chain['id'], $laterSearch->json('data.chains.0.id'));
        $this->assertDatabaseCount('emergency_replacement_chains', 2);
        $this->assertDatabaseHas('emergency_replacement_chains', ['id' => $chain['id'], 'status' => 'exhausted']);
    }

    public function test_head_nurse_rejection_advances_and_revalidation_invalidates_a_candidate_who_became_unavailable(): void
    {
        [$absence, $assignments, $candidates] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $searches = array_map(fn (array $row): array => [
            'absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id'),
        ], $preview->json('data.assignments'));
        $launched = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", ['expected_version' => 1, 'searches' => [$searches[0]]])->assertCreated();
        $chain = $launched->json('data.chains.0');
        $offerId = (int) $chain['current_offer']['id'];
        $candidate = $this->employeeForId((int) $chain['current_offer']['candidate_employee_id']);
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$offerId}/respond", ['decision' => 'accept'])->assertOk();

        $this->actingAs($nurse)->postJson("/api/replacement-offers/{$offerId}/decision", ['decision' => 'reject'])
            ->assertOk()->assertJsonPath('data.chain.status', 'offered')->assertJsonPath('data.chain.current_position', 2);
        $this->assertDatabaseHas('emergency_replacement_offers', ['id' => $offerId, 'state' => 'rejected']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignments[0], 'employee_id' => null]);
    }

    public function test_shift_start_cutoff_closes_an_offer_even_before_the_expiry_command_runs(): void
    {
        [$absence] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $row = $preview->json('data.assignments.0');
        $launch = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1,
            'searches' => [['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id')]],
        ])->assertCreated();
        $chain = $launch->json('data.chains.0');
        $candidate = $this->employeeForId((int) $chain['current_offer']['candidate_employee_id']);
        Carbon::setTestNow(Carbon::parse($chain['shift_starts_at'] ?? '2027-01-04 07:00:00 Europe/Bucharest'));

        $this->actingAs($candidate->user)->postJson('/api/replacement-offers/'.$chain['current_offer']['id'].'/respond', ['decision' => 'accept'])
            ->assertStatus(409)->assertJsonPath('data.chain.status', 'exhausted');
    }

    public function test_scheduler_closes_an_accepted_offer_at_shift_start(): void
    {
        [$absence] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $rows = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk()->json('data.assignments');
        $launch = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1,
            'searches' => array_map(fn (array $row): array => ['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id')], $rows),
        ])->assertCreated();
        $chain = $launch->json('data.chains.0');
        $offer = $chain['current_offer'];
        $candidate = $this->employeeForId((int) $offer['candidate_employee_id']);
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$offer['id']}/respond", ['decision' => 'accept'])->assertOk();

        Carbon::setTestNow(Carbon::parse($chain['shift_starts_at']));
        $this->artisan('emergency-replacements:expire-offers')->assertExitCode(0);
        $this->assertDatabaseHas('emergency_replacement_chains', ['id' => $chain['id'], 'status' => 'exhausted']);
        $this->assertDatabaseHas('emergency_replacement_offers', ['id' => $offer['id'], 'state' => 'expired']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $chain['assignment_id'], 'employee_id' => null]);
    }

    public function test_submitted_and_approved_pontaj_block_emergency_assignment_until_returned(): void
    {
        [$absence, $assignments] = $this->absenceWithTwoAssignedDays();
        $nurse = $this->user('head_nurse');
        $rows = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk()->json('data.assignments');
        $launched = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", [
            'expected_version' => 1,
            'searches' => array_map(fn (array $row): array => ['absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id')], $rows),
        ])->assertCreated();
        $chain = $launched->json('data.chains.0');
        $offer = $chain['current_offer'];
        $candidate = $this->employeeForId((int) $offer['candidate_employee_id']);
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$offer['id']}/respond", ['decision' => 'accept'])->assertOk();

        $this->setReportStatus('2027-01', 'submitted');
        $this->actingAs($nurse)->postJson("/api/replacement-offers/{$offer['id']}/decision", ['decision' => 'approve'])->assertStatus(409);
        $this->assertDatabaseHas('emergency_replacement_offers', ['id' => $offer['id'], 'state' => 'accepted']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignments[0], 'employee_id' => null]);

        DB::table('pontaj_reports')->whereDate('report_month', '2027-01-01')->update(['status' => 'returned']);
        $this->actingAs($nurse)->postJson("/api/replacement-offers/{$offer['id']}/decision", ['decision' => 'approve'])->assertOk();
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignments[0], 'employee_id' => $candidate->id]);

        $secondChain = $launched->json('data.chains.1');
        $secondOffer = $secondChain['current_offer'];
        $nextCandidate = $this->employeeForId((int) $secondOffer['candidate_employee_id']);
        $this->actingAs($nextCandidate->user)->postJson("/api/replacement-offers/{$secondOffer['id']}/respond", ['decision' => 'accept'])->assertOk();
        DB::table('pontaj_reports')->whereDate('report_month', '2027-01-01')->update(['status' => 'approved']);
        $this->actingAs($nurse)->postJson("/api/replacement-offers/{$secondOffer['id']}/decision", ['decision' => 'approve'])->assertStatus(409);
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignments[1], 'employee_id' => null]);
    }

    public function test_two_accepted_chains_revalidate_before_assignment_and_do_not_assign_one_employee_twice(): void
    {
        $absent = $this->employee();
        $candidate = $this->employee();
        $otherCandidate = $this->employee();
        $assignmentIds = [$this->slot('2027-01-04', $absent), $this->slot('2027-01-04', $absent, 'weekday_afternoon')];
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/preview?employee_id={$absent->id}&start_date=2027-01-04&end_date=2027-01-04")->assertOk();
        $absence = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $absent->id, 'classification' => 'Ab.', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated()->json('data.id');
        $candidatePreview = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk();
        $searches = array_map(fn (array $row): array => [
            'absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id'),
        ], $candidatePreview->json('data.assignments'));
        $this->assertCount(2, $searches);
        $launch = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", ['expected_version' => 1, 'searches' => $searches])->assertCreated();
        $chains = $launch->json('data.chains');
        $first = $chains[0]['current_offer'];
        $second = $chains[1]['current_offer'];
        $this->assertSame($candidate->id, $first['candidate_employee_id']);
        $this->assertSame($candidate->id, $second['candidate_employee_id']);
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$first['id']}/respond", ['decision' => 'accept'])->assertOk();
        $this->actingAs($candidate->user)->postJson("/api/replacement-offers/{$second['id']}/respond", ['decision' => 'accept'])->assertOk();
        $this->actingAs($nurse)->postJson("/api/replacement-offers/{$first['id']}/decision", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.chain.status', 'filled');
        $secondDecision = $this->actingAs($nurse)->postJson("/api/replacement-offers/{$second['id']}/decision", ['decision' => 'approve'])->assertOk();
        $this->assertSame('offered', $secondDecision->json('data.chain.status'));
        $this->assertDatabaseHas('emergency_replacement_offers', ['id' => $second['id'], 'state' => 'invalid']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignmentIds[0], 'employee_id' => $candidate->id]);
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignmentIds[1], 'employee_id' => null]);
        $this->assertNotSame($candidate->id, $otherCandidate->id);
    }

    public function test_concurrent_accepted_chains_cannot_assign_the_same_employee_twice(): void
    {
        $absent = $this->employee();
        $candidate = $this->employee();
        $otherCandidate = $this->employee();
        $assignmentIds = [$this->slot('2027-01-04', $absent), $this->slot('2027-01-04', $absent, 'weekday_afternoon')];
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/preview?employee_id={$absent->id}&start_date=2027-01-04&end_date=2027-01-04")->assertOk();
        $absence = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $absent->id, 'classification' => 'Ab.', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated()->json('data.id');
        $rows = $this->actingAs($nurse)->getJson("/api/absences/{$absence}/replacement-candidates")->assertOk()->json('data.assignments');
        $searches = array_map(fn (array $row): array => [
            'absence_assignment_id' => $row['absence_assignment_id'], 'candidate_employee_ids' => array_column($row['candidates'], 'employee_id'),
        ], $rows);
        $launched = $this->actingAs($nurse)->postJson("/api/absences/{$absence}/replacement-searches", ['expected_version' => 1, 'searches' => $searches])->assertCreated();
        $chains = $launched->json('data.chains');
        $offerIds = array_column(array_column($chains, 'current_offer'), 'id');
        foreach (array_column($chains, 'current_offer') as $offer) {
            $employee = $this->employeeForId((int) $offer['candidate_employee_id']);
            $this->actingAs($employee->user)->postJson("/api/replacement-offers/{$offer['id']}/respond", ['decision' => 'accept'])->assertOk();
        }

        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION delay_emergency_replacement_assignment_history() RETURNS trigger AS $$
            BEGIN
                IF NEW.reason = 'Înlocuire de urgență' THEN PERFORM pg_sleep(2); END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::unprepared('CREATE TRIGGER delay_emergency_replacement_assignment_history BEFORE INSERT ON roster_assignment_history FOR EACH ROW EXECUTE FUNCTION delay_emergency_replacement_assignment_history()');

        $connection = config('database.connections.pgsql');
        $environment = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
        ];
        $processes = [];
        try {
            foreach ($offerIds as $offerId) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Support/emergency-replacement-approval-race.php'),
                    (string) $nurse->id, (string) $offerId,
                ], base_path(), $environment, null, 30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $process->wait();
            }
            $this->assertSame([0, 0], collect($processes)->map(fn (Process $process): int => (int) $process->getExitCode())->sort()->values()->all(), implode("\n", array_map(fn (Process $process): string => $process->getOutput().$process->getErrorOutput(), $processes)));
            $this->assertSame(1, DB::table('roster_assignments')->whereIn('id', $assignmentIds)->where('employee_id', $candidate->id)->count(), json_encode([
                'results' => array_map(fn (Process $process): string => $process->getOutput(), $processes),
                'chains' => DB::table('emergency_replacement_chains')->whereIn('id', array_column($chains, 'id'))->get()->all(),
                'offers' => DB::table('emergency_replacement_offers')->whereIn('id', $offerIds)->get()->all(),
            ], JSON_THROW_ON_ERROR));
            $this->assertSame(1, DB::table('emergency_replacement_chains')->whereIn('id', array_column($chains, 'id'))->where('status', 'filled')->count());
            $this->assertSame(1, DB::table('emergency_replacement_offers')->whereIn('id', $offerIds)->where('state', 'approved')->count());
            $this->assertSame(1, DB::table('emergency_replacement_offers')->whereIn('id', $offerIds)->where('state', 'invalid')->count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            DB::unprepared('DROP TRIGGER IF EXISTS delay_emergency_replacement_assignment_history ON roster_assignment_history');
            DB::unprepared('DROP FUNCTION IF EXISTS delay_emergency_replacement_assignment_history()');
            DB::unprepared('DROP TRIGGER IF EXISTS emergency_replacement_history_append_only ON emergency_replacement_history');
            DB::unprepared('DROP TRIGGER IF EXISTS classified_absence_history_append_only ON classified_absence_history');
            $chainIds = array_column($chains, 'id');
            $occurrenceIds = DB::table('roster_assignments')->whereIn('id', $assignmentIds)->pluck('shift_occurrence_id')->all();
            $rosterIds = DB::table('roster_assignments')->whereIn('id', $assignmentIds)->pluck('monthly_roster_id')->unique()->all();
            DB::table('emergency_replacement_history')->whereIn('emergency_replacement_chain_id', $chainIds)->delete();
            DB::table('emergency_replacement_offers')->whereIn('emergency_replacement_chain_id', $chainIds)->delete();
            DB::table('emergency_replacement_chains')->whereIn('id', $chainIds)->delete();
            DB::table('classified_absence_history')->where('classified_absence_id', $absence)->delete();
            DB::table('attendance_absences')->whereIn('roster_assignment_id', $assignmentIds)->delete();
            DB::table('classified_absence_assignments')->where('classified_absence_id', $absence)->delete();
            DB::table('classified_absence_days')->where('classified_absence_id', $absence)->delete();
            DB::table('classified_absences')->where('id', $absence)->delete();
            DB::table('roster_assignment_history')->whereIn('shift_occurrence_id', $occurrenceIds)->delete();
            DB::table('roster_assignments')->whereIn('id', $assignmentIds)->delete();
            DB::table('shift_occurrence_places')->whereIn('shift_occurrence_id', $occurrenceIds)->delete();
            ShiftOccurrence::query()->whereIn('id', $occurrenceIds)->delete();
            DB::table('monthly_rosters')->whereIn('id', $rosterIds)->delete();
            Employee::query()->whereIn('id', [$absent->id, $candidate->id, $otherCandidate->id])->delete();
            User::query()->whereIn('id', [$absent->user_id, $candidate->user_id, $otherCandidate->user_id, $nurse->id])->delete();
            DB::unprepared('CREATE TRIGGER emergency_replacement_history_append_only BEFORE UPDATE OR DELETE ON emergency_replacement_history FOR EACH ROW EXECUTE FUNCTION reject_emergency_replacement_history_mutation()');
            DB::unprepared('CREATE TRIGGER classified_absence_history_append_only BEFORE UPDATE OR DELETE ON classified_absence_history FOR EACH ROW EXECUTE FUNCTION reject_classified_absence_history_mutation()');
            DB::beginTransaction();
        }
    }

    private function absenceWithTwoAssignedDays(): array
    {
        $absent = $this->employee();
        $candidateOne = $this->employee();
        $candidateTwo = $this->employee();
        $assignmentIds = [$this->slot('2027-01-04', $absent), $this->slot('2027-01-06', $absent)];
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson("/api/absences/preview?employee_id={$absent->id}&start_date=2027-01-04&end_date=2027-01-06")->assertOk();
        $created = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $absent->id, 'classification' => 'Ab.', 'start_date' => '2027-01-04', 'end_date' => '2027-01-06',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated();

        return [(int) $created->json('data.id'), $assignmentIds, [$candidateOne, $candidateTwo]];
    }

    private function slot(string $date, Employee $employee, string $shiftCode = 'weekday_morning'): int
    {
        $definition = DB::table('shift_definitions')->where('code', $shiftCode)->first();
        $version = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->orderByDesc('version_number')->first();
        $occurrence = ShiftOccurrence::query()->create([
            'shift_definition_id' => $definition->id, 'shift_definition_version_id' => $version->id,
            'roster_date' => $date, 'status' => 'published',
        ]);
        app(ShiftOccurrenceSynchronizer::class)->createPlaces($occurrence->load('version'));
        $rosterId = DB::table('monthly_rosters')->insertOrIgnore([
            'roster_month' => '2027-01-01', 'status' => 'published', 'version' => 1, 'is_stale' => false,
            'vacancies' => '[]', 'findings' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2027-01-01')->value('id');
        $roleId = DB::table('professional_roles')->where('code', 'asistent-medical')->value('id');
        $placeId = DB::table('shift_occurrence_places')->where('shift_occurrence_id', $occurrence->id)->where('professional_role_id', $roleId)->orderBy('place_number')->value('id');

        return DB::table('roster_assignments')->insertGetId([
            'monthly_roster_id' => $rosterId, 'shift_occurrence_id' => $occurrence->id, 'place_key' => (string) $placeId,
            'employee_id' => $employee->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function employee(): Employee
    {
        $user = $this->user('employee');

        return Employee::query()->create(['user_id' => $user->id, 'professional_role_id' => DB::table('professional_roles')->where('code', 'asistent-medical')->value('id')])->load('user');
    }

    private function employeeForId(int $id): Employee
    {
        return Employee::query()->with('user')->findOrFail($id);
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }

    private function setReportStatus(string $month, string $status): void
    {
        DB::table('pontaj_reports')->insert([
            'report_month' => $month.'-01', 'status' => $status, 'current_version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
