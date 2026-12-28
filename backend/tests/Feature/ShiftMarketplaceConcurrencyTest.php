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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ShiftMarketplaceConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_simultaneous_proposals_can_reserve_an_offer_only_once(): void
    {
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2027-01-01 08:00:00 Europe/Bucharest');
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => ['classification' => $dayClass, 'underlying_day_class' => $dayClass, 'is_public_holiday' => false, 'public_holiday_name' => null, 'closure' => ['is_closed' => false], 'automatic_generation_allowed' => true]];
            }
        });

        $owner = $this->employee();
        $firstProposer = $this->employee();
        $secondProposer = $this->employee();
        $ownerSlot = $this->slot('2027-01-10');
        $firstSlot = $this->slot('2027-01-12');
        $secondSlot = $this->slot('2027-01-14');
        $this->assign($ownerSlot, $owner);
        $this->assign($firstSlot, $firstProposer);
        $this->assign($secondSlot, $secondProposer);
        $offer = $this->actingAs($owner->user)->postJson('/api/marketplace/offers', [
            'kind' => 'open_swap', 'occurrence_id' => $ownerSlot['occurrence']->id, 'place_id' => (string) $ownerSlot['place']->id,
        ])->assertCreated()->json('data');

        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION delay_marketplace_request_insert() RETURNS trigger AS $$
            BEGIN
                IF NEW.offer_id IS NOT NULL THEN PERFORM pg_sleep(2); END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::unprepared('CREATE TRIGGER delay_marketplace_request_insert BEFORE INSERT ON shift_marketplace_requests FOR EACH ROW EXECUTE FUNCTION delay_marketplace_request_insert()');

        $connection = config('database.connections.pgsql');
        $environment = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
        ];
        $processes = [];
        try {
            foreach ([[$firstProposer, $firstSlot], [$secondProposer, $secondSlot]] as [$proposer, $slot]) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Support/marketplace-proposal-race.php'), (string) $proposer->user_id,
                    (string) $offer['id'], (string) $slot['occurrence']->id, (string) $slot['place']->id,
                ], base_path(), $environment, null, 30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $process->wait();
            }
            $this->assertSame([0, 2], collect($processes)->map(fn (Process $process): int => (int) $process->getExitCode())->sort()->values()->all(), implode("\n", array_map(fn (Process $process): string => $process->getOutput().$process->getErrorOutput(), $processes)));
            $this->assertSame(1, DB::table('shift_marketplace_requests')->where('offer_id', $offer['id'])->whereIn('state', ['awaiting_owner', 'pending_approval'])->count());
            $this->assertSame('reserved', DB::table('shift_marketplace_offers')->where('id', $offer['id'])->value('state'));
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            DB::unprepared('DROP TRIGGER IF EXISTS delay_marketplace_request_insert ON shift_marketplace_requests');
            DB::unprepared('DROP FUNCTION IF EXISTS delay_marketplace_request_insert()');
            DB::table('shift_marketplace_requests')->where('offer_id', $offer['id'])->delete();
            DB::table('shift_marketplace_offers')->where('id', $offer['id'])->delete();
            DB::table('roster_assignments')->whereIn('shift_occurrence_id', [$ownerSlot['occurrence']->id, $firstSlot['occurrence']->id, $secondSlot['occurrence']->id])->delete();
            DB::table('shift_occurrence_places')->whereIn('shift_occurrence_id', [$ownerSlot['occurrence']->id, $firstSlot['occurrence']->id, $secondSlot['occurrence']->id])->delete();
            ShiftOccurrence::query()->whereIn('id', [$ownerSlot['occurrence']->id, $firstSlot['occurrence']->id, $secondSlot['occurrence']->id])->delete();
            DB::table('monthly_rosters')->whereDate('roster_month', '2027-01-01')->delete();
            Employee::query()->whereIn('id', [$owner->id, $firstProposer->id, $secondProposer->id])->delete();
            User::query()->whereIn('id', [$owner->user_id, $firstProposer->user_id, $secondProposer->user_id])->delete();
            DB::beginTransaction();
        }
    }

    private function employee(): Employee
    {
        $user = User::factory()->make();
        $user->application_role = 'employee';
        $user->save();

        return Employee::query()->create(['user_id' => $user->id, 'professional_role_id' => DB::table('professional_roles')->where('code', 'asistent-medical')->value('id')])->load('user');
    }

    private function slot(string $date): array
    {
        $definition = ShiftDefinition::query()->where('code', 'weekday_morning')->firstOrFail();
        $version = $definition->versions()->orderByDesc('version_number')->firstOrFail();
        $occurrence = ShiftOccurrence::query()->create(['roster_date' => $date, 'shift_definition_id' => $definition->id, 'shift_definition_version_id' => $version->id, 'status' => 'published']);
        app(ShiftOccurrenceSynchronizer::class)->createPlaces($occurrence->load('version'));
        $place = $occurrence->places()->where('professional_role_id', DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'))->orderBy('place_number')->firstOrFail();
        $roster = MonthlyRoster::query()->firstOrCreate(['roster_month' => substr($date, 0, 7).'-01'], ['status' => 'published', 'version' => 1, 'is_stale' => false, 'vacancies' => [], 'findings' => []]);

        return compact('occurrence', 'place', 'roster');
    }

    private function assign(array $slot, Employee $employee): void
    {
        $slot['roster']->assignments()->create(['shift_occurrence_id' => $slot['occurrence']->id, 'place_key' => (string) $slot['place']->id, 'employee_id' => $employee->id, 'source' => 'manual']);
    }
}
