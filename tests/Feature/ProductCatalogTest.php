<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/productos';

    public function test_guest_cannot_read_and_seller_cannot_write_catalog(): void
    {
        $this->get('/productos')->assertRedirect('/acceso');
        $this->getJson(self::URL)->assertUnauthorized();
        $this->actingAs($this->user(User::VENDEDOR));
        $this->withoutVite()->get('/productos')->assertOk()->assertSee('id="productos"', false);
        $this->getJson(self::URL)->assertOk();
        $this->getJson(self::URL.'/catalogos')->assertOk()->assertJsonCount(3, 'unidades');
        $this->postJson(self::URL, [])->assertForbidden();
        $this->putJson(self::URL.'/1', [])->assertForbidden();
    }

    public function test_administrator_creates_searches_and_updates_multiple_presentations(): void
    {
        $this->actingAs($this->user(User::ADMINISTRADOR));
        $draft = $this->draft();
        $draft['presentaciones'][] = [
            'nombre' => 'Media unidad',
            'codigo_barras' => 'CAJA-X',
            'factor_conversion' => '0.125',
            'precio_venta' => '0.0050',
            'activo' => true,
        ];

        $created = $this->postJson(self::URL, $draft)->assertCreated()
            ->assertJsonCount(2, 'presentaciones')
            ->assertJsonPath('presentaciones.1.factor_conversion', '0.125')
            ->assertJsonPath('presentaciones.1.precio_venta', '0.0050')
            ->json();

        foreach (['ficticio', 'CAJA-X', '00012', 'INT-X'] as $query) {
            $this->getJson(self::URL.'?q='.$query)
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $created['id']);
        }
        $this->getJson(self::URL.'?q=%25')->assertOk()->assertJsonPath('total', 0);

        DB::table('tbl_productos')->where('id', $created['id'])->update(['precio_compra' => '1.2000']);
        $draft['precio_compra'] = '99.0000';
        $draft['activo'] = false;
        $draft['presentaciones'] = [[
            ...$draft['presentaciones'][0],
            'id' => $created['presentaciones'][0]['id'],
            'activo' => false,
        ]];
        $this->putJson(self::URL.'/'.$created['id'], $draft)->assertOk()
            ->assertJsonPath('activo', false)
            ->assertJsonPath('precio_compra', '1.2000')
            ->assertJsonCount(2, 'presentaciones')
            ->assertJsonPath('presentaciones.0.activo', false);

        $seller = new User(['nombre_usuario' => 'vendedor_fixture', 'contrasena' => 'clave-ficticia-123']);
        $seller->save();
        $this->deleteJson('/api/v1/sesion')->assertOk();
        $this->actingAs($seller)->getJson(self::URL.'/'.$created['id'])->assertOk()
            ->assertJsonMissingPath('precio_compra')->assertJsonMissingPath('fecha_ultimo_costo');
    }

    public function test_invalid_decimals_duplicate_codes_and_foreign_presentations_do_not_change_catalog(): void
    {
        $this->actingAs($this->user(User::ADMINISTRADOR));
        $draft = $this->draft();
        $first = $this->postJson(self::URL, $draft)->assertCreated()->json();

        $second = $this->draft('SEGUNDO', 'ALT-2');
        $second['presentaciones'][0]['factor_conversion'] = '0.0001';
        $second['presentaciones'][0]['precio_venta'] = '1.12345';
        $this->postJson(self::URL, $second)->assertUnprocessable()
            ->assertJsonValidationErrors(['presentaciones.0.factor_conversion', 'presentaciones.0.precio_venta']);

        $duplicate = $this->draft('SEGUNDO');
        $this->postJson(self::URL, $duplicate)->assertUnprocessable();
        $this->assertDatabaseCount('tbl_productos', 1);

        $second = $this->draft('SEGUNDO', 'ALT-2');
        $otherId = $this->postJson(self::URL, $second)->assertCreated()->json('presentaciones.0.id');
        $draft['descripcion'] = 'Cambio descartado';
        $draft['presentaciones'][0]['id'] = $otherId;
        $this->putJson(self::URL.'/'.$first['id'], $draft)->assertUnprocessable()
            ->assertJsonValidationErrors('presentaciones.0.id');
        $this->assertDatabaseHas('tbl_productos', ['id' => $first['id'], 'descripcion' => 'Producto ficticio']);

        $draft = $this->draft();
        $draft['id_unidad'] = 3;
        $this->putJson(self::URL.'/'.$first['id'], $draft)->assertUnprocessable()
            ->assertJsonValidationErrors('id_unidad');
    }

    public function test_cash_suggestions_resolve_active_presentations_by_words_and_codes(): void
    {
        $url = self::URL.'/presentaciones/sugerencias';
        $this->getJson($url.'?q=agua')->assertUnauthorized();
        $this->actingAs($this->user(User::ADMINISTRADOR));
        $draft = $this->draft('PILOTO-AGUA-600', '2000000000046');
        $draft['descripcion'] = 'Agua ficticia 600ml';
        $draft['id_unidad'] = 1;
        $draft['presentaciones'][0]['nombre'] = 'unitaria';
        $draft['presentaciones'][] = [
            ...$draft['presentaciones'][0], 'nombre' => 'paquete de 6 unidades', 'codigo_barras' => '2000000000053',
            'factor_conversion' => '6.000', 'precio_venta' => '15.0000',
        ];
        $producto = $this->postJson(self::URL, $draft)->assertCreated()->json();
        $buscar = fn (string $consulta) => $this->getJson($url.'?'.http_build_query(['q' => $consulta]));
        $buscar('agua 600ml')->assertOk()->assertJsonCount(2)->assertJsonPath('0.nombre', 'unitaria');
        $buscar('agua paquete 6')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', $producto['presentaciones'][1]['id'])->assertJsonPath('0.unidad_fraccionable', false);
        $buscar('2000000000053')->assertOk()->assertJsonCount(1)->assertJsonPath('0.nombre', 'paquete de 6 unidades')
            ->assertJsonPath('0.codigo', '2000000000053')
            ->assertJsonPath('0.codigo_interno', 'PILOTO-AGUA-600')
            ->assertJsonPath('0.id_producto', $producto['id']);
        $buscar('200000000005')->assertOk()->assertJsonCount(1)->assertJsonPath('0.codigo', '2000000000053');
        $buscar('0053')->assertOk()->assertJsonCount(1)->assertJsonPath('0.codigo', '2000000000053');
        $buscar('000053')->assertOk()->assertJsonCount(1)->assertJsonPath('0.codigo', '2000000000053');
        $buscar('PILOTO-AGUA')->assertOk()->assertJsonCount(2)->assertJsonPath('0.codigo', 'PILOTO-AGUA-600');
        $buscar('OTO-AG')->assertOk()->assertJsonCount(2)->assertJsonPath('0.codigo', 'PILOTO-AGUA-600');
        $buscar('UA-600')->assertOk()->assertJsonCount(2)->assertJsonPath('0.codigo', 'PILOTO-AGUA-600');
        $buscar('PILOTO-AGUA-600')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('1.precio_venta', fn ($precio) => (string) $precio === '15' || (string) $precio === '15.0000');
        $this->getJson(self::URL.'?q=200000000005')->assertOk()->assertJsonPath('data.0.id', $producto['id']);
        $this->getJson(self::URL.'?q=0053')->assertOk()->assertJsonPath('data.0.id', $producto['id']);
        $escanear = fn (string $codigo) => $this->getJson($url.'?'.http_build_query(['codigo_barras' => $codigo]));
        $escanear('2000000000053')->assertOk()->assertJsonCount(1)->assertJsonPath('0.nombre', 'paquete de 6 unidades');
        $escanear('200000000005')->assertOk()->assertJsonCount(0);
        $escanear('0053')->assertOk()->assertJsonCount(0);
        $escanear('PILOTO-AGUA-600')->assertOk()->assertJsonCount(0);
        $buscar('%')->assertOk()->assertJsonCount(0);
        DB::table('tbl_presentaciones')->where('id', $producto['presentaciones'][1]['id'])->update(['activo' => false]);
        $buscar('agua paquete')->assertOk()->assertJsonCount(0);
        $escanear('2000000000053')->assertOk()->assertJsonCount(0);
        DB::table('tbl_productos')->where('id', $producto['id'])->update(['activo' => false]);
        $buscar('agua')->assertOk()->assertJsonCount(0);
        $this->getJson($url.'?catalogo=1&q=agua')->assertOk()->assertJsonCount(2);
        DB::table('tbl_presentaciones')->where('id_producto', $producto['id'])->delete();
        $this->getJson($url.'?catalogo=1&q=PILOTO-AGUA')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', null)->assertJsonPath('0.precio_venta', null)
            ->assertJsonPath('0.codigo', 'PILOTO-AGUA-600');
    }

    public function test_code_search_prioritizes_exact_codes_and_endings_before_other_fragments(): void
    {
        $this->actingAs($this->user(User::ADMINISTRADOR));
        $this->postJson(self::URL, $this->draft('REF-1', '05005300'))->assertCreated();
        $this->postJson(self::URL, $this->draft('REF-2', '90000053'))->assertCreated();
        $this->postJson(self::URL, $this->draft('REF-3', '0053'))->assertCreated();

        $this->getJson(self::URL.'/presentaciones/sugerencias?q=0053')->assertOk()->assertJsonCount(3)
            ->assertJsonPath('0.codigo', '0053')
            ->assertJsonPath('1.codigo', '90000053')
            ->assertJsonPath('2.codigo', '05005300');
    }

    public function test_cash_search_accepts_unicode_with_composed_and_decomposed_enye(): void
    {
        $this->actingAs($this->user(User::ADMINISTRADOR));
        $producto = $this->draft();
        $producto['descripcion'] = 'Piña ficticia';
        $this->postJson(self::URL, $producto)->assertCreated();

        foreach (['piña', "pin\u{0303}a"] as $consulta) {
            $query = '?'.http_build_query(['q' => $consulta]);
            $this->getJson(self::URL.'/presentaciones/sugerencias'.$query)
                ->assertOk()->assertJsonPath('0.descripcion', 'Piña ficticia');
        }
    }

    private function user(int $role): User
    {
        $user = new User(['nombre_usuario' => 'fixture_catalogo', 'contrasena' => 'clave-ficticia-123']);
        $user->rol = $role;
        $user->save();

        return $user;
    }

    private function draft(string $internal = 'INT-X', string $barcode = '00012'): array
    {
        return [
            'descripcion' => 'Producto ficticio',
            'codigo_interno' => $internal,
            'id_unidad' => 2,
            'id_categoria' => DB::table('tbl_categorias')->first()?->id
                ?? DB::table('tbl_categorias')->insertGetId(['nombre' => 'Categoría ficticia']),
            'afectacion' => 4,
            'activo' => true,
            'presentaciones' => [[
                'nombre' => 'Bolsa',
                'codigo_barras' => $barcode,
                'factor_conversion' => '1.000',
                'precio_venta' => '2.3456',
                'activo' => true,
            ]],
        ];
    }
}
