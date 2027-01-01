<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportarCatalogoProduccionTest extends TestCase
{
    use RefreshDatabase;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::getDatabaseName());
        DB::connection()->setDatabaseName('tienda_prueba_catalogo');
        config(['comprobantes.produccion_base' => 'tienda_operativa']);
        $this->archivo = tempnam(sys_get_temp_dir(), 'catalogo-fixture-');
        file_put_contents($this->archivo, <<<'SQL'
            SET SQL_MODE='NO_BACKSLASH_ESCAPES';
            CREATE TABLE `tunidad` (
              `claveUnidad` INT,
              `Unidad` VARCHAR(30)
            );
            CREATE TABLE `tcategoria` (
              `claveCategoria` INT,
              `Categoria` VARCHAR(30)
            );
            CREATE TABLE `productosFiltrados` (
              `claveProducto` VARCHAR(15),
              `claveUnidad` INT,
              `claveCategoria` INT,
              `Descripcion` VARCHAR(50),
              `precioCompra` FLOAT,
              `precioVenta` FLOAT,
              `tributacion` TINYINT,
              `cantidad` FLOAT,
              `cantidadMinima` FLOAT,
              `exonerado` TINYINT,
              `INVENTARIO` TINYINT
            );
            INSERT INTO `tunidad` VALUES (1,'Pieza'),(2,'Paquete');
            INSERT INTO `tcategoria` VALUES (7,'Categoría ficticia'),(8,'Categoría ficticia');
            INSERT INTO `productosFiltrados` VALUES ('0000012345678',1,7,'Jabón, edición (A)',0.51,1.25,1,-3,20,0,1);
            INSERT INTO `productosFiltrados` VALUES ('INT1',2,8,'Caja d''agua',NULL,4.2,0,17,2,1,0),('00002',1,7,'Producto exonerado ficticio',1,2,1,5,0,1,1);
            SQL);
    }

    protected function tearDown(): void
    {
        if (isset($this->archivo)) {
            unlink($this->archivo);
        }

        parent::tearDown();
    }

    public function test_apertura_provisional_solo_afecta_productos_nuevos(): void
    {
        DB::table('tbl_usuarios')->insert(['nombre_usuario' => 'fixture', 'contrasena' => 'inutilizable', 'rol' => 1]);
        $opciones = $this->opciones() + ['--apertura-provisional' => true];
        $this->artisan('tienda:importar-catalogo-produccion', $opciones)->assertSuccessful();
        $this->assertDatabaseCount('tbl_existencias', 0);
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('tienda:importar-catalogo-produccion', $opciones + ['--aplicar' => true])->assertSuccessful();
        }
        $this->assertSame(3, DB::table('tbl_existencias')->where(['cantidad' => 50, 'stock_minimo' => 10])->count());
        $this->assertDatabaseCount('tbl_movimientos_inventario', 3);
    }

    public function test_previsualiza_y_aplica_solo_catalogo_con_reglas_de_tributacion(): void
    {
        $this->artisan('tienda:importar-catalogo-produccion', $this->opciones())->assertSuccessful();
        $this->assertDatabaseCount('tbl_productos', 0);
        $this->artisan('tienda:importar-catalogo-produccion', $this->opciones() + ['--aplicar' => true])->assertSuccessful();
        $this->artisan('tienda:importar-catalogo-produccion', $this->opciones() + ['--aplicar' => true])
            ->expectsOutput('Carga confirmada. Nuevos: 0. Ya coincidentes: 3.')->assertSuccessful();

        $this->assertDatabaseCount('tbl_categorias', 1);
        $this->assertDatabaseCount('tbl_productos', 3);
        $this->assertDatabaseHas('tbl_presentaciones', ['codigo_barras' => '0000012345678', 'precio_venta' => 1.25]);
        $this->assertDatabaseHas('tbl_productos', ['descripcion' => 'Jabón, edición (A)', 'afectacion' => 1]);
        $this->assertDatabaseHas('tbl_productos', ['descripcion' => 'Producto exonerado ficticio', 'afectacion' => 2]);
        $id = DB::table('tbl_productos')->where('codigo_interno', 'INT1')->value('id');
        $this->assertDatabaseHas('tbl_productos', [
            'id' => $id, 'descripcion' => "Caja d'agua", 'afectacion' => 4, 'precio_compra' => null,
        ]);
        $this->assertDatabaseHas('tbl_presentaciones', ['id_producto' => $id, 'nombre' => 'Paquete', 'codigo_barras' => null]);
        $this->assertDatabaseCount('tbl_existencias', 0);
        $this->assertDatabaseCount('tbl_movimientos_inventario', 0);
    }

    public function test_protege_destino_y_revierte_si_el_codigo_ya_se_usa_para_otro_producto(): void
    {
        $opciones = $this->opciones() + ['--aplicar' => true];
        $this->artisan('tienda:importar-catalogo-produccion', array_replace($opciones, ['--validacion' => false]))->assertFailed();
        $this->assertDatabaseCount('tbl_productos', 0);

        $categoria = DB::table('tbl_categorias')->insertGetId(['nombre' => 'Otra categoría']);
        DB::table('tbl_productos')->insert([
            'codigo_interno' => 'INT1', 'id_categoria' => $categoria,
            'id_unidad' => DB::table('tbl_unidades')->where('codigo', 'NIU')->value('id'),
            'descripcion' => 'Otro producto ficticio',
        ]);
        $this->artisan('tienda:importar-catalogo-produccion', $opciones)->assertFailed();
        $this->assertDatabaseCount('tbl_productos', 1);
        $this->assertDatabaseCount('tbl_categorias', 1);
        $this->assertDatabaseCount('tbl_presentaciones', 0);
    }

    private function opciones(): array
    {
        return ['--archivo' => $this->archivo, '--base' => 'tienda_prueba_catalogo', '--validacion' => true];
    }
}
