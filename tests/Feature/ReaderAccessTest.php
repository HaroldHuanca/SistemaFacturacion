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
    }
}
