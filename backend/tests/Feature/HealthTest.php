<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_returns_success_when_postgresql_is_reachable(): void
    {
        $response = $this->getJson('/health');

        $response
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_health_returns_generic_unavailable_response_when_database_fails(): void
    {
        config([
            'database.connections.pgsql.host' => '127.0.0.1',
            'database.connections.pgsql.port' => 1,
        ]);
        DB::purge('pgsql');

        $response = $this->getJson('/health');

        $response
            ->assertStatus(503)
            ->assertExactJson(['status' => 'unavailable']);

        $this->assertStringNotContainsString('127.0.0.1', $response->getContent());
    }
}
