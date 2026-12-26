<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Http\EnvioSunatBetaController;
use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class NotaCreditoBetaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::getDatabaseName());
        Storage::fake('comprobantes');
        DB::unprepared(<<<'SQL'
            CREATE TABLE tbl_empresa (id INTEGER, ruc TEXT);
            CREATE TABLE tbl_series (id INTEGER, serie TEXT);
            CREATE TABLE tbl_comprobantes (id INTEGER, tipo INTEGER, id_empresa INTEGER, id_serie INTEGER,
                id_comprobante_referencia INTEGER, correlativo INTEGER, fecha_emision TEXT, estado INTEGER,
                ruta_xml TEXT, hash_xml BLOB, tamano_xml INTEGER);
            CREATE TABLE tbl_devoluciones (id_nota INTEGER, id_comprobante_original INTEGER);
            CREATE TABLE tbl_comprobante_ventas (id_comprobante INTEGER, id_venta INTEGER);
            CREATE TABLE tbl_ventas (id INTEGER, estado INTEGER, id_cierre INTEGER, solicitud_directa_id TEXT, tipo_comprobante_solicitado INTEGER);
            CREATE TABLE tbl_venta_individual (id_venta INTEGER, id_producto INTEGER);
            CREATE TABLE tbl_productos (id INTEGER, codigo_interno TEXT);
            CREATE TABLE tbl_envios_sunat_beta (id INTEGER PRIMARY KEY, id_comprobante INTEGER, id_usuario INTEGER,
                resultado TEXT, codigo TEXT, mensaje TEXT, ruta_cdr TEXT, hash_cdr TEXT, enviado_en TEXT, finalizado_en TEXT);
            INSERT INTO tbl_empresa VALUES (1,'20123456786');
            INSERT INTO tbl_series VALUES (1,'B001'), (2,'BC01');
            INSERT INTO tbl_comprobantes VALUES (1,3,1,1,NULL,1,'2026-12-26',1,NULL,NULL,NULL);
            INSERT INTO tbl_devoluciones VALUES (2,1);
            INSERT INTO tbl_comprobante_ventas VALUES (1,10);
            INSERT INTO tbl_ventas VALUES (10,1,NULL,NULL,3);
            INSERT INTO tbl_venta_individual VALUES (10,5);
            INSERT INTO tbl_productos VALUES (5,'PILOTO-AGUA');
        SQL);
        $ruta = 'beta/20123456786/2026/12/BC01-1/20123456786-07-BC01-1.xml';
        $xml = '<CreditNote/>';
        Storage::disk('comprobantes')->put($ruta, $xml);
        DB::insert("INSERT INTO tbl_comprobantes VALUES (2,7,1,2,1,1,'2026-12-26',1,?,?,?)",
            [$ruta, hash('sha256', $xml, true), strlen($xml)]);
        // Solo cambia el nombre lógico de la conexión SQLite ya abierta.
        DB::connection()->setDatabaseName('tienda_prueba_notas');
        config(['comprobantes.beta_base' => 'tienda_prueba_notas']);
    }

    private function aceptarOriginal(): void
    {
        DB::table('tbl_envios_sunat_beta')->insert(['id_comprobante' => 1, 'resultado' => 'aceptado']);
    }

    public function test_nota_con_cdr_propio_no_se_reenvia_y_detecta_archivo_modificado(): void
    {
        $this->aceptarOriginal();
        $beta = $this->createMock(ServicioSunatBeta::class);
        $beta->expects($this->once())->method('enviar')->with('20123456786-07-BC01-1', '20123456786', '<CreditNote/>')
            ->willReturn(['resultado' => 'aceptado', 'codigo' => '0', 'mensaje' => 'Prueba', 'cdr' => 'contenido simulado']);
        $envio = new EnviarComprobanteBeta;
        $this->assertSame('aceptado', $envio->ejecutar(2, 1, $beta)['resultado']);
        $this->assertTrue($envio->ejecutar(2, 1, $beta)['repetido']);
        $req = Request::create('/');
        $req->setUserResolver(fn () => (object) ['rol' => User::ADMINISTRADOR]);
        $controlador = new EnvioSunatBetaController;
        $this->assertSame('contenido simulado', $controlador->cdr($req, 2)->getContent());
        $ruta = DB::table('tbl_envios_sunat_beta')->where('id_comprobante', 2)->value('ruta_cdr');
        Storage::disk('comprobantes')->put($ruta, 'alterado');
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('integridad');
        $controlador->cdr($req, 2);
    }

    public function test_rechaza_nota_sin_aceptacion_del_original(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('original aceptado');
        (new EnviarComprobanteBeta)->ejecutar(2, 1, $this->createMock(ServicioSunatBeta::class));
    }

    public function test_rechaza_nota_con_producto_comercial_en_el_original(): void
    {
        $this->aceptarOriginal();
        DB::table('tbl_productos')->update(['codigo_interno' => null]);
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('productos ficticios');
        (new EnviarComprobanteBeta)->ejecutar(2, 1, $this->createMock(ServicioSunatBeta::class));
    }
}
