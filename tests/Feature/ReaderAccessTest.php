<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReaderAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_reader_adapter_requires_token_and_registry_requires_admin(): void
    {
        $this->postJson('/api/v1/lectores/local/lecturas')->assertForbidden();
        $this->getJson('/api/v1/lectores/pendientes')->assertUnauthorized();

        $vendedor = User::create(['nombre_usuario' => 'lector_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actingAs($vendedor)->get('/lectores')->assertForbidden();
        $this->postJson('/api/v1/lectores')->assertForbidden();
        $this->postJson('/api/v1/lectores/1/reserva', ['modulo' => 'COMPRAS'])->assertForbidden();
    }
}
