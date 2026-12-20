<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'clave-de-prueba-123';

    public function test_access_page_and_first_administrator_command(): void
    {
        $this->withoutVite()->get('/acceso')->assertOk()->assertSee('id="acceso"', false);

        $this->artisan('acceso:crear-administrador')
            ->expectsQuestion('Nombre de usuario', 'admin-local')
            ->expectsQuestion('Correo (opcional)', null)
            ->expectsQuestion('Contraseña (12–128 caracteres)', self::PASSWORD)
            ->expectsQuestion('Repite la contraseña', self::PASSWORD)
            ->assertSuccessful();

        $admin = User::sole();
        $this->assertSame(User::ADMINISTRADOR, $admin->rol);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->contrasena));
        $this->artisan('acceso:crear-administrador')->assertFailed();
    }

    public function test_login_and_logout_with_vendor_permissions(): void
    {
        $seller = $this->seller();

        $this->getJson('/api/v1/sesion')->assertUnauthorized();
        $csrf = $this->getJson('/api/v1/sesion/csrf')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('csrf_token');
        $this->assertSame(session()->token(), $csrf);
        $this->assertNotEmpty($csrf);
        $this->postJson('/api/v1/sesion', [
            'nombre_usuario' => $seller->nombre_usuario,
            'password' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('usuario.rol', User::VENDEDOR)
            ->assertJsonMissingPath('usuario.contrasena');

        $this->getJson('/api/v1/sesion')->assertOk()->assertJsonPath('usuario.id', $seller->id);
        $this->getJson('/api/v1/vendedores')->assertForbidden();
        $this->postJson('/api/v1/vendedores')->assertForbidden();
        $this->patchJson('/api/v1/vendedores/'.$seller->id)->assertForbidden();
        $this->putJson('/api/v1/vendedores/'.$seller->id.'/contrasena')->assertForbidden();
        $this->deleteJson('/api/v1/sesion')->assertOk();
        $this->getJson('/api/v1/sesion')->assertUnauthorized();
    }

    public function test_five_failures_lock_the_account_until_the_configured_time(): void
    {
        $this->freezeTime();
        $seller = $this->seller();
        $credentials = ['nombre_usuario' => $seller->nombre_usuario, 'password' => 'incorrecta'];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/sesion', $credentials)->assertUnauthorized()
                ->assertJsonPath('intentos_sesion', $attempt)
                ->assertJsonPath('limite_intentos', 5)
                ->assertJsonPath('reintentar_en', $attempt === 5 ? 900 : 0);
            $this->assertSame($attempt, $seller->fresh()->intentos);
        }

        $this->assertTrue($seller->fresh()->bloqueado_hasta->equalTo(now()->addMinutes(15)->startOfSecond()));
        $credentials['password'] = self::PASSWORD;
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/sesion', $credentials)->assertUnauthorized()
            ->assertJsonPath('reintentar_en', 840);

        $this->travel(14)->minutes();
        $this->postJson('/api/v1/sesion', $credentials)->assertOk();
        $this->assertSame(0, $seller->fresh()->intentos);
        $this->assertNull($seller->fresh()->bloqueado_hasta);
    }

    public function test_session_feedback_does_not_reveal_that_an_account_is_locked_or_exists(): void
    {
        $this->freezeTime();
        $seller = $this->seller();
        $seller->intentos = 5;
        $seller->bloqueado_hasta = now()->addMinutes(10);
        $seller->save();

        $locked = $this->postJson('/api/v1/sesion', [
            'nombre_usuario' => $seller->nombre_usuario, 'password' => 'incorrecta',
        ])->assertUnauthorized()->assertJsonPath('intentos_sesion', 1)
            ->assertJsonPath('reintentar_en', 0)->json();
        $this->postJson('/api/v1/sesion', [
            'nombre_usuario' => 'cuenta-inexistente', 'password' => 'incorrecta',
        ])->assertUnauthorized()->assertExactJson($locked);
    }

    public function test_administrator_manages_only_sellers(): void
    {
        $admin = $this->seller('admin');
        $admin->rol = User::ADMINISTRADOR;
        $admin->save();
        $this->actingAs($admin);

        $data = [
            'nombre_usuario' => 'caja-2',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'rol' => User::ADMINISTRADOR,
        ];

        $id = $this->postJson('/api/v1/vendedores', $data)->assertCreated()
            ->assertJsonMissingPath('contrasena')->json('id');
        $this->postJson('/api/v1/vendedores', $data)->assertUnprocessable()
            ->assertJsonValidationErrors('nombre_usuario');
        $this->assertSame(User::VENDEDOR, User::findOrFail($id)->rol);
        $this->getJson('/api/v1/vendedores')->assertOk()->assertJsonCount(1);
        $this->patchJson('/api/v1/vendedores/'.$admin->id, ['activo' => false])->assertNotFound();
        $this->patchJson('/api/v1/vendedores/'.$id, ['activo' => false])
            ->assertOk()->assertJsonPath('activo', false);
        $this->patchJson('/api/v1/vendedores/'.$id, ['activo' => true])
            ->assertOk()->assertJsonPath('activo', true);

        $this->putJson('/api/v1/vendedores/'.$id.'/contrasena', [
            'password' => 'una-nueva-clave-456',
            'password_confirmation' => 'una-nueva-clave-456',
        ])->assertNoContent();
        $this->assertTrue(Hash::check('una-nueva-clave-456', User::findOrFail($id)->contrasena));
    }

    public function test_existing_session_is_rejected_after_reset_or_deactivation(): void
    {
        $seller = $this->seller();
        $credentials = ['nombre_usuario' => $seller->nombre_usuario, 'password' => self::PASSWORD];
        $this->postJson('/api/v1/sesion', $credentials)->assertOk();

        $seller->update(['contrasena' => Hash::make('una-nueva-clave-456')]);
        Auth::forgetGuards();
        $this->getJson('/api/v1/sesion')->assertUnauthorized();

        $credentials['password'] = 'una-nueva-clave-456';
        $this->postJson('/api/v1/sesion', $credentials)->assertOk();
        $seller->activo = false;
        $seller->save();
        Auth::forgetGuards();
        $this->getJson('/api/v1/sesion')->assertUnauthorized();
        $this->postJson('/api/v1/sesion', $credentials)->assertUnauthorized();
    }

    private function seller(string $name = 'caja-1'): User
    {
        return User::create([
            'nombre_usuario' => $name,
            'contrasena' => Hash::make(self::PASSWORD),
        ]);
    }
}
