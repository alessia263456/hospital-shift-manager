<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionReferenceDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_migrations_initialize_shift_configuration_without_running_seeders(): void
    {
        $this->assertSame([
            'asistent-medical' => 'Asistent medical',
            'asistenta-sefa' => 'Asistentă șefă',
            'brancardier' => 'Brancardier',
            'infirmier' => 'Infirmier',
            'ingrijitor' => 'Îngrijitor',
            'medic-sef' => 'Medic șef',
            'registrator' => 'Registrator',
        ], DB::table('professional_roles')->orderBy('code')->pluck('name', 'code')->all());

        $this->assertSame([
            'head_nurse_substitute' => 'Înlocuitor asistentă șefă',
            'registrar_substitute' => 'Înlocuitor registrator',
        ], DB::table('qualifications')->orderBy('code')->pluck('name', 'code')->all());

        $response = $this->actingAs(User::factory()->create(['application_role' => 'head_nurse']))
            ->getJson('/api/shift-definitions')
            ->assertOk();

        $this->assertSame([
            'weekday_morning',
            'weekday_afternoon',
            'weekday_night',
            'weekend_morning',
            'weekend_night',
        ], collect($response->json('data'))->pluck('code')->all());

        $this->assertSame([
            ['starts_local' => '07:00:00', 'ends_local' => '15:00:00', 'ends_next_day' => false],
            ['starts_local' => '15:00:00', 'ends_local' => '23:00:00', 'ends_next_day' => false],
            ['starts_local' => '23:00:00', 'ends_local' => '07:00:00', 'ends_next_day' => true],
            ['starts_local' => '07:00:00', 'ends_local' => '19:00:00', 'ends_next_day' => false],
            ['starts_local' => '19:00:00', 'ends_local' => '07:00:00', 'ends_next_day' => true],
        ], collect($response->json('data'))->map(fn (array $definition): array => collect($definition)
            ->only(['starts_local', 'ends_local', 'ends_next_day'])->all())->all());

        $this->assertSame([
            ['asistent-medical' => 3, 'asistenta-sefa' => 1, 'brancardier' => 1, 'ingrijitor' => 1, 'registrator' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
            ['asistent-medical' => 1, 'ingrijitor' => 1],
        ], collect($response->json('data'))->map(fn (array $definition): array => collect($definition['requirements'])
            ->mapWithKeys(fn (array $requirement): array => [$requirement['role_code'] => $requirement['required_count']])
            ->filter(fn (int $count): bool => $count > 0)->sortKeys()->all())->all());
    }

    public function test_existing_database_seeders_do_not_duplicate_or_overwrite_migrated_reference_data(): void
    {
        DB::table('professional_roles')->where('code', 'asistent-medical')->update(['name' => 'Nume profesional personalizat']);
        DB::table('qualifications')->where('code', 'head_nurse_substitute')->update(['name' => 'Calificare personalizată']);
        DB::table('shift_definitions')->where('code', 'weekday_morning')->update(['name' => 'Tură personalizată']);

        $morningId = DB::table('shift_definitions')->where('code', 'weekday_morning')->value('id');
        $versionId = DB::table('shift_definition_versions')->where('shift_definition_id', $morningId)->value('id');
        DB::table('shift_staffing_requirements')
            ->where('shift_definition_version_id', $versionId)
            ->where('professional_role_id', DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'))
            ->update(['required_count' => 6]);

        Artisan::call('db:seed', ['--force' => true]);

        $this->assertSame(7, DB::table('professional_roles')->count());
        $this->assertSame(2, DB::table('qualifications')->count());
        $this->assertSame(5, DB::table('shift_definitions')->count());
        $this->assertSame(5, DB::table('shift_definition_versions')->count());
        $this->assertSame(35, DB::table('shift_staffing_requirements')->count());
        $this->assertSame('Nume profesional personalizat', DB::table('professional_roles')->where('code', 'asistent-medical')->value('name'));
        $this->assertSame('Calificare personalizată', DB::table('qualifications')->where('code', 'head_nurse_substitute')->value('name'));
        $this->assertSame('Tură personalizată', DB::table('shift_definitions')->where('code', 'weekday_morning')->value('name'));
        $this->assertSame(6, (int) DB::table('shift_staffing_requirements')
            ->where('shift_definition_version_id', $versionId)
            ->where('professional_role_id', DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'))
            ->value('required_count'));
    }
}
