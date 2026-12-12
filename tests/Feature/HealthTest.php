<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_reports_available_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_health_returns_generic_error_when_database_is_unavailable(): void
    {
        config(['database.connections.sqlite.database' => base_path('tests/absent.sqlite')]);

        $this->getJson('/api/v1/health')
            ->assertServiceUnavailable()
            ->assertExactJson(['status' => 'unavailable']);
    }

    public function test_home_loads_the_application_entry_point(): void
    {
        $this->withoutVite();

        $this->get('/')->assertOk()->assertSee('id="app"', false);
    }
}
