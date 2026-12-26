<?php

namespace Tests\Feature;

use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogoBetaTest extends TestCase
{
    public function test_beta_excluye_comprobantes_mixtos_sin_lineas_o_con_productos_comerciales(): void
    {
        $this->assertSame(':memory:', DB::getDatabaseName());
        DB::statement('CREATE TEMP TABLE tbl_comprobante_ventas (id_comprobante INT, id_venta INT)');
        DB::statement('CREATE TEMP TABLE tbl_venta_individual (id_venta INT, id_producto INT)');
        DB::statement('CREATE TEMP TABLE tbl_productos (id INT, codigo_interno TEXT)');
        DB::statement("INSERT INTO tbl_productos VALUES (1,'PILOTO-AGUA'),(2,NULL),(3,'COM-1')");
        DB::statement('INSERT INTO tbl_comprobante_ventas VALUES (1,10),(2,20),(3,30),(4,40),(5,50)');
        DB::statement('INSERT INTO tbl_venta_individual VALUES (10,1),(20,1),(20,2),(30,3),(50,1)');

        $this->assertSame([1], EnviarComprobanteBeta::comprobantesDePrueba([1, 2, 3, 4]));
    }
}
