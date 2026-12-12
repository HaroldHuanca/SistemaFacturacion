<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_routes_require_an_administrator_and_receipt_confirmation(): void
    {
        $this->get('/compras')->assertRedirect('/acceso');
        $this->getJson('/api/v1/compras')->assertUnauthorized();

        $seller = User::create(['nombre_usuario' => 'vendedor_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actingAs($seller)->getJson('/api/v1/compras')->assertForbidden();
        $this->postJson('/api/v1/compras/1/recepcion', ['recepcion_confirmada' => true])->assertForbidden();
        $this->deleteJson('/api/v1/sesion')->assertOk();

        $admin = User::forceCreate(['nombre_usuario' => 'admin_fixture', 'contrasena' => 'clave-ficticia-123', 'rol' => User::ADMINISTRADOR]);
        $this->actingAs($admin)->withoutVite()->get('/compras')->assertOk()->assertSee('id="compras"', false);
        $this->postJson('/api/v1/compras/1/recepcion', ['recepcion_confirmada' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('recepcion_confirmada');
    }
}
