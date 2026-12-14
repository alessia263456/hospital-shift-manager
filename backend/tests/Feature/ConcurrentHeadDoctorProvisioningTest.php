<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentHeadDoctorProvisioningTest extends TestCase
{
    use DatabaseMigrations;

    public function test_simultaneous_initial_head_doctor_provisioning_creates_exactly_one_account(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION delay_head_doctor_insert() RETURNS trigger AS $$
            BEGIN
                IF NEW.application_role = 'head_doctor' THEN
                    PERFORM pg_sleep(2);
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::unprepared('CREATE TRIGGER delay_head_doctor_insert BEFORE INSERT ON users FOR EACH ROW EXECUTE FUNCTION delay_head_doctor_insert()');

        $connection = config('database.connections.pgsql');
        $environment = [
            'APP_ENV' => 'testing',
            'APP_KEY' => config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => $connection['password'],
            'HASH_DRIVER' => 'argon2id',
        ];

        $processes = [];

        try {
            foreach ([1, 2] as $attempt) {
                $process = new Process([
                    PHP_BINARY,
                    base_path('artisan'),
                    'accounts:provision-initial-head-doctor',
                    '--name=Concurrent Doctor '.$attempt,
                    '--email=concurrent-doctor-'.$attempt.'@example.test',
                ], base_path(), $environment, "concurrent test passphrase {$attempt}\n", 30);

                $process->start();
                $processes[] = $process;
            }

            foreach ($processes as $process) {
                $process->wait();
            }

            $exitCodes = array_map(fn (Process $process): int => $process->getExitCode(), $processes);
            sort($exitCodes);

            $this->assertSame([0, 1], $exitCodes, implode("\n", array_map(fn (Process $process): string => $process->getOutput().$process->getErrorOutput(), $processes)));
            $this->assertSame(1, DB::table('users')->where('application_role', 'head_doctor')->count());
            $this->assertSame(1, DB::table('users')->count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            DB::table('users')->delete();
            DB::table('shift_staffing_requirements')->delete();
            DB::table('shift_definition_versions')->delete();
            DB::table('shift_definitions')->delete();
            DB::unprepared('DROP TRIGGER IF EXISTS delay_head_doctor_insert ON users');
            DB::unprepared('DROP FUNCTION IF EXISTS delay_head_doctor_insert()');
        }
    }
}
