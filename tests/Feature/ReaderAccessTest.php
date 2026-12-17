<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Modules\Lectores\Http\DispositivosLinuxController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        $this->postJson('/api/v1/lectores/detectados/autorizar')->assertForbidden();
        $this->postJson('/api/v1/lectores/1/reserva', ['modulo' => 'COMPRAS'])->assertForbidden();
    }

    public function test_usb_registration_assigns_operator_and_permission_to_device_only(): void
    {
        DB::statement('CREATE TABLE tbl_dispositivos (id INTEGER PRIMARY KEY, identificador TEXT, nombre TEXT, tipo TEXT, id_almacen INTEGER, activo INTEGER, id_usuario INTEGER)');
        DB::statement('CREATE TABLE tbl_lectores_linux (id_lector INTEGER PRIMARY KEY, huella TEXT UNIQUE)');
        $admin = User::create(['nombre_usuario' => 'admin_fixture', 'contrasena' => 'clave-ficticia-123']);
        $admin->rol = User::ADMINISTRADOR;
        $admin->save();
        $this->actingAs($admin);
        config(['cache.stores.file' => ['driver' => 'array']]);
        Cache::forgetDriver('file');

        foreach ([true, false] as $permitido) {
            $huella = hash('sha256', 'lector-'.(int) $permitido);
            Cache::store('file')->put(DispositivosLinuxController::CACHE_KEY, [compact('huella', 'permitido')]);
            $id = $this->postJson('/api/v1/lectores/detectados', [
                'huella' => $huella, 'nombre' => 'Lector de prueba', 'dedicado_confirmado' => true,
            ])->assertCreated()->json('id');
            $this->assertDatabaseHas('tbl_dispositivos', [
                'id' => $id, 'activo' => $permitido, 'id_usuario' => $admin->id,
                'id_almacen' => DB::table('tbl_almacenes')->where('nombre', 'Tienda principal')->value('id'),
            ]);
            $this->assertDatabaseHas('tbl_lectores_linux', ['id_lector' => $id, 'huella' => $huella]);
        }

        $anterior = DB::table('tbl_dispositivos')->where('activo', true)->value('id');
        DB::statement('CREATE TABLE tbl_lector_rutas (id_lector INTEGER PRIMARY KEY)');
        DB::table('tbl_lector_rutas')->insert(['id_lector' => $anterior]);
        $huella = hash('sha256', 'reemplazo-fixture');
        $equipo = ['huella' => $huella, 'nombre' => 'Lector de reemplazo', 'ruta' => '/dev/input/by-path/lector-event-kbd',
            'clase' => 'teclado', 'permitido' => false, 'autorizado_linux' => false, 'accesible' => false];
        Cache::store('file')->put(DispositivosLinuxController::CACHE_KEY, [$equipo]);
        $alta = ['huella' => $huella, 'nombre' => 'Reemplazo', 'dedicado_confirmado' => true, 'reemplaza' => $anterior];
        $secreto = str_repeat('a', 40);
        $cabeceras = ['Authorization' => 'Bearer '.$secreto];
        config(['lectores.token_local' => $secreto]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->postJson('/api/v1/lectores/detectados/pruebas', $alta)->assertConflict();
        $this->postJson('/api/v1/lectores/detectados/autorizar', $alta)->assertAccepted();
        $urlLocal = '/api/v1/lectores/local/dispositivos';
        $token = $this->postJson($urlLocal, ['dispositivos' => [$equipo]], $cabeceras)
            ->assertOk()->assertJsonPath('0.huella', $huella)->json('0.autorizacion');
        $this->postJson($urlLocal, ['dispositivos' => [$equipo]], $cabeceras)->assertOk()->assertJsonCount(0);
        $equipo = array_replace($equipo, ['permitido' => true, 'autorizado_linux' => true, 'accesible' => true]);
        $this->postJson($urlLocal, ['dispositivos' => [$equipo], 'resultados' => [
            ['huella' => $huella, 'token' => $token, 'estado' => 'autorizado'],
        ]], $cabeceras)->assertOk();
        $this->getJson('/api/v1/lectores/detectados')->assertJsonPath('dispositivos.0.autorizacion', 'autorizado');

        $this->postJson('/api/v1/lectores/detectados', $alta)->assertConflict();
        $prueba = $this->postJson('/api/v1/lectores/detectados/pruebas', $alta)->assertCreated()->json('token');
        $this->postJson('/api/v1/lectores/detectados', $alta + ['prueba' => $prueba])->assertConflict();

        $this->postJson('/api/v1/lectores/local/dispositivos', ['dispositivos' => [$equipo]], ['Authorization' => 'Bearer '.$secreto])
            ->assertOk()->assertJsonPath('0.identificador', 'prueba-'.$prueba);
        $this->postJson('/api/v1/lectores/local/lecturas', [
            'lector' => 'prueba-'.$prueba, 'codigo' => '2000000000046', 'solicitud_id' => (string) \Illuminate\Support\Str::uuid(),
        ], ['Authorization' => 'Bearer '.$secreto])->assertAccepted();
        $this->getJson('/api/v1/lectores/detectados/pruebas/'.$prueba)->assertOk()->assertJsonPath('codigo', '2000000000046');
        $nuevo = $this->postJson('/api/v1/lectores/detectados', $alta + ['prueba' => $prueba])->assertCreated()->json('id');
        $this->assertDatabaseHas('tbl_dispositivos', ['id' => $nuevo, 'activo' => true]);
        $this->assertDatabaseHas('tbl_dispositivos', ['id' => $anterior, 'activo' => false]);
        $this->assertDatabaseMissing('tbl_lector_rutas', ['id_lector' => $anterior]);
        $this->getJson('/api/v1/lectores/detectados/pruebas/'.$prueba)->assertNotFound();
    }
}
