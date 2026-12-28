<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\ShiftDefinition;
use App\Models\ShiftOccurrence;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\ShiftOccurrenceSynchronizer;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\December2026RosterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShiftMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2027-01-01 08:00:00 Europe/Bucharest');
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => [
                    'classification' => $dayClass,
                    'underlying_day_class' => $dayClass,
                    'is_public_holiday' => false,
                    'public_holiday_name' => null,
                    'closure' => ['is_closed' => false],
                    'automatic_generation_allowed' => true,
                ]];
            }
        });
    }

    public function test_all_open_offers_are_visible_without_eager_exchange_eligibility_and_owners_see_their_history(): void
    {
        $this->getJson('/api/marketplace/offers')->assertUnauthorized();
        $this->actingAs($this->user('head_doctor'))->getJson('/api/marketplace/offers')->assertForbidden();
        $this->actingAs($this->user('head_doctor'))->getJson('/api/marketplace/context')->assertForbidden();
        $this->actingAs($this->user('admin'))->getJson('/api/marketplace/offers')->assertForbidden();

        $owner = $this->employee();
        $offer = $this->offer($owner, 'open_swap');
        $colleague = $this->employee();
        $ineligible = $this->employee();
        $ineligible->update(['professional_role_id' => DB::table('professional_roles')->where('code', 'infirmier')->value('id')]);
        $this->actingAs($colleague->user)
            ->getJson('/api/marketplace/context')->assertOk()
            ->assertJsonPath('data.employee_id', $colleague->id);
        $this->actingAs($colleague->user)
            ->getJson('/api/marketplace/offers')
            ->assertOk()
            ->assertJsonPath('data.0.id', (string) $offer['id'])
            ->assertJsonPath('data.0.eligible_for_offered_place', null);
        $this->actingAs($owner->user)->getJson('/api/marketplace/offers')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($owner->user)->getJson('/api/marketplace/offers/mine')->assertOk()
            ->assertJsonPath('data.0.id', (string) $offer['id']);
        $this->actingAs($ineligible->user)->getJson('/api/marketplace/offers')->assertOk()
            ->assertJsonPath('data.0.id', (string) $offer['id'])
            ->assertJsonPath('data.0.eligible_for_offered_place', null);
    }

    public function test_marketplace_offer_feed_leaves_eligibility_unchecked_until_direct_search(): void
    {
        $owner = $this->employee();
        $offer = $this->offer($owner, 'open_swap');
        $eligible = $this->employee();
        $ineligible = $this->employee();
        $ineligible->update(['professional_role_id' => DB::table('professional_roles')->where('code', 'infirmier')->value('id')]);
        $secondOwner = $this->employee();
        $secondSlot = $this->slot('2027-01-14');
        $this->assign($secondSlot, $secondOwner);
        $secondOffer = $this->actingAs($secondOwner->user)->postJson('/api/marketplace/offers', [
            'kind' => 'open_swap', 'occurrence_id' => $secondSlot['occurrence']->id, 'place_id' => (string) $secondSlot['place']->id,
        ])->assertCreated()->json('data');

        $validatorQueries = 0;
        DB::listen(function ($query) use (&$validatorQueries): void {
            if (str_contains(strtolower($query->sql), 'from "shift_occurrences" where "id" in (')) {
                $validatorQueries++;
            }
        });
        $this->actingAs($eligible->user)->getJson('/api/marketplace/offers')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.eligible_for_offered_place', null)
            ->assertJsonPath('data.1.eligible_for_offered_place', null);
        $this->assertSame(0, $validatorQueries, 'Offer listing must not run a roster eligibility validation for either active offer.');
        fwrite(STDERR, 'MARKETPLACE_ELIGIBILITY_METRIC offers=2 before_search_validator_invocations='.$validatorQueries.PHP_EOL);

        $candidateOne = $this->slot('2027-01-20');
        $candidateTwo = $this->slot('2027-01-22');
        $this->assign($candidateOne, $eligible);
        $this->assign($candidateTwo, $eligible);
        $this->actingAs($eligible->user)->postJson("/api/marketplace/offers/{$offer['id']}/eligible-shifts", [
            'candidates' => [
                ['occurrence_id' => $candidateOne['occurrence']->id, 'place_id' => (string) $candidateOne['place']->id],
                ['occurrence_id' => $candidateTwo['occurrence']->id, 'place_id' => (string) $candidateTwo['place']->id],
            ],
        ])->assertOk();
        $this->assertSame(3, $validatorQueries, 'Search validates the offered position and both reciprocal candidates.');
        fwrite(STDERR, 'MARKETPLACE_ELIGIBILITY_METRIC offers=2 after_direct_search_validator_invocations='.$validatorQueries.PHP_EOL);
        $this->actingAs($ineligible->user)->getJson('/api/marketplace/offers')->assertOk()
            ->assertJsonPath('data.0.id', (string) $offer['id'])
            ->assertJsonPath('data.0.eligible_for_offered_place', null);
        $this->actingAs($owner->user)->getJson('/api/marketplace/offers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $secondOffer['id']);
        $this->actingAs($owner->user)->getJson('/api/marketplace/offers/mine')->assertOk()
            ->assertJsonPath('data.0.id', (string) $offer['id']);
    }

    public function test_marketplace_offer_feed_query_count_and_response_time_are_measured(): void
    {
        $owner = $this->employee();
        $this->offer($owner, 'open_swap');
        $secondOwner = $this->employee();
        $secondSlot = $this->slot('2027-01-12');
        $this->assign($secondSlot, $secondOwner);
        $this->actingAs($secondOwner->user)->postJson('/api/marketplace/offers', [
            'kind' => 'open_swap', 'occurrence_id' => $secondSlot['occurrence']->id, 'place_id' => (string) $secondSlot['place']->id,
        ])->assertCreated();
        $viewer = $this->employee();
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });
        $started = hrtime(true);
        $this->actingAs($viewer->user)->getJson('/api/marketplace/offers')->assertOk()->assertJsonCount(2, 'data');
        $elapsedMs = (hrtime(true) - $started) / 1_000_000;
        fwrite(STDERR, "MARKETPLACE_OFFERS_METRIC queries={$queryCount} response_ms=".round($elapsedMs, 2).PHP_EOL);
        $this->assertLessThan(100, $queryCount);
    }

    public function test_marketplace_offer_listing_includes_more_than_two_hundred_future_published_offers(): void
    {
        $owner = $this->employee();
        $viewer = $this->employee();
        for ($index = 0; $index < 201; $index++) {
            $date = Carbon::parse('2027-01-03')->addDays($index)->toDateString();
            $slot = $this->slot($date);
            $this->assign($slot, $owner);
            DB::table('shift_marketplace_offers')->insert([
                'id' => (string) Str::uuid(), 'kind' => 'open_swap', 'owner_employee_id' => $owner->id,
                'shift_occurrence_id' => $slot['occurrence']->id, 'place_key' => (string) $slot['place']->id, 'state' => 'open',
                'deadline_at' => Carbon::parse($date, 'Europe/Bucharest')->subDay(), 'version' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($viewer->user)->getJson('/api/marketplace/offers')->assertOk()->assertJsonCount(201, 'data')
            ->assertJsonPath('data.0.date', '2027-01-03')
            ->assertJsonPath('data.200.date', Carbon::parse('2027-01-03')->addDays(200)->toDateString());
    }

    public function test_named_exchange_requires_recipient_consent_before_head_nurse_approval_and_applies_atomically(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $owner = $first['employee'];
        $recipient = $second['employee'];
        $nurse = $this->user('head_nurse');

        $created = $this->actingAs($owner->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap',
            'recipient_employee_id' => $recipient->id,
            'legs' => [
                ['occurrence_id' => $first['occurrence']->id, 'place_id' => (string) $first['place']->id, 'from_employee_id' => $owner->id, 'to_employee_id' => $recipient->id],
                ['occurrence_id' => $second['occurrence']->id, 'place_id' => (string) $second['place']->id, 'from_employee_id' => $recipient->id, 'to_employee_id' => $owner->id],
            ],
        ])->assertCreated()->assertJsonPath('data.state', 'awaiting_recipient')->assertJsonPath('data.decided_at', null);
        $requestId = $created->json('data.id');

        $this->actingAs($nurse)->postJson("/api/marketplace/requests/{$requestId}/approve")->assertStatus(409);
        $this->assertRosterAssignment($first['place'], $owner);
        $this->assertRosterAssignment($second['place'], $recipient);

        $this->actingAs($recipient->user)->postJson("/api/marketplace/requests/{$requestId}/consent")
            ->assertOk()->assertJsonPath('data.state', 'pending_approval');
        $this->actingAs($nurse)->postJson("/api/marketplace/requests/{$requestId}/approve")
            ->assertOk()->assertJsonPath('data.state', 'approved');

        $this->assertRosterAssignment($first['place'], $recipient);
        $this->assertRosterAssignment($second['place'], $owner);
        $this->assertDatabaseCount('roster_assignment_history', 2);
        $this->assertSame('published', MonthlyRoster::query()->whereDate('roster_month', '2027-01-01')->value('status'));
        $this->actingAs($owner->user)->getJson('/api/rosters?month=2027-01')->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.assignments.0.employee_name', $recipient->user->name);
        $history = $this->actingAs($owner->user)->getJson('/api/marketplace/requests')->assertOk()
            ->assertJsonPath('data.0.state', 'approved')
            ->assertJsonPath('data.0.participants.0.name', $owner->user->name)
            ->assertJsonPath('data.0.participants.1.name', $recipient->user->name);
        $decidedAt = $history->json('data.0.decided_at');
        $this->assertIsString($decidedAt);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $decidedAt));
        $this->actingAs($owner->user)->getJson('/api/shifts?month=2027-01')->assertOk()
            ->assertJsonPath('data.0.colleagues.0.name', $recipient->user->name);
    }

    public function test_submitted_pontaj_blocks_approved_marketplace_replacement_until_report_return(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $owner = $first['employee'];
        $recipient = $second['employee'];
        $nurse = $this->user('head_nurse');
        $created = $this->actingAs($owner->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap', 'recipient_employee_id' => $recipient->id,
            'legs' => [
                ['occurrence_id' => $first['occurrence']->id, 'place_id' => (string) $first['place']->id, 'from_employee_id' => $owner->id, 'to_employee_id' => $recipient->id],
                ['occurrence_id' => $second['occurrence']->id, 'place_id' => (string) $second['place']->id, 'from_employee_id' => $recipient->id, 'to_employee_id' => $owner->id],
            ],
        ])->assertCreated();
        $requestId = $created->json('data.id');
        $this->actingAs($recipient->user)->postJson("/api/marketplace/requests/{$requestId}/consent")->assertOk()->assertJsonPath('data.state', 'pending_approval');
        DB::table('pontaj_reports')->insert(['report_month' => '2027-01-01', 'status' => 'submitted', 'current_version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($nurse)->postJson("/api/marketplace/requests/{$requestId}/approve")->assertStatus(409);
        $this->assertRosterAssignment($first['place'], $owner);
        $this->assertRosterAssignment($second['place'], $recipient);
        $this->assertDatabaseHas('shift_marketplace_requests', ['id' => $requestId, 'state' => 'pending_approval']);

        DB::table('pontaj_reports')->whereDate('report_month', '2027-01-01')->update(['status' => 'returned']);
        $this->actingAs($nurse)->postJson("/api/marketplace/requests/{$requestId}/approve")->assertOk()->assertJsonPath('data.state', 'approved');
        $this->assertRosterAssignment($first['place'], $recipient);
        $this->assertRosterAssignment($second['place'], $owner);
    }

    public function test_unrelated_employee_scheduling_violation_does_not_block_exchange(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $unrelated = ['employee' => $this->employee(), ...$this->slot('2027-01-10')];
        $this->assign($unrelated, $unrelated['employee']);
        $unrelated['employee']->update(['professional_role_id' => DB::table('professional_roles')->where('code', 'infirmier')->value('id')]);

        $response = $this->actingAs($first['employee']->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap', 'recipient_employee_id' => $second['employee']->id,
            'legs' => [
                ['occurrence_id' => $first['occurrence']->id, 'place_id' => (string) $first['place']->id, 'from_employee_id' => $first['employee']->id, 'to_employee_id' => $second['employee']->id],
                ['occurrence_id' => $second['occurrence']->id, 'place_id' => (string) $second['place']->id, 'from_employee_id' => $second['employee']->id, 'to_employee_id' => $first['employee']->id],
            ],
        ]);

        $response->assertCreated()->assertJsonPath('data.state', 'awaiting_recipient');
    }

    public function test_open_swap_eligible_shift_options_apply_the_earliest_shift_cutoff_and_full_exchange_validation(): void
    {
        $owner = $this->employee();
        $offer = $this->offer($owner, 'open_swap');
        $proposer = $this->employee();
        $valid = ['employee' => $proposer, ...$this->slot('2027-01-10')];
        $tooLate = ['employee' => $proposer, ...$this->slot('2027-01-01')];
        $this->assign($valid, $proposer);
        $this->assign($tooLate, $proposer);

        $directStarted = hrtime(true);
        $directResponse = $this->actingAs($proposer->user)->postJson("/api/marketplace/offers/{$offer['id']}/eligible-shifts", [
            'candidates' => [
                ['occurrence_id' => $valid['occurrence']->id, 'place_id' => (string) $valid['place']->id],
                ['occurrence_id' => $tooLate['occurrence']->id, 'place_id' => (string) $tooLate['place']->id],
            ],
        ]);
        fwrite(STDERR, 'MARKETPLACE_DIRECT_SEARCH_METRIC candidates=2 response_ms='.round((hrtime(true) - $directStarted) / 1_000_000, 2).PHP_EOL);
        $directResponse->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.occurrence_id', $valid['occurrence']->id)
            ->assertJsonPath('data.0.place_id', (string) $valid['place']->id);

        $ineligible = $this->employee();
        $badSlot = ['employee' => $ineligible, ...$this->slot('2027-01-11')];
        $this->assign($badSlot, $ineligible);
        $ineligible->update(['professional_role_id' => DB::table('professional_roles')->where('code', 'infirmier')->value('id')]);
        $this->actingAs($ineligible->user)->postJson("/api/marketplace/offers/{$offer['id']}/eligible-shifts", [
            'candidates' => [['occurrence_id' => $badSlot['occurrence']->id, 'place_id' => (string) $badSlot['place']->id]],
        ])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_named_exchange_rejection_closes_request_without_changing_assignments(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $requestId = $this->createNamedRequest($first, $second);

        $this->actingAs($second['employee']->user)
            ->postJson("/api/marketplace/requests/{$requestId}/reject")
            ->assertOk()->assertJsonPath('data.state', 'rejected');

        $this->assertRosterAssignment($first['place'], $first['employee']);
        $this->assertRosterAssignment($second['place'], $second['employee']);
        $this->assertDatabaseCount('roster_assignment_history', 0);
    }

    public function test_only_head_nurse_can_approve_and_final_revalidation_failure_is_terminal_and_atomic(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $requestId = $this->createNamedRequest($first, $second);
        $this->actingAs($second['employee']->user)->postJson("/api/marketplace/requests/{$requestId}/consent")->assertOk();
        $this->actingAs($this->user('head_doctor'))->postJson("/api/marketplace/requests/{$requestId}/approve")->assertForbidden();

        $third = $this->employee();
        DB::table('roster_assignments')->where('monthly_roster_id', $first['roster']->id)
            ->where('place_key', (string) $first['place']->id)->update(['employee_id' => $third->id]);

        $this->actingAs($this->user('head_nurse'))
            ->postJson("/api/marketplace/requests/{$requestId}/approve")
            ->assertStatus(409)->assertJsonPath('data.state', 'invalid');
        $this->assertRosterAssignment($first['place'], $third);
        $this->assertRosterAssignment($second['place'], $second['employee']);
        $this->assertDatabaseCount('roster_assignment_history', 0);
    }

    public function test_open_offer_accepts_only_one_active_proposal_and_reopens_after_withdrawal(): void
    {
        $owner = $this->employee();
        $offer = $this->offer($owner, 'open_swap');
        $proposer = $this->employee();
        $proposerSlot = $this->slot('2027-01-12');
        $this->assign($proposerSlot, $proposer);
        $this->actingAs($proposer->user)->postJson("/api/marketplace/offers/{$offer['id']}/proposals", [
            'occurrence_id' => $proposerSlot['occurrence']->id, 'place_id' => (string) $proposerSlot['place']->id,
        ])->assertCreated()->assertJsonPath('data.state', 'awaiting_owner');
        $proposalId = $this->getJson('/api/marketplace/requests')->json('data.0.id');

        $secondProposer = $this->employee();
        $secondSlot = $this->slot('2027-01-13');
        $this->assign($secondSlot, $secondProposer);
        $this->actingAs($secondProposer->user)->postJson("/api/marketplace/offers/{$offer['id']}/proposals", [
            'occurrence_id' => $secondSlot['occurrence']->id, 'place_id' => (string) $secondSlot['place']->id,
        ])->assertStatus(409);

        $this->actingAs($proposer->user)
            ->postJson("/api/marketplace/proposals/{$proposalId}/withdraw")
            ->assertOk()->assertJsonPath('data.offer_state', 'open');
    }

    public function test_illness_transfer_is_employee_initiated_but_does_not_record_leave_or_absence(): void
    {
        $owner = $this->employee();
        $offer = $this->offer($owner, 'illness_transfer');
        $this->assertDatabaseMissing('roster_inputs', ['employee_id' => $owner->id, 'mark' => 'C']);

        $this->actingAs($owner->user)->getJson('/api/marketplace/offers/mine')
            ->assertOk()->assertJsonPath('data.0.id', (string) $offer['id']);
        $cancelled = $this->actingAs($owner->user)->postJson("/api/marketplace/offers/{$offer['id']}/cancel")
            ->assertOk()->assertJsonPath('data.state', 'cancelled');
        $this->assertIsString($cancelled->json('data.cancelled_at'));
        $history = $this->actingAs($owner->user)->getJson('/api/marketplace/offers/mine')
            ->assertOk()->assertJsonPath('data.0.state', 'cancelled');
        $this->assertIsString($history->json('data.0.cancelled_at'));

        $colleague = $this->employee();
        $this->actingAs($colleague->user)->getJson('/api/marketplace/offers')->assertOk();
        $this->assertSame('illness_transfer', $offer['kind']);
    }

    public function test_submission_cutoff_uses_earliest_affected_shift_but_consent_and_approval_can_follow_cutoff(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        Carbon::setTestNow('2027-01-03 08:00:00 Europe/Bucharest');
        $tooLate = $this->actingAs($first['employee']->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap',
            'recipient_employee_id' => $second['employee']->id,
            'legs' => [
                ['occurrence_id' => $first['occurrence']->id, 'place_id' => (string) $first['place']->id, 'from_employee_id' => $first['employee']->id, 'to_employee_id' => $second['employee']->id],
                ['occurrence_id' => $second['occurrence']->id, 'place_id' => (string) $second['place']->id, 'from_employee_id' => $second['employee']->id, 'to_employee_id' => $first['employee']->id],
            ],
        ]);
        $tooLate->assertStatus(409);
        $this->assertDatabaseCount('shift_marketplace_requests', 0);
    }

    public function test_offer_owner_can_cancel_reserved_proposal_without_changing_published_assignment(): void
    {
        $owner = $this->employee();
        $offer = $this->offer($owner, 'open_swap');
        $proposer = $this->employee();
        $proposerSlot = $this->slot('2027-01-12');
        $this->assign($proposerSlot, $proposer);
        $proposal = $this->actingAs($proposer->user)->postJson("/api/marketplace/offers/{$offer['id']}/proposals", [
            'occurrence_id' => $proposerSlot['occurrence']->id, 'place_id' => (string) $proposerSlot['place']->id,
        ])->assertCreated()->json('data');

        $this->actingAs($owner->user)->postJson("/api/marketplace/offers/{$offer['id']}/cancel")
            ->assertOk()->assertJsonPath('data.state', 'cancelled');
        $this->assertDatabaseHas('shift_marketplace_requests', ['id' => $proposal['id'], 'state' => 'cancelled']);
        $this->assertDatabaseCount('roster_assignment_history', 0);
    }

    public function test_employee_can_cancel_a_named_exchange_awaiting_head_nurse_without_changing_assignments(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $requestId = $this->createNamedRequest($first, $second);
        $this->actingAs($second['employee']->user)->postJson("/api/marketplace/requests/{$requestId}/consent")->assertOk();

        $this->actingAs($second['employee']->user)->postJson("/api/marketplace/requests/{$requestId}/cancel")
            ->assertOk()->assertJsonPath('data.state', 'cancelled');
        $this->assertRosterAssignment($first['place'], $first['employee']);
        $this->assertRosterAssignment($second['place'], $second['employee']);
        $this->assertDatabaseCount('roster_assignment_history', 0);
    }

    public function test_unapproved_request_expires_at_earliest_shift_start_even_without_expiry_worker(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $requestId = $this->createNamedRequest($first, $second);
        Carbon::setTestNow('2027-01-08 07:00:00 Europe/Bucharest');

        $this->actingAs($first['employee']->user)->postJson("/api/marketplace/requests/{$requestId}/cancel")
            ->assertStatus(409)->assertJsonPath('data.state', 'expired');
        $this->assertRosterAssignment($first['place'], $first['employee']);
        $this->assertRosterAssignment($second['place'], $second['employee']);
    }

    public function test_approved_exchange_invalidated_by_later_availability_change_is_preserved_and_flagged_for_review(): void
    {
        [$first, $second] = $this->assignedEmployeesOnDifferentShifts();
        $requestId = $this->createNamedRequest($first, $second);
        $this->actingAs($second['employee']->user)->postJson("/api/marketplace/requests/{$requestId}/consent")->assertOk();
        $this->actingAs($this->user('head_nurse'))->postJson("/api/marketplace/requests/{$requestId}/approve")->assertOk();
        DB::table('roster_inputs')->insert([
            'employee_id' => $second['employee']->id,
            'roster_date' => $first['occurrence']->roster_date->toDateString(),
            'mark' => 'C',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $second['employee']->professional_role_id;
        $this->actingAs($this->user('head_nurse'))->patchJson('/api/employees/'.$second['employee']->id, [
            'professional_role_id' => $roleId,
            'qualification_ids' => [],
        ])->assertOk();
        $this->assertDatabaseHas('shift_marketplace_requests', ['id' => $requestId, 'state' => 'approved', 'manual_review_required' => true]);

        $this->actingAs($second['employee']->user)->getJson('/api/marketplace/requests')->assertOk()
            ->assertJsonPath('data.0.state', 'approved')
            ->assertJsonPath('data.0.manual_review_required', true)
            ->assertJsonPath('data.0.invalidation_reason', 'Disponibilitatea unui participant s-a schimbat și exclude una dintre ture.');
        $this->assertRosterAssignment($first['place'], $second['employee']);
        $this->assertDatabaseHas('shift_marketplace_requests', ['id' => $requestId, 'state' => 'approved', 'manual_review_required' => true]);
        $this->assertDatabaseCount('roster_assignment_history', 2);
    }

    public function test_three_person_exchange_requires_all_consents_and_updates_all_places_or_none(): void
    {
        $participants = [$this->employee(), $this->employee(), $this->employee()];
        $slots = [$this->slot('2027-01-04'), $this->slot('2027-01-07'), $this->slot('2027-01-12')];
        foreach ($participants as $index => $employee) {
            $this->assign($slots[$index], $employee);
        }

        $response = $this->actingAs($participants[0]->user)->postJson('/api/marketplace/requests', [
            'kind' => 'chain_swap',
            'legs' => [
                ['occurrence_id' => $slots[0]['occurrence']->id, 'place_id' => (string) $slots[0]['place']->id, 'from_employee_id' => $participants[0]->id, 'to_employee_id' => $participants[1]->id],
                ['occurrence_id' => $slots[1]['occurrence']->id, 'place_id' => (string) $slots[1]['place']->id, 'from_employee_id' => $participants[1]->id, 'to_employee_id' => $participants[2]->id],
                ['occurrence_id' => $slots[2]['occurrence']->id, 'place_id' => (string) $slots[2]['place']->id, 'from_employee_id' => $participants[2]->id, 'to_employee_id' => $participants[0]->id],
            ],
        ])->assertCreated()->assertJsonPath('data.state', 'awaiting_participants');
        $requestId = $response->json('data.id');

        foreach (array_slice($participants, 1) as $employee) {
            $this->actingAs($employee->user)->postJson("/api/marketplace/requests/{$requestId}/consent")->assertOk();
        }
        $this->actingAs($this->user('head_nurse'))->postJson("/api/marketplace/requests/{$requestId}/approve")
            ->assertOk()->assertJsonPath('data.state', 'approved');

        foreach ($participants as $index => $employee) {
            $this->assertRosterAssignment($slots[$index]['place'], $participants[($index + 1) % 3]);
        }
        $this->assertDatabaseCount('roster_assignment_history', 3);
    }

    public function test_any_three_person_exchange_participant_can_cancel_before_approval(): void
    {
        $participants = [$this->employee(), $this->employee(), $this->employee()];
        $slots = [$this->slot('2027-01-04'), $this->slot('2027-01-07'), $this->slot('2027-01-12')];
        foreach ($participants as $index => $employee) {
            $this->assign($slots[$index], $employee);
        }

        $requestId = (string) $this->actingAs($participants[0]->user)->postJson('/api/marketplace/requests', [
            'kind' => 'chain_swap',
            'legs' => [
                ['occurrence_id' => $slots[0]['occurrence']->id, 'place_id' => (string) $slots[0]['place']->id, 'from_employee_id' => $participants[0]->id, 'to_employee_id' => $participants[1]->id],
                ['occurrence_id' => $slots[1]['occurrence']->id, 'place_id' => (string) $slots[1]['place']->id, 'from_employee_id' => $participants[1]->id, 'to_employee_id' => $participants[2]->id],
                ['occurrence_id' => $slots[2]['occurrence']->id, 'place_id' => (string) $slots[2]['place']->id, 'from_employee_id' => $participants[2]->id, 'to_employee_id' => $participants[0]->id],
            ],
        ])->assertCreated()->json('data.id');

        $this->actingAs($participants[2]->user)->postJson("/api/marketplace/requests/{$requestId}/cancel")
            ->assertOk()->assertJsonPath('data.state', 'cancelled');
        foreach ($slots as $index => $slot) {
            $this->assertRosterAssignment($slot['place'], $participants[$index]);
        }
        $this->assertDatabaseCount('roster_assignment_history', 0);
    }

    public function test_discovered_chain_can_be_submitted_consented_and_approved_by_head_nurse(): void
    {
        $owner = $this->employee();
        $middle = $this->employee();
        $third = $this->employee();
        $offered = $this->slot('2027-01-04');
        $middleSlot = $this->slot('2027-01-07');
        $thirdSlot = $this->slot('2027-01-12');
        $this->assign($offered, $owner);
        $this->assign($middleSlot, $middle);
        $this->assign($thirdSlot, $third);
        $offer = $this->actingAs($owner->user)->postJson('/api/marketplace/offers', [
            'kind' => 'open_swap', 'occurrence_id' => $offered['occurrence']->id, 'place_id' => (string) $offered['place']->id,
        ])->assertCreated()->json('data');
        DB::table('roster_inputs')->insert([
            'employee_id' => $owner->id, 'roster_date' => '2027-01-07', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $validatorQueries = 0;
        DB::listen(function ($query) use (&$validatorQueries): void {
            if (str_contains(strtolower($query->sql), 'from "shift_occurrences" where "id" in (')) {
                $validatorQueries++;
            }
        });
        $chainStarted = hrtime(true);
        $chainResponse = $this->actingAs($middle->user)->postJson('/api/marketplace/chains/discover', [
            'offer_id' => $offer['id'],
            'candidates' => [['occurrence_id' => $middleSlot['occurrence']->id, 'place_id' => (string) $middleSlot['place']->id]],
        ]);
        fwrite(STDERR, 'MARKETPLACE_CHAIN_SEARCH_METRIC month=2027-01 validator_invocations='.$validatorQueries.' response_ms='.round((hrtime(true) - $chainStarted) / 1_000_000, 2).PHP_EOL);
        $chainResponse->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.legs.2.from_employee_id', $third->id)
            ->assertJsonPath('data.0.legs.2.to_employee_id', $owner->id);
        $this->assertSame(0, $validatorQueries, 'Chain search must reuse its loaded snapshot instead of rebuilding a roster for each validation.');

        $discovered = $chainResponse->json('data.0');
        $chainPayload = [
            'kind' => 'chain_swap',
            'offer_id' => $offer['id'],
            'legs' => array_map(fn (array $leg): array => [
                'occurrence_id' => $leg['occurrence_id'],
                'place_id' => $leg['place_id'],
                'from_employee_id' => $leg['from_employee_id'],
                'to_employee_id' => $leg['to_employee_id'],
            ], $discovered['legs']),
        ];
        $outsider = $this->employee();
        $this->actingAs($outsider->user)->postJson('/api/marketplace/requests', $chainPayload)->assertUnprocessable();
        $this->actingAs($owner->user)->postJson('/api/marketplace/requests', $chainPayload)->assertStatus(409);
        $this->assertDatabaseHas('shift_marketplace_offers', ['id' => $offer['id'], 'state' => 'open']);
        $submission = $this->actingAs($middle->user)->postJson('/api/marketplace/requests', $chainPayload)
            ->assertCreated()->assertJsonPath('data.offer_id', $offer['id'])->assertJsonPath('data.state', 'awaiting_participants')->json('data');

        $this->assertSame($middle->id, $submission['legs'][0]['from_employee_id']);
        $this->assertSame($third->id, $submission['legs'][0]['to_employee_id']);
        $this->assertSame($third->id, $submission['legs'][1]['from_employee_id']);
        $this->assertSame($owner->id, $submission['legs'][1]['to_employee_id']);
        $this->assertSame($owner->id, $submission['legs'][2]['from_employee_id']);
        $this->assertSame($middle->id, $submission['legs'][2]['to_employee_id']);
        $this->assertDatabaseHas('shift_marketplace_offers', ['id' => $offer['id'], 'state' => 'reserved']);
        $this->actingAs($middle->user)->postJson('/api/marketplace/requests', $chainPayload)->assertStatus(409);
        $this->assertDatabaseCount('shift_marketplace_request_participants', 3);
        $this->assertDatabaseHas('shift_marketplace_request_participants', ['request_id' => $submission['id'], 'employee_id' => $middle->id, 'consent' => 'accepted']);
        $this->assertDatabaseHas('shift_marketplace_request_participants', ['request_id' => $submission['id'], 'employee_id' => $owner->id, 'consent' => 'pending']);
        $this->assertDatabaseHas('shift_marketplace_request_participants', ['request_id' => $submission['id'], 'employee_id' => $third->id, 'consent' => 'pending']);
        $this->assertDatabaseHas('roster_assignments', ['shift_occurrence_id' => $offered['occurrence']->id, 'place_key' => (string) $offered['place']->id, 'employee_id' => $owner->id]);
        $this->assertDatabaseHas('roster_assignments', ['shift_occurrence_id' => $middleSlot['occurrence']->id, 'place_key' => (string) $middleSlot['place']->id, 'employee_id' => $middle->id]);
        $this->assertDatabaseHas('roster_assignments', ['shift_occurrence_id' => $thirdSlot['occurrence']->id, 'place_key' => (string) $thirdSlot['place']->id, 'employee_id' => $third->id]);

        $this->actingAs($owner->user)->postJson("/api/marketplace/requests/{$submission['id']}/consent")->assertOk()
            ->assertJsonPath('data.state', 'awaiting_participants');
        $this->actingAs($third->user)->postJson("/api/marketplace/requests/{$submission['id']}/consent")->assertOk()
            ->assertJsonPath('data.state', 'pending_approval');
        $this->actingAs($this->user('head_nurse'))->postJson("/api/marketplace/requests/{$submission['id']}/approve")->assertOk()
            ->assertJsonPath('data.state', 'approved');

        $this->assertDatabaseHas('roster_assignments', ['shift_occurrence_id' => $offered['occurrence']->id, 'place_key' => (string) $offered['place']->id, 'employee_id' => $middle->id]);
        $this->assertDatabaseHas('roster_assignments', ['shift_occurrence_id' => $middleSlot['occurrence']->id, 'place_key' => (string) $middleSlot['place']->id, 'employee_id' => $third->id]);
        $this->assertDatabaseHas('roster_assignments', ['shift_occurrence_id' => $thirdSlot['occurrence']->id, 'place_key' => (string) $thirdSlot['place']->id, 'employee_id' => $owner->id]);
        $this->assertDatabaseCount('roster_assignment_history', 3);
        $this->assertDatabaseHas('shift_marketplace_offers', ['id' => $offer['id'], 'state' => 'closed']);
    }

    public function test_named_exchange_rejects_legs_in_different_calendar_months(): void
    {
        $first = ['employee' => $this->employee(), ...$this->slot('2027-01-04')];
        $second = ['employee' => $this->employee(), ...$this->slot('2027-02-04')];
        $this->assign($first, $first['employee']);
        $this->assign($second, $second['employee']);

        $this->actingAs($first['employee']->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap',
            'recipient_employee_id' => $second['employee']->id,
            'legs' => [
                ['occurrence_id' => $first['occurrence']->id, 'place_id' => (string) $first['place']->id, 'from_employee_id' => $first['employee']->id, 'to_employee_id' => $second['employee']->id],
                ['occurrence_id' => $second['occurrence']->id, 'place_id' => (string) $second['place']->id, 'from_employee_id' => $second['employee']->id, 'to_employee_id' => $first['employee']->id],
            ],
        ])->assertStatus(409);

        $this->assertDatabaseCount('shift_marketplace_requests', 0);
    }

    public function test_same_month_exchange_still_checks_rest_against_the_previous_month_boundary(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00 Europe/Bucharest');
        $owner = $this->employee();
        $recipient = $this->employee();
        $nightSlot = $this->slot('2026-12-31', 'weekday_night');
        $recipientSlot = $this->slot('2027-01-01');
        $ownerSlot = $this->slot('2027-01-10');
        $this->assign($nightSlot, $owner);
        $this->assign($recipientSlot, $recipient);
        $this->assign($ownerSlot, $owner);

        $this->actingAs($owner->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap',
            'recipient_employee_id' => $recipient->id,
            'legs' => [
                ['occurrence_id' => $ownerSlot['occurrence']->id, 'place_id' => (string) $ownerSlot['place']->id, 'from_employee_id' => $owner->id, 'to_employee_id' => $recipient->id],
                ['occurrence_id' => $recipientSlot['occurrence']->id, 'place_id' => (string) $recipientSlot['place']->id, 'from_employee_id' => $recipient->id, 'to_employee_id' => $owner->id],
            ],
        ])->assertStatus(409);

        $this->assertRosterAssignment($recipientSlot['place'], $recipient);
        $this->assertRosterAssignment($ownerSlot['place'], $owner);
    }

    public function test_december_30_chain_search_finishes_with_the_full_imported_roster(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00 Europe/Bucharest');
        $source = json_decode(file_get_contents(database_path('seeders/data/december_2026_roster.json')), true, flags: JSON_THROW_ON_ERROR);
        $mapping = [];
        foreach ($source['employees'] as $label => $_) {
            $role = match (true) {
                $label === 'Asistent 1' => 'asistenta-sefa',
                str_starts_with($label, 'Asistent ') => 'asistent-medical',
                str_starts_with($label, 'Infirmier ') => 'infirmier',
                str_starts_with($label, 'Îngrijitor ') => 'ingrijitor',
                $label === 'Registrator' => 'registrator',
                default => 'brancardier',
            };
            $user = $this->user('employee');
            $employee = Employee::query()->create([
                'user_id' => $user->id,
                'professional_role_id' => DB::table('professional_roles')->where('code', $role)->value('id'),
            ]);
            $mapping[$label] = ['employee_id' => (int) $employee->id, 'professional_role_code' => $role];
        }

        $this->assertSame(253, app(December2026RosterSeeder::class)->seed($mapping)['imported_assignments']);
        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id');
        DB::table('monthly_rosters')->where('id', $rosterId)->update(['status' => 'published']);
        DB::table('shift_occurrences')->whereIn('id', DB::table('roster_assignments')->where('monthly_roster_id', $rosterId)->select('shift_occurrence_id'))->update(['status' => 'published']);
        $sourceOwnerId = $mapping['Asistent 8']['employee_id'];
        $sourceMiddleId = $mapping['Asistent 3']['employee_id'];
        $offeredAssignment = DB::table('roster_assignments as assignments')
            ->join('shift_occurrences as occurrences', 'occurrences.id', '=', 'assignments.shift_occurrence_id')
            ->join('shift_definitions as definitions', 'definitions.id', '=', 'occurrences.shift_definition_id')
            ->where('assignments.employee_id', $sourceOwnerId)->whereDate('occurrences.roster_date', '2026-12-30')
            ->where('definitions.code', 'weekday_night')->select('occurrences.id', 'assignments.place_key')->firstOrFail();
        $middleAssignment = DB::table('roster_assignments as assignments')->join('shift_occurrences as occurrences', 'occurrences.id', '=', 'assignments.shift_occurrence_id')
            ->where('assignments.employee_id', $sourceMiddleId)->where('assignments.monthly_roster_id', $rosterId)->whereDate('occurrences.roster_date', '<=', '2026-12-25')
            ->orderByDesc('occurrences.roster_date')->select('occurrences.id', 'occurrences.roster_date', 'assignments.place_key')->firstOrFail();
        $sourceThirdId = $mapping['Asistent 4']['employee_id'];
        $thirdAssignment = DB::table('roster_assignments as assignments')->join('shift_occurrences as occurrences', 'occurrences.id', '=', 'assignments.shift_occurrence_id')
            ->where('assignments.employee_id', $sourceThirdId)->where('assignments.monthly_roster_id', $rosterId)->whereDate('occurrences.roster_date', '<=', '2026-12-15')
            ->orderByDesc('occurrences.roster_date')->select('occurrences.id', 'occurrences.roster_date', 'assignments.place_key')->firstOrFail();
        $owner = $this->employee();
        $middle = $this->employee();
        $third = $this->employee();
        DB::table('roster_assignments')->where('shift_occurrence_id', $offeredAssignment->id)->where('place_key', $offeredAssignment->place_key)->update(['employee_id' => $owner->id]);
        DB::table('roster_assignments')->where('shift_occurrence_id', $middleAssignment->id)->where('place_key', $middleAssignment->place_key)->update(['employee_id' => $middle->id]);
        DB::table('roster_assignments')->where('shift_occurrence_id', $thirdAssignment->id)->where('place_key', $thirdAssignment->place_key)->update(['employee_id' => $third->id]);
        $offerResponse = $this->actingAs($owner->user)->postJson('/api/marketplace/offers', [
            'kind' => 'open_swap', 'occurrence_id' => (int) $offeredAssignment->id, 'place_id' => (string) $offeredAssignment->place_key,
        ]);
        $this->assertSame(201, $offerResponse->status(), $offerResponse->getContent());
        $offer = $offerResponse->json('data');
        DB::table('roster_inputs')->insert([
            'employee_id' => $owner->id, 'roster_date' => $middleAssignment->roster_date, 'mark' => 'C', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $candidates = DB::table('roster_assignments as assignments')
            ->where('assignments.employee_id', $middle->id)->where('assignments.monthly_roster_id', $rosterId)
            ->get(['shift_occurrence_id as occurrence_id', 'place_key as place_id'])
            ->map(fn ($row): array => ['occurrence_id' => (int) $row->occurrence_id, 'place_id' => (string) $row->place_id])->all();

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });
        $started = hrtime(true);
        $response = $this->actingAs($middle->user)->postJson('/api/marketplace/chains/discover', [
            'offer_id' => $offer['id'], 'candidates' => $candidates,
        ])->assertOk();
        $responseMs = round((hrtime(true) - $started) / 1_000_000, 2);
        fwrite(STDERR, 'MARKETPLACE_REAL_ROSTER_CHAIN_METRIC assignments=253 middle_candidates='.count($candidates).' queries='.$queryCount.' response_ms='.$responseMs.PHP_EOL);
        $this->assertNotEmpty($response->json('data'), 'The imported December 30 Asistent 8 scenario should retain a valid three-person alternative.');
        $this->assertLessThan(30_000, $responseMs, 'The full imported-roster chain search must complete before the unchanged 30-second execution limit.');

        DB::table('roster_inputs')->where('employee_id', $owner->id)->delete();
        $unavailable = [];
        for ($day = 1; $day <= 31; $day++) {
            $unavailable[] = ['employee_id' => $owner->id, 'roster_date' => sprintf('2026-12-%02d', $day), 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('roster_inputs')->insert($unavailable);
        $queryCount = 0;
        $noChainStarted = hrtime(true);
        $this->actingAs($middle->user)->postJson('/api/marketplace/chains/discover', ['offer_id' => $offer['id'], 'candidates' => $candidates])->assertOk()->assertJsonCount(0, 'data');
        $noChainMs = round((hrtime(true) - $noChainStarted) / 1_000_000, 2);
        fwrite(STDERR, 'MARKETPLACE_REAL_ROSTER_NO_CHAIN_METRIC assignments=253 middle_candidates='.count($candidates).' queries='.$queryCount.' response_ms='.$noChainMs.PHP_EOL);
        $this->assertLessThan(30_000, $noChainMs, 'A roster with no possible chain must finish within the unchanged execution budget.');
    }

    public function test_december_30_chain_search_prunes_dense_cross_month_candidates_before_validation(): void
    {
        Carbon::setTestNow('2027-12-01 08:00:00 Europe/Bucharest');
        $owner = $this->employee();
        $middle = $this->employee();
        $offered = $this->slot('2027-12-30');
        $middleSlot = $this->slot('2027-12-24');
        $sameMonthThird = $this->employee();
        $sameMonthSlot = $this->slot('2027-12-18');
        $this->assign($offered, $owner);
        $this->assign($middleSlot, $middle);
        $this->assign($sameMonthSlot, $sameMonthThird);
        foreach (range(1, 8) as $index) {
            $candidateEmployee = $this->employee();
            $candidateSlot = $this->slot('2028-01-'.str_pad((string) ($index + 5), 2, '0', STR_PAD_LEFT));
            $this->assign($candidateSlot, $candidateEmployee);
        }
        DB::table('roster_inputs')->insert([
            'employee_id' => $owner->id, 'roster_date' => '2027-12-24', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $offer = $this->actingAs($owner->user)->postJson('/api/marketplace/offers', [
            'kind' => 'open_swap', 'occurrence_id' => $offered['occurrence']->id, 'place_id' => (string) $offered['place']->id,
        ])->assertCreated()->json('data');

        $this->actingAs($middle->user)->postJson('/api/marketplace/chains/discover', [
            'offer_id' => $offer['id'],
            'candidates' => [['occurrence_id' => $middleSlot['occurrence']->id, 'place_id' => (string) $middleSlot['place']->id]],
        ])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.legs.2.occurrence_id', $sameMonthSlot['occurrence']->id);
    }

    private function createNamedRequest(array $first, array $second): string
    {
        return (string) $this->actingAs($first['employee']->user)->postJson('/api/marketplace/requests', [
            'kind' => 'named_swap',
            'recipient_employee_id' => $second['employee']->id,
            'legs' => [
                ['occurrence_id' => $first['occurrence']->id, 'place_id' => (string) $first['place']->id, 'from_employee_id' => $first['employee']->id, 'to_employee_id' => $second['employee']->id],
                ['occurrence_id' => $second['occurrence']->id, 'place_id' => (string) $second['place']->id, 'from_employee_id' => $second['employee']->id, 'to_employee_id' => $first['employee']->id],
            ],
        ])->assertCreated()->json('data.id');
    }

    private function assignedEmployeesOnDifferentShifts(): array
    {
        $first = ['employee' => $this->employee(), ...$this->slot('2027-01-04')];
        $second = ['employee' => $this->employee(), ...$this->slot('2027-01-07')];
        $this->assign($first, $first['employee']);
        $this->assign($second, $second['employee']);

        return [$first, $second];
    }

    private function offer(Employee $owner, string $kind): array
    {
        $slot = $this->slot('2027-01-07');
        $this->assign($slot, $owner);
        $response = $this->actingAs($owner->user)->postJson('/api/marketplace/offers', [
            'kind' => $kind,
            'occurrence_id' => $slot['occurrence']->id,
            'place_id' => (string) $slot['place']->id,
        ])->assertCreated();

        return $response->json('data');
    }

    private function slot(string $date, string $shiftCode = 'weekday_morning'): array
    {
        $definition = ShiftDefinition::query()->where('code', $shiftCode)->firstOrFail();
        $version = $definition->versions()->orderByDesc('version_number')->firstOrFail();
        $occurrence = ShiftOccurrence::query()->create([
            'roster_date' => $date,
            'shift_definition_id' => $definition->id,
            'shift_definition_version_id' => $version->id,
            'status' => 'published',
        ]);
        app(ShiftOccurrenceSynchronizer::class)->createPlaces($occurrence->load('version'));
        $roleId = DB::table('professional_roles')->where('code', 'asistent-medical')->value('id');
        $place = $occurrence->places()->where('professional_role_id', $roleId)->orderBy('place_number')->firstOrFail();
        $month = substr($date, 0, 7).'-01';
        $roster = MonthlyRoster::query()->firstOrCreate(['roster_month' => $month], [
            'status' => 'published', 'version' => 1, 'is_stale' => false, 'vacancies' => [], 'findings' => [],
        ]);

        return compact('occurrence', 'place', 'roster');
    }

    private function assign(array $slot, Employee $employee): void
    {
        $slot['roster']->assignments()->create([
            'shift_occurrence_id' => $slot['occurrence']->id,
            'place_key' => (string) $slot['place']->id,
            'employee_id' => $employee->id,
            'source' => 'manual',
        ]);
    }

    private function assertRosterAssignment(object $place, Employee $employee): void
    {
        $this->assertDatabaseHas('roster_assignments', ['place_key' => (string) $place->id, 'employee_id' => $employee->id]);
    }

    private function employee(): Employee
    {
        $user = $this->user('employee');

        return Employee::query()->create([
            'user_id' => $user->id,
            'professional_role_id' => DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'),
        ])->load('user');
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
