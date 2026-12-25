<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Lectores\Http\DispositivosLinuxController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReaderAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_scan_warns_once_without_creating_a_sale(): void
    {
        config(['cache.stores.file' => ['driver' => 'array'], 'lectores.token_local' => str_repeat('a', 40)]);
        Cache::forgetDriver('file');
        DB::statement('CREATE TABLE tbl_dispositivos (id INTEGER PRIMARY KEY, identificador TEXT, nombre TEXT, tipo TEXT, activo INTEGER)');
        DB::statement('CREATE TABLE tbl_lector_rutas (id_lector INTEGER, vence_en TEXT, token_reserva TEXT)');
        DB::statement('CREATE TABLE tbl_lecturas_usb (id INTEGER PRIMARY KEY, solicitud_id TEXT UNIQUE, id_lector INTEGER, codigo TEXT, reserva TEXT, atendida_en TEXT)');
        DB::statement('CREATE TABLE tbl_venta_individual (id INTEGER PRIMARY KEY, id_dispositivo INTEGER, solicitud_id TEXT)');
        DB::table('tbl_dispositivos')->insert(['identificador' => 'fixture', 'nombre' => 'USB', 'tipo' => 'LECTOR_USB', 'activo' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withToken(config('lectores.token_local'));
        $datos = ['lector' => 'fixture', 'codigo' => '01234565', 'solicitud_id' => (string) Str::uuid()];
        $this->postJson('/api/v1/lectores/local/lecturas', $datos)->assertAccepted()->assertJsonPath('resultado', 'codigo_no_encontrado')->assertJsonPath('audio_navegador', false);
        $this->assertSame(['id' => 1, 'audio_navegador' => false], Cache::store('file')->get('lectores-aviso-desconocido'));
        $this->travel(13)->seconds();
        $this->postJson('/api/v1/lectores/local/lecturas', $datos)->assertAccepted();
        $this->assertNull(Cache::store('file')->get('lectores-aviso-desconocido'));
        $this->assertDatabaseCount('tbl_lecturas_usb', 1);
        Cache::store('file')->put('ventas-individuales-audio-local', true, 3);
        $datos['solicitud_id'] = (string) Str::uuid();
        $this->postJson('/api/v1/lectores/local/lecturas', $datos)->assertAccepted()->assertJsonPath('audio_navegador', true);
        $aviso = Cache::store('file')->get('lectores-aviso-desconocido');
        $this->assertGreaterThan(1, $aviso['id']);
        $this->assertTrue($aviso['audio_navegador']);
        $this->assertDatabaseCount('tbl_venta_individual', 0);
    }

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

    public function test_sync_recovers_legacy_reader_after_restart_without_creating_another_link(): void
    {
        $secreto = str_repeat('a', 40);
        config(['cache.stores.file' => ['driver' => 'array'], 'lectores.token_local' => $secreto]);
        Cache::forgetDriver('file');
        DB::statement('CREATE TABLE tbl_dispositivos (id INTEGER PRIMARY KEY, identificador TEXT, nombre TEXT, tipo TEXT, activo INTEGER, id_usuario INTEGER)');
        DB::statement('CREATE TABLE tbl_lectores_linux (id_lector INTEGER PRIMARY KEY, huella TEXT UNIQUE)');
        $admin = User::create(['nombre_usuario' => 'reinicio_fixture', 'contrasena' => 'clave-ficticia-123']);
        $admin->rol = User::ADMINISTRADOR;
        $admin->save();
        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        foreach ([1, 2] as $id) {
            DB::table('tbl_dispositivos')->insert([
                'id' => $id, 'identificador' => "lector-fixture-$id", 'nombre' => 'Mismo modelo',
                'tipo' => 'LECTOR_USB', 'activo' => true, 'id_usuario' => $admin->id,
            ]);
            DB::table('tbl_lectores_linux')->insert(['id_lector' => $id, 'huella' => hash('sha256', "ruta-$id")]);
        }
        $huella = hash('sha256', 'identidad-estable');
        $equipo = [
            'huella' => $huella, 'huellas_anteriores' => [hash('sha256', 'ruta-2')],
            'nombre' => 'Mismo modelo', 'ruta' => '/dev/input/by-path/lector-event-kbd',
            'clase' => 'teclado', 'permitido' => true, 'accesible' => true,
        ];
        $urlLocal = '/api/v1/lectores/local/dispositivos';
        $cabeceras = ['Authorization' => 'Bearer '.$secreto];

        for ($inicio = 0; $inicio < 2; $inicio++) {
            Cache::store('file')->forget(DispositivosLinuxController::CACHE_KEY);
            $this->getJson('/api/v1/lectores/detectados')->assertJsonPath('agente_conectado', false);
            $this->postJson($urlLocal, ['dispositivos' => [$equipo]], $cabeceras)->assertOk()
                ->assertExactJson([['huella' => $huella, 'identificador' => 'lector-fixture-2']]);
            $this->getJson('/api/v1/lectores/detectados')->assertJsonCount(1, 'dispositivos')
                ->assertJsonPath('dispositivos.0.id_lector', 2);
            $lectores = collect($this->getJson('/api/v1/lectores')->assertOk()->json())->keyBy('id');
            $this->assertTrue($lectores[2]['disponible']);
            $this->assertFalse($lectores[1]['disponible']);
        }

        $equipo['accesible'] = false;
        $this->postJson($urlLocal, ['dispositivos' => [$equipo]], $cabeceras)->assertOk()->assertJsonCount(0);
        $this->assertDatabaseCount('tbl_dispositivos', 2);
        $this->assertDatabaseCount('tbl_lectores_linux', 2);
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
            'lector' => 'prueba-'.$prueba, 'codigo' => '2000000000046', 'solicitud_id' => (string) Str::uuid(),
        ], ['Authorization' => 'Bearer '.$secreto])->assertAccepted();
        $this->getJson('/api/v1/lectores/detectados/pruebas/'.$prueba)->assertOk()->assertJsonPath('codigo', '2000000000046');
        $nuevo = $this->postJson('/api/v1/lectores/detectados', $alta + ['prueba' => $prueba])->assertCreated()->json('id');
        $this->assertDatabaseHas('tbl_dispositivos', ['id' => $nuevo, 'activo' => true]);
        $this->assertDatabaseHas('tbl_dispositivos', ['id' => $anterior, 'activo' => false]);
        $this->assertDatabaseMissing('tbl_lector_rutas', ['id_lector' => $anterior]);
        $this->getJson('/api/v1/lectores/detectados/pruebas/'.$prueba)->assertNotFound();
    }
}
