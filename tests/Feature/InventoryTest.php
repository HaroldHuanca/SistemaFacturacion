<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_and_negative_adjustment_are_audited_and_stale_requests_are_rejected(): void
    {
        [$product, $admin] = $this->fixtures();
        $this->actingAs($admin);
        $url = '/api/v1/inventario/'.$product;
        $this->getJson($url)->assertOk()->assertJsonPath('ultimo_movimiento', 0);
        $first = $this->postJson($url.'/ajustes', $this->data('2.125', 0))->assertCreated()
            ->assertJsonPath('cantidad', '2.125')->json('movimiento');

        $second = $this->postJson($url.'/ajustes', $this->data('-0.125', $first))->assertCreated()
            ->assertJsonPath('stock_negativo', true)->json('movimiento');
        $this->postJson($url.'/ajustes', $this->data('-0.125', $first))->assertConflict();
        $this->postJson($url.'/ajustes', $this->data('-0.125', $second))->assertUnprocessable();
        $this->getJson($url)->assertOk()
            ->assertJsonPath('ultimo_movimiento', $second)
            ->assertJsonPath('movimientos.data.0.tipo', 'AJUSTE')
            ->assertJsonPath('movimientos.data.1.tipo', 'INICIAL');
        $this->assertDatabaseHas('tbl_movimientos_inventario', [
            'id' => $second, 'id_usuario' => $admin->id, 'cantidad' => '-2.250',
            'stock_anterior' => '2.125', 'stock_posterior' => '-0.125', 'motivo' => 'Conteo ficticio',
        ]);
        $this->assertDatabaseCount('tbl_movimientos_inventario', 2);
    }

    public function test_precision_whole_units_and_delta_limits_preserve_current_stock(): void
    {
        [$product, $admin] = $this->fixtures(1);
        $this->actingAs($admin);
        $url = '/api/v1/inventario/'.$product.'/ajustes';
        foreach (['1.2345', '0.500', '1000000'] as $invalid) {
            $this->postJson($url, $this->data($invalid, 0))->assertUnprocessable()->assertJsonValidationErrors('cantidad');
        }
        $last = $this->postJson($url, $this->data('999999', 0))->assertCreated()->json('movimiento');
        $this->postJson($url, $this->data('-999999', $last))->assertUnprocessable()->assertJsonValidationErrors('cantidad');
        $this->assertDatabaseHas('tbl_existencias', ['id_producto' => $product, 'cantidad' => 999999]);
        $this->assertDatabaseCount('tbl_movimientos_inventario', 1);
    }

    public function test_seller_can_read_inventory_but_cannot_adjust_it(): void
    {
        [$product, $seller] = $this->fixtures(2, User::VENDEDOR);
        $this->getJson('/api/v1/inventario')->assertUnauthorized();
        $this->actingAs($seller)->withoutVite()->get('/inventario')->assertOk()->assertSee('id="inventario"', false);
        $this->getJson('/api/v1/inventario?q=000-X')->assertOk()->assertJsonPath('existencias.data.0.id', $product);
        $this->postJson('/api/v1/inventario/'.$product.'/ajustes', $this->data('2', 0))->assertForbidden();
        $this->assertDatabaseCount('tbl_movimientos_inventario', 0);
    }

    private function fixtures(int $unit = 2, int $role = User::ADMINISTRADOR): array
    {
        $user = User::forceCreate(['nombre_usuario' => 'inventario_fixture', 'contrasena' => 'clave-ficticia-123', 'rol' => $role]);
        $category = DB::table('tbl_categorias')->insertGetId(['nombre' => 'Categoría ficticia']);
        $product = DB::table('tbl_productos')->insertGetId([
            'descripcion' => 'Producto ficticio', 'id_unidad' => $unit, 'id_categoria' => $category,
        ]);
        DB::table('tbl_presentaciones')->insert([
            'id_producto' => $product, 'nombre' => 'Ficticia', 'codigo_barras' => '000-X', 'factor_conversion' => 1, 'precio_venta' => 1,
        ]);

        return [$product, $user];
    }

    private function data(string $quantity, int $last): array
    {
        return ['almacen' => 1, 'cantidad' => $quantity, 'ultimo_movimiento' => $last, 'motivo' => 'Conteo ficticio'];
    }
}
