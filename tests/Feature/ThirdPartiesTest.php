<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThirdPartiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Las tablas V3 de ventas y compras se instalan con SQL nativo de MariaDB.
        Schema::create('tbl_tipos_documento', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('descripcion');
        });
        DB::table('tbl_tipos_documento')->insert([
            ['id' => 0, 'descripcion' => 'Sin documento'],
            ['id' => 1, 'descripcion' => 'DNI'],
            ['id' => 2, 'descripcion' => 'RUC'],
        ]);

        foreach (['tbl_clientes', 'tbl_proveedores'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->increments('id');
                $table->string('nombre');
                $table->unsignedTinyInteger('tipo_documento');
                $table->string('documento')->nullable();
                $table->string('telefono')->nullable();
                $table->string('direccion')->nullable();
                $table->boolean('activo')->default(true);
                $table->unique(['tipo_documento', 'documento']);
                $table->foreign('tipo_documento')->references('id')->on('tbl_tipos_documento');
            });
        }
    }

    public function test_seller_can_create_and_find_active_clients_but_cannot_edit_or_manage_suppliers(): void
    {
        $this->getJson('/api/v1/clientes')->assertUnauthorized();
        $this->actingAs($this->user(User::VENDEDOR));
        $data = ['nombre' => 'Cliente ficticio', 'tipo_documento' => 1, 'documento' => '01234567', 'telefono' => '0123456'];
        $id = $this->postJson('/api/v1/clientes', $data)->assertCreated()->assertJsonPath('documento', '01234567')->json('id');
        $this->postJson('/api/v1/clientes', $data)->assertUnprocessable()->assertJsonValidationErrors('documento');
        $this->getJson('/api/v1/clientes?q=01234567')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonMissingPath('data.0.telefono');
        $this->putJson('/api/v1/clientes/'.$id, $data)->assertForbidden();
        $this->getJson('/api/v1/proveedores')->assertForbidden();
        DB::table('tbl_clientes')->where('id', $id)->update(['activo' => false]);
        $this->getJson('/api/v1/clientes?q=01234567')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_administrator_can_manage_suppliers_using_the_same_validation_as_purchases(): void
    {
        $this->actingAs($this->user(User::ADMINISTRADOR));
        $this->withoutVite()->get('/proveedores')->assertOk()->assertSee('data-catalogo="proveedores"', false);
        $data = ['nombre' => 'Proveedor ficticio', 'tipo_documento' => 2, 'documento' => '20123456789'];
        $this->postJson('/api/v1/proveedores', ['nombre' => 'Incompleto', 'tipo_documento' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('documento');
        $id = $this->postJson('/api/v1/compras/proveedores', $data)->assertCreated()->json('id');
        $this->postJson('/api/v1/proveedores', $data)->assertUnprocessable()->assertJsonValidationErrors('documento');
        $this->putJson('/api/v1/proveedores/'.$id, $data + ['activo' => false])->assertOk()->assertJsonPath('activo', false);
        $this->getJson('/api/v1/proveedores?q=20123456789&estado=inactivos')->assertOk()->assertJsonPath('data.0.activo', false);
        $this->putJson('/api/v1/proveedores/'.$id, ['nombre' => $data['nombre'], 'tipo_documento' => 0, 'activo' => true])
            ->assertOk()->assertJsonPath('documento', null);
    }

    private function user(int $role): User
    {
        return User::forceCreate(['nombre_usuario' => 'terceros_fixture', 'contrasena' => 'clave-ficticia-123', 'rol' => $role]);
    }
}
