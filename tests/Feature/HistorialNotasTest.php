<?php

namespace Tests\Feature;

use App\Modules\Ventas\Http\NotasCreditoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HistorialNotasTest extends TestCase
{
    public function test_busca_por_nota_y_original_sin_duplicar_intentos(): void
    {
        $this->assertSame(':memory:', DB::getDatabaseName());
        DB::unprepared(<<<'SQL'
            CREATE TABLE tbl_series (id INTEGER, serie TEXT);
            CREATE TABLE tbl_comprobantes (id INTEGER, id_serie INTEGER, correlativo INTEGER, tipo INTEGER);
            CREATE TABLE tbl_devoluciones (id_nota INTEGER, id_comprobante_original INTEGER, fecha_hora TEXT,
                reembolso TEXT, codigo_motivo TEXT, motivo TEXT);
            CREATE TABLE tbl_envios_sunat_beta (id INTEGER, id_comprobante INTEGER, resultado TEXT, ruta_cdr TEXT);
            INSERT INTO tbl_series VALUES (1,'B001'),(2,'F001'),(3,'BC01'),(4,'FC01');
            INSERT INTO tbl_comprobantes VALUES (1,1,2,3),(2,2,2,1),(3,3,1,7),(4,4,1,7);
            INSERT INTO tbl_devoluciones VALUES (3,1,'2026-12-26','2.50','01','Duplicada'),(4,2,'2026-12-26','5.00','06','Devolución');
            INSERT INTO tbl_envios_sunat_beta VALUES (1,3,'rechazado',NULL),(2,3,'aceptado','prueba.zip');
        SQL);
        $buscar = fn ($folio) => app(NotasCreditoController::class)(Request::create('/', 'GET', ['folio' => $folio]))->getData();
        $todas = $buscar(null);
        $this->assertSame(2, $todas->total);
        $this->assertSame('F001', $todas->data[0]->serie_original);
        $this->assertSame('FC01', $buscar('F001')->data[0]->serie);
        $boleta = $buscar('b001-2');
        $this->assertEquals($boleta, $buscar('BC01-1'));
        $this->assertSame('01', $boleta->data[0]->codigo_motivo);
        $this->assertSame('aceptado', $boleta->data[0]->resultado);
        $this->assertSame(0, $buscar('BC01-2')->total);
    }
}
