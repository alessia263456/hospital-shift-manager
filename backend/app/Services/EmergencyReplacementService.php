<?php

namespace App\Services;

use App\Models\ClassifiedAbsence;
use App\Models\ClassifiedAbsenceAssignment;
use App\Models\EmergencyReplacementChain;
use App\Models\EmergencyReplacementOffer;
use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\RosterAssignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class EmergencyReplacementService
{
    private const TZ = 'Europe/Bucharest';

    public function __construct(
        private readonly RosterLifecycleService $rosters,
        private readonly PayrollReportService $reports,
    ) {}

    /** @return array<string, mixed> */
    public function candidates(ClassifiedAbsence $absence): array
    {
        abort_unless($absence->status === 'active', 409, 'Absența nu mai este activă.');
        $rows = ClassifiedAbsenceAssignment::query()->with('absence')
            ->where('classified_absence_id', $absence->id)->orderBy('roster_date')->orderBy('id')->get();
        $assignments = [];
        foreach ($rows as $row) {
            $dayIsActive = DB::table('classified_absence_days')->where('id', $row->classified_absence_day_id)->where('status', 'active')->exists();
            if (! $dayIsActive || $row->effective_employee_id !== null || $row->replacement_not_needed) {
                continue;
            }
            $assignment = RosterAssignment::query()->whereKey($row->roster_assignment_id)->first();
            if ($assignment === null || $assignment->employee_id !== null) {
                continue;
            }
            $start = $this->shiftStart($assignment->id);
            if ($start->lte(Carbon::now(self::TZ))) {
                continue;
            }
            $assignments[] = [
                'absence_assignment_id' => (int) $row->id,
                'assignment_id' => (int) $row->roster_assignment_id,
                'version' => (int) $row->version,
                'roster_date' => $row->roster_date->toDateString(),
                'monthly_roster_id' => (int) $row->monthly_roster_id,
                'roster_version' => (int) $row->roster_version,
                'shift_starts_at' => $start->toIso8601String(),
                'candidates' => $this->rosters->replacementCandidates((int) $row->roster_assignment_id),
            ];
        }

        return ['absence_id' => (int) $absence->id, 'absence_version' => (int) $absence->version, 'assignments' => $assignments];
    }

    /** @param array<int, array{absence_assignment_id: int, candidate_employee_ids: array<int, int>}> $searches */
    public function launch(ClassifiedAbsence $absence, int $expectedVersion, array $searches, User $actor): array
    {
        return DB::transaction(function () use ($absence, $expectedVersion, $searches, $actor): array {
            $snapshot = ClassifiedAbsence::query()->whereKey($absence->id)->firstOrFail();
            $links = ClassifiedAbsenceAssignment::query()->where('classified_absence_id', $snapshot->id)
                ->whereIn('id', array_column($searches, 'absence_assignment_id'))->orderBy('roster_date')->orderBy('id')->get();
            abort_unless($links->count() === count($searches), 409, 'Una dintre turele selectate nu mai aparține absenței.');
            $months = $links->pluck('roster_date')->map(fn ($date): string => Carbon::parse($date, self::TZ)->format('Y-m'))->unique()->sort()->values();
            foreach ($months as $month) {
                $this->reports->assertSourcesWritable($month);
            }

            $absence = ClassifiedAbsence::query()->whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            abort_unless($absence->status === 'active' && (int) $absence->version === $expectedVersion, 409, 'Absența s-a modificat. Reîncărcați datele.');
            $links = ClassifiedAbsenceAssignment::query()->where('classified_absence_id', $absence->id)
                ->whereIn('id', array_column($searches, 'absence_assignment_id'))->orderBy('roster_date')->orderBy('id')->lockForUpdate()->get();
            abort_if($links->contains(fn (ClassifiedAbsenceAssignment $link): bool => $link->replacement_not_needed), 409, 'O tură selectată este marcată ca neavând nevoie de înlocuitor. Schimbați decizia înainte de lansarea căutării.');
            abort_unless($links->every(fn (ClassifiedAbsenceAssignment $link): bool => DB::table('classified_absence_days')->where('id', $link->classified_absence_day_id)->where('status', 'active')->exists()), 409, 'O zi din absență nu mai este activă.');

            $proposedCandidateIds = collect($searches)->flatMap(fn (array $search): array => $search['candidate_employee_ids'])->unique()->sort()->values()->all();
            DB::table('employees')->whereIn('id', array_merge($proposedCandidateIds, [(int) $absence->employee_id]))->orderBy('id')->lockForUpdate()->get();
            foreach ($months as $month) {
                MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->lockForUpdate()->firstOrFail();
            }
            $links = ClassifiedAbsenceAssignment::query()->whereIn('id', $links->modelKeys())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $created = [];
            foreach ($searches as $search) {
                $link = $links->get((int) $search['absence_assignment_id']);
                abort_unless($link !== null && $link->effective_employee_id === null, 409, 'Tura selectată nu mai este liberă.');
                abort_if($link->replacement_not_needed, 409, 'Tura este marcată ca neavând nevoie de înlocuitor. Schimbați decizia înainte de lansarea căutării.');
                $assignment = RosterAssignment::query()->whereKey($link->roster_assignment_id)->lockForUpdate()->firstOrFail();
                abort_unless($assignment->employee_id === null, 409, 'Tura selectată nu mai este liberă.');
                abort_if(EmergencyReplacementChain::query()->where('classified_absence_assignment_id', $link->id)->whereIn('status', ['offered', 'awaiting_head_nurse'])->exists(), 409, 'Tura are deja o căutare activă.');
                abort_if($this->shiftStart((int) $assignment->id)->lte(Carbon::now(self::TZ)), 409, 'Tura a început și nu mai poate primi înlocuitori.');

                $eligible = array_column($this->rosters->replacementCandidates((int) $assignment->id), 'employee_id');
                $ordered = array_map('intval', $search['candidate_employee_ids']);
                $expected = $eligible;
                sort($expected);
                $supplied = $ordered;
                sort($supplied);
                abort_unless($ordered !== [] && $expected === $supplied, 409, 'Lista candidaților s-a schimbat. Reîncărcați previzualizarea.');

                $chain = EmergencyReplacementChain::query()->create([
                    'classified_absence_id' => $absence->id, 'classified_absence_assignment_id' => $link->id,
                    'started_by_user_id' => $actor->id, 'status' => 'offered', 'current_position' => 1, 'version' => 1,
                ]);
                foreach ($ordered as $position => $candidateId) {
                    EmergencyReplacementOffer::query()->create([
                        'emergency_replacement_chain_id' => $chain->id, 'candidate_employee_id' => $candidateId,
                        'position' => $position + 1, 'state' => 'queued', 'version' => 1,
                    ]);
                }
                $offer = $chain->offers()->where('position', 1)->firstOrFail();
                $this->offer($chain, $offer, $assignment);
                $this->history($chain, $offer, $actor, 'search_started', ['ordered_candidate_ids' => $ordered]);
                $created[] = $this->serializeChain($chain->fresh());
            }

            return ['absence_id' => (int) $absence->id, 'absence_version' => (int) $absence->version, 'chains' => $created];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function respond(EmergencyReplacementOffer $offer, string $decision, User $actor): array
    {
        return DB::transaction(function () use ($offer, $decision, $actor): array {
            $chain = EmergencyReplacementChain::query()->whereKey($offer->emergency_replacement_chain_id)->lockForUpdate()->firstOrFail();
            $offer = EmergencyReplacementOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            $employee = Employee::query()->where('user_id', $actor->id)->firstOrFail();
            abort_unless((int) $offer->candidate_employee_id === (int) $employee->id, 403, 'Oferta destinată altui angajat.');
            abort_unless($chain->status === 'offered' && (int) $chain->current_position === (int) $offer->position && $offer->state === 'offered', 409, 'Oferta nu mai este activă.');
            $assignment = RosterAssignment::query()->whereKey($chain->absenceAssignment->roster_assignment_id)->firstOrFail();
            if ($this->shiftStart((int) $assignment->id)->lte(Carbon::now(self::TZ))) {
                $this->closeAtCutoff($chain, $offer, $actor);

                return ['http_status' => 409, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
            }
            if ($offer->deadline_at === null || $offer->deadline_at->lte(Carbon::now(self::TZ))) {
                $offer->fill(['state' => 'expired', 'responded_at' => now(), 'version' => $offer->version + 1])->save();
                $this->history($chain, $offer, null, 'offer_expired', []);
                $this->advance($chain, $actor);

                return ['http_status' => 409, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
            }

            $offer->fill(['state' => $decision === 'accept' ? 'accepted' : 'declined', 'responded_at' => now(), 'version' => $offer->version + 1])->save();
            $this->history($chain, $offer, $actor, $decision === 'accept' ? 'candidate_accepted' : 'candidate_declined', []);
            if ($decision === 'accept') {
                $chain->fill(['status' => 'awaiting_head_nurse', 'version' => $chain->version + 1])->save();
            } else {
                $this->advance($chain, $actor);
            }

            return ['http_status' => 200, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function decide(EmergencyReplacementOffer $offer, string $decision, User $actor): array
    {
        return DB::transaction(function () use ($offer, $decision, $actor): array {
            $snapshot = EmergencyReplacementOffer::query()->with('chain.absenceAssignment')->whereKey($offer->id)->firstOrFail();
            $assignmentSnapshot = RosterAssignment::query()->with('roster')->whereKey($snapshot->chain->absenceAssignment->roster_assignment_id)->firstOrFail();
            $month = $assignmentSnapshot->roster->roster_month->format('Y-m');
            if ($decision === 'approve') {
                $this->reports->assertSourcesWritable($month);
            }
            $roster = $decision === 'approve'
                ? MonthlyRoster::query()->whereKey($assignmentSnapshot->monthly_roster_id)->lockForUpdate()->firstOrFail()
                : MonthlyRoster::query()->whereKey($assignmentSnapshot->monthly_roster_id)->firstOrFail();
            $candidateIds = [$snapshot->candidate_employee_id, $snapshot->chain->absence->employee_id];
            DB::table('employees')->whereIn('id', $candidateIds)->orderBy('id')->lockForUpdate()->get();
            $chain = EmergencyReplacementChain::query()->whereKey($snapshot->emergency_replacement_chain_id)->lockForUpdate()->firstOrFail();
            $offer = EmergencyReplacementOffer::query()->whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            abort_unless($chain->status === 'awaiting_head_nurse' && (int) $chain->current_position === (int) $offer->position && $offer->state === 'accepted', 409, 'Oferta acceptată nu mai este în așteptarea aprobării.');
            $assignment = RosterAssignment::query()->whereKey($chain->absenceAssignment->roster_assignment_id)->lockForUpdate()->firstOrFail();
            abort_unless($assignment->employee_id === null && $chain->absenceAssignment->effective_employee_id === null, 409, 'Tura a fost ocupată între timp.');
            if ($this->shiftStart((int) $assignment->id)->lte(Carbon::now(self::TZ))) {
                $this->closeAtCutoff($chain, $offer, $actor);

                return ['http_status' => 409, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
            }

            if ($decision === 'reject') {
                $offer->fill(['state' => 'rejected', 'reviewed_at' => now(), 'version' => $offer->version + 1])->save();
                $this->history($chain, $offer, $actor, 'head_nurse_rejected', []);
                $this->advance($chain, $actor);

                return ['http_status' => 200, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
            }

            $hours = $this->rosters->replacementCandidateHours((int) $assignment->id, (int) $offer->candidate_employee_id);
            if ($hours === null) {
                $offer->fill(['state' => 'invalid', 'reviewed_at' => now(), 'invalidation_reason' => 'Angajatul nu mai respectă regulile actuale ale graficului.', 'version' => $offer->version + 1])->save();
                $this->history($chain, $offer, $actor, 'candidate_invalidated', ['reason' => $offer->invalidation_reason]);
                $this->advance($chain, $actor);

                return ['http_status' => 200, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
            }

            $historyId = DB::table('roster_assignment_history')->insertGetId([
                'monthly_roster_id' => $roster->id, 'shift_occurrence_id' => $assignment->shift_occurrence_id,
                'place_key' => $assignment->place_key, 'previous_employee_id' => null,
                'current_employee_id' => $offer->candidate_employee_id, 'changed_by_user_id' => $actor->id,
                'source' => 'manual', 'reason' => 'Înlocuire de urgență', 'created_at' => now(),
            ]);
            $assignment->fill(['employee_id' => $offer->candidate_employee_id, 'source' => 'manual'])->save();
            $link = ClassifiedAbsenceAssignment::query()->whereKey($chain->classified_absence_assignment_id)->lockForUpdate()->firstOrFail();
            $link->fill(['effective_employee_id' => $offer->candidate_employee_id, 'assignment_history_id' => $historyId, 'version' => $link->version + 1])->save();
            $roster->increment('version');
            $offer->fill(['state' => 'approved', 'reviewed_at' => now(), 'version' => $offer->version + 1])->save();
            $chain->fill(['status' => 'filled', 'version' => $chain->version + 1])->save();
            $this->history($chain, $offer, $actor, 'replacement_approved', ['employee_id' => (int) $offer->candidate_employee_id, 'assignment_history_id' => (int) $historyId]);
            DB::table('classified_absence_history')->insert([
                'classified_absence_id' => $chain->classified_absence_id, 'actor_user_id' => $actor->id,
                'action' => 'replacement_approved', 'changes' => json_encode(['chain_id' => (int) $chain->id, 'offer_id' => (int) $offer->id, 'employee_id' => (int) $offer->candidate_employee_id, 'assignment_history_id' => (int) $historyId], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return ['http_status' => 200, 'data' => ['chain' => $this->serializeChain($chain->fresh())]];
        }, 3);
    }

    /** @return array<int, array<string, mixed>> */
    public function forAbsence(int $absenceId): array
    {
        return EmergencyReplacementChain::query()->where('classified_absence_id', $absenceId)->orderBy('id')->get()
            ->map(fn (EmergencyReplacementChain $chain): array => $this->serializeChain($chain))->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function overview(): array
    {
        return EmergencyReplacementChain::query()->whereIn('status', ['offered', 'awaiting_head_nurse'])
            ->orderBy('id')->get()
            ->map(fn (EmergencyReplacementChain $chain): array => $this->serializeChain($chain))->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function mine(User $actor): array
    {
        $employeeId = Employee::query()->where('user_id', $actor->id)->value('id');
        if ($employeeId === null) {
            return [];
        }

        return EmergencyReplacementOffer::query()->where('candidate_employee_id', $employeeId)->whereIn('state', ['offered', 'accepted', 'declined', 'expired', 'invalid', 'approved', 'rejected'])->orderBy('id')->get()
            ->map(fn (EmergencyReplacementOffer $offer): array => $this->serializeOffer($offer))->all();
    }

    public function expireDueOffers(): int
    {
        $ids = EmergencyReplacementOffer::query()->where('state', 'offered')->whereNotNull('deadline_at')->where('deadline_at', '<=', Carbon::now(self::TZ))->orderBy('id')->pluck('id');
        $expired = 0;
        foreach ($ids as $id) {
            $didExpire = DB::transaction(function () use ($id): bool {
                $offer = EmergencyReplacementOffer::query()->whereKey($id)->first();
                if ($offer === null) {
                    return false;
                }
                $chain = EmergencyReplacementChain::query()->whereKey($offer->emergency_replacement_chain_id)->lockForUpdate()->firstOrFail();
                $offer = EmergencyReplacementOffer::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($offer->state !== 'offered' || $offer->deadline_at?->gt(Carbon::now(self::TZ)) || $chain->status !== 'offered' || (int) $chain->current_position !== (int) $offer->position) {
                    return false;
                }
                $offer->fill(['state' => 'expired', 'responded_at' => now(), 'version' => $offer->version + 1])->save();
                $this->history($chain, $offer, null, 'offer_expired', []);
                $this->advance($chain, null);

                return true;
            }, 3);
            if ($didExpire) {
                $expired++;
            }
        }

        $cutoffChainIds = EmergencyReplacementChain::query()->where('status', 'awaiting_head_nurse')->orderBy('id')->pluck('id');
        foreach ($cutoffChainIds as $chainId) {
            $didClose = DB::transaction(function () use ($chainId): bool {
                $chain = EmergencyReplacementChain::query()->whereKey($chainId)->lockForUpdate()->first();
                if ($chain === null || $chain->status !== 'awaiting_head_nurse') {
                    return false;
                }
                $assignment = RosterAssignment::query()->whereKey($chain->absenceAssignment->roster_assignment_id)->firstOrFail();
                if ($this->shiftStart((int) $assignment->id)->gt(Carbon::now(self::TZ))) {
                    return false;
                }
                $offer = EmergencyReplacementOffer::query()->where('emergency_replacement_chain_id', $chain->id)
                    ->where('position', $chain->current_position)->lockForUpdate()->firstOrFail();
                if ($offer->state !== 'accepted') {
                    return false;
                }
                $this->closeAtCutoff($chain, $offer, null);

                return true;
            }, 3);
            if ($didClose) {
                $expired++;
            }
        }

        return $expired;
    }

    private function offer(EmergencyReplacementChain $chain, EmergencyReplacementOffer $offer, RosterAssignment $assignment): void
    {
        $start = $this->shiftStart((int) $assignment->id);
        $deadline = Carbon::now(self::TZ)->addMinutes(10)->min($start);
        $offer->fill(['state' => 'offered', 'offered_at' => now(), 'deadline_at' => $deadline, 'version' => $offer->version + 1])->save();
        $chain->fill(['current_position' => $offer->position, 'status' => 'offered', 'version' => $chain->version + 1])->save();
    }

    private function advance(EmergencyReplacementChain $chain, ?User $actor): void
    {
        $assignment = RosterAssignment::query()->whereKey($chain->absenceAssignment->roster_assignment_id)->firstOrFail();
        if ($this->shiftStart((int) $assignment->id)->lte(Carbon::now(self::TZ))) {
            $chain->fill(['status' => 'exhausted', 'version' => $chain->version + 1])->save();
            $this->history($chain, null, $actor, 'shift_cutoff_reached', []);

            return;
        }
        $nextPosition = (int) $chain->current_position + 1;
        while (($next = $chain->offers()->where('position', $nextPosition)->lockForUpdate()->first()) !== null) {
            $hours = $this->rosters->replacementCandidateHours((int) $assignment->id, (int) $next->candidate_employee_id);
            if ($hours !== null) {
                $this->offer($chain, $next, $assignment);
                $this->history($chain, $next, $actor, 'offer_advanced', ['position' => $nextPosition]);

                return;
            }
            $next->fill(['state' => 'invalid', 'reviewed_at' => now(), 'invalidation_reason' => 'Angajatul nu mai respectă regulile actuale ale graficului.', 'version' => $next->version + 1])->save();
            $this->history($chain, $next, $actor, 'candidate_invalidated', ['reason' => $next->invalidation_reason]);
            $nextPosition++;
        }
        $chain->fill(['status' => 'exhausted', 'version' => $chain->version + 1])->save();
        $this->history($chain, null, $actor, 'search_exhausted', []);
    }

    private function closeAtCutoff(EmergencyReplacementChain $chain, EmergencyReplacementOffer $offer, ?User $actor): void
    {
        $offer->fill(['state' => 'expired', 'responded_at' => now(), 'reviewed_at' => now(), 'version' => $offer->version + 1])->save();
        $chain->fill(['status' => 'exhausted', 'version' => $chain->version + 1])->save();
        $this->history($chain, $offer, $actor, 'shift_cutoff_reached', []);
    }

    /** @return array<string, mixed> */
    private function serializeChain(EmergencyReplacementChain $chain): array
    {
        $offers = EmergencyReplacementOffer::query()->with('candidate.user')->where('emergency_replacement_chain_id', $chain->id)->orderBy('position')->get();
        $link = ClassifiedAbsenceAssignment::query()->whereKey($chain->classified_absence_assignment_id)->first();
        $current = $offers->first(fn (EmergencyReplacementOffer $offer): bool => (int) $offer->position === (int) $chain->current_position);
        $history = DB::table('emergency_replacement_history')->where('emergency_replacement_chain_id', $chain->id)->orderBy('id')->get();
        $context = $this->shiftContext($chain);

        return [
            'id' => (int) $chain->id, 'absence_id' => (int) $chain->classified_absence_id,
            'absence_assignment_id' => (int) $chain->classified_absence_assignment_id,
            'assignment_id' => (int) ($link?->roster_assignment_id ?? 0), 'roster_date' => $link?->roster_date?->toDateString(),
            'shift_starts_at' => $link === null ? null : $this->shiftStart((int) $link->roster_assignment_id)->toIso8601String(),
            'status' => $chain->status, 'version' => (int) $chain->version, 'current_position' => (int) $chain->current_position,
            ...$context,
            'current_offer' => $current === null || ! in_array($current->state, ['offered', 'accepted'], true) ? null : $this->serializeOffer($current),
            'offers' => $offers->map(fn (EmergencyReplacementOffer $offer): array => $this->serializeOffer($offer))->all(),
            'history' => $history->map(fn (object $row): array => ['id' => (int) $row->id, 'offer_id' => $row->emergency_replacement_offer_id === null ? null : (int) $row->emergency_replacement_offer_id, 'event' => $row->event, 'details' => json_decode($row->details, true), 'created_at' => Carbon::parse($row->created_at)->toIso8601String()])->all(),
            'created_at' => $chain->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function serializeOffer(EmergencyReplacementOffer $offer): array
    {
        $offer->loadMissing('candidate.user');
        $chain = EmergencyReplacementChain::query()->whereKey($offer->emergency_replacement_chain_id)->firstOrFail();

        return [
            'id' => (int) $offer->id, 'chain_id' => (int) $offer->emergency_replacement_chain_id,
            'candidate_employee_id' => (int) $offer->candidate_employee_id, 'candidate_name' => $offer->candidate?->user?->name,
            'position' => (int) $offer->position, 'state' => $offer->state,
            'offered_at' => $offer->offered_at?->toIso8601String(), 'deadline_at' => $offer->deadline_at?->toIso8601String(),
            'responded_at' => $offer->responded_at?->toIso8601String(), 'reviewed_at' => $offer->reviewed_at?->toIso8601String(),
            'invalidation_reason' => $offer->invalidation_reason, 'version' => (int) $offer->version,
            ...$this->shiftContext($chain),
        ];
    }

    /** @return array{roster_date: ?string, absent_employee_name: ?string, shift_name: ?string, starts_local: ?string, ends_local: ?string} */
    private function shiftContext(EmergencyReplacementChain $chain): array
    {
        $assignment = RosterAssignment::query()->with(['occurrence.definition', 'occurrence.version', 'roster'])
            ->whereKey($chain->absenceAssignment->roster_assignment_id)->first();
        $employeeName = $chain->absence->employee()->with('user')->first()?->user?->name;

        return [
            'roster_date' => $assignment?->occurrence?->roster_date?->toDateString(),
            'absent_employee_name' => $employeeName,
            'shift_name' => $assignment?->occurrence?->definition?->name,
            'starts_local' => $assignment?->occurrence?->version?->starts_local === null ? null : substr((string) $assignment->occurrence->version->starts_local, 0, 8),
            'ends_local' => $assignment?->occurrence?->version?->ends_local === null ? null : substr((string) $assignment->occurrence->version->ends_local, 0, 8),
        ];
    }

    private function history(EmergencyReplacementChain $chain, ?EmergencyReplacementOffer $offer, ?User $actor, string $event, array $details): void
    {
        DB::table('emergency_replacement_history')->insert([
            'emergency_replacement_chain_id' => $chain->id,
            'emergency_replacement_offer_id' => $offer?->id,
            'actor_user_id' => $actor?->id,
            'event' => $event,
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);
    }

    private function shiftStart(int $assignmentId): Carbon
    {
        $assignment = RosterAssignment::query()->with('occurrence.version')->findOrFail($assignmentId);

        return Carbon::createFromFormat('!Y-m-d H:i:s', $assignment->occurrence->roster_date->toDateString().' '.substr((string) $assignment->occurrence->version->starts_local, 0, 8), self::TZ);
    }
}
