<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualSaleTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/ventas-individuales';

    public function test_guests_cannot_see_or_register_sales(): void
    {
        $this->get('/ventas-individuales')->assertRedirect('/acceso');
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/1/cantidad')->assertUnauthorized();
    }

    public function test_uuid_precision_and_separate_cash_confirmation_are_validated(): void
    {
        $user = User::create(['nombre_usuario' => 'caja_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actingAs($user)->withoutVite()
            ->get('/ventas-individuales')->assertOk()->assertSee('id="ventas-individuales"', false);
        $this->postJson(self::URL, [
            'cantidad' => '1.1234',
            'presentacion' => 1,
            'solicitud_id' => 'no-es-uuid',
            'efectivo_confirmado' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad', 'solicitud_id']);
        $this->postJson(self::URL.'/1/cantidad', ['anterior' => '0', 'cantidad' => '1.1234'])
            ->assertUnprocessable()->assertJsonValidationErrors(['anterior', 'cantidad']);
        $this->postJson(self::URL.'/1/cobro', ['efectivo_confirmado' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('efectivo_confirmado');
        $this->postJson(self::URL, [
            'cantidad' => '0.000',
            'presentacion' => 16777216,
        ])->assertUnprocessable()->assertJsonValidationErrors(['cantidad', 'presentacion']);
    }

    public function test_only_administrator_can_request_annulment_with_full_refund_confirmation(): void
    {
        $path = self::URL.'/1/anulacion';
        $this->postJson($path)->assertUnauthorized();
        $seller = User::create(['nombre_usuario' => 'vendedor_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actingAs($seller)->postJson($path, ['reembolso_confirmado' => true, 'motivo' => 'Prueba'])->assertForbidden();
        $this->deleteJson('/api/v1/sesion')->assertOk();
        $admin = User::forceCreate(['nombre_usuario' => 'admin_fixture', 'contrasena' => 'clave-ficticia-123', 'rol' => User::ADMINISTRADOR]);
        $this->actingAs($admin)->postJson($path, ['reembolso_confirmado' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['reembolso_confirmado', 'motivo']);
    }

    public function test_grouped_payment_requires_authenticated_distinct_lines_and_an_idempotency_key(): void
    {
        $route = self::URL.'/cobros';
        $this->postJson($route)->assertUnauthorized();
        $user = User::create(['nombre_usuario' => 'grupo_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actingAs($user)->postJson($route, ['ventas' => [1, 1], 'solicitud_id' => 'inválido'])
            ->assertUnprocessable()->assertJsonValidationErrors(['ventas.0', 'ventas.1', 'solicitud_id']);
    }
}
