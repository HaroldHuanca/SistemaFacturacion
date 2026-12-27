<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Facturacion\Application\ArchivosComprobante;
use App\Modules\Facturacion\Application\BajaFiscalBeta;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class ResumenDiarioBetaTest extends TestCase
{
    private const URL = '/api/v1/comprobantes/sunat-beta/resumenes';

    private const FECHA = '2026-12-26';

    private const NOMBRE = '20123456786-RC-20261226-1';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now('America/Lima')->setDate(2026, 12, 27)->setTime(12, 0));
        $this->assertSame(':memory:', DB::getDatabaseName());
        (require database_path('migrations/2026_12_05_000000_create_access_tables.php'))->up();
        config(['cache.stores.file' => ['driver' => 'array'], 'comprobantes.beta_base' => 'tienda_prueba_rc']);
        Cache::forgetDriver('file');
        Storage::fake('comprobantes');
        Http::preventStrayRequests();
        DB::unprepared(<<<'SQL'
            CREATE TABLE tbl_empresa (id INTEGER PRIMARY KEY, ruc TEXT, razon_social TEXT, activo INTEGER);
            CREATE TABLE tbl_series (id INTEGER PRIMARY KEY, serie TEXT);
            CREATE TABLE tbl_comprobantes (id INTEGER PRIMARY KEY, tipo INTEGER, id_empresa INTEGER, id_serie INTEGER,
                id_comprobante_referencia INTEGER, correlativo INTEGER, fecha_emision TEXT, estado INTEGER,
                ruta_xml TEXT, hash_xml BLOB, tamano_xml INTEGER, moneda TEXT, total NUMERIC, total_igv NUMERIC,
                receptor_documento TEXT, receptor_nombre TEXT);
            CREATE TABLE tbl_comprobante_detalles (id_comprobante INTEGER, codigo_afectacion_sunat TEXT, base_imponible NUMERIC, igv NUMERIC);
            CREATE TABLE tbl_devoluciones (id_nota INTEGER, id_comprobante_original INTEGER);
            CREATE TABLE tbl_comprobante_ventas (id_comprobante INTEGER, id_venta INTEGER);
            CREATE TABLE tbl_ventas (id INTEGER, estado INTEGER, id_cierre INTEGER, solicitud_directa_id TEXT, tipo_comprobante_solicitado INTEGER);
            CREATE TABLE tbl_venta_individual (id_venta INTEGER, id_producto INTEGER);
            CREATE TABLE tbl_productos (id INTEGER, codigo_interno TEXT);
            CREATE TABLE tbl_envios_sunat_beta (id INTEGER PRIMARY KEY, id_comprobante INTEGER, resultado TEXT);
            INSERT INTO tbl_empresa VALUES (1,'20123456786','Empresa ficticia',1);
            INSERT INTO tbl_series VALUES (1,'B001'), (2,'BC01'), (3,'F001');
            INSERT INTO tbl_comprobantes VALUES
                (1,3,1,1,NULL,1,'2026-12-26 10:00:00',1,'fixture',NULL,NULL,'PEN',12.80,1.80,NULL,'Cliente habitual'),
                (2,7,1,2,3,1,'2026-12-26 11:00:00',1,'fixture',NULL,NULL,'PEN',2,0,NULL,'Cliente habitual'),
                (3,3,1,1,NULL,2,'2026-12-25 10:00:00',1,'fixture',NULL,NULL,'PEN',2,0,NULL,'Cliente habitual'),
                (4,3,1,1,NULL,3,'2026-12-26 11:00:00',1,'fixture',NULL,NULL,'PEN',2,0,NULL,'Cliente habitual'),
                (5,1,1,3,NULL,1,'2026-12-26 11:00:00',1,'fixture',NULL,NULL,'PEN',2,0,NULL,'Cliente habitual'),
                (6,3,1,1,NULL,4,'2026-12-26 11:00:00',1,'fixture',NULL,NULL,'PEN',2,0,NULL,'Cliente habitual'),
                (7,7,1,2,4,2,'2026-12-26 11:00:00',1,'fixture',NULL,NULL,'PEN',2,0,NULL,'Cliente habitual');
            INSERT INTO tbl_devoluciones VALUES (2,3),(7,4);
            INSERT INTO tbl_comprobante_detalles VALUES (1,'10',10,1.80),(1,'30',1,0),(2,'20',2,0);
            INSERT INTO tbl_comprobante_ventas VALUES (1,10),(3,30),(4,40),(5,50),(6,60);
            INSERT INTO tbl_ventas VALUES (10,1,NULL,NULL,3),(30,1,NULL,NULL,3),(40,1,NULL,NULL,3),(50,1,NULL,'fixture',1),(60,1,NULL,NULL,3);
            INSERT INTO tbl_venta_individual VALUES (10,1),(30,1),(40,2),(50,1),(60,1);
            INSERT INTO tbl_productos VALUES (1,'PILOTO-AGUA'),(2,'COMERCIAL-FIXTURE');
            INSERT INTO tbl_envios_sunat_beta VALUES (1,3,'aceptado'),(2,6,'aceptado');
        SQL);
        (require database_path('migrations/2026_12_27_000000_create_daily_sunat_summaries.php'))->up();
        (require database_path('migrations/2026_12_27_010000_add_fiscal_voids.php'))->up();
        DB::connection()->setDatabaseName('tienda_prueba_rc');
        $admin = User::create(['nombre_usuario' => 'admin_fixture', 'contrasena' => 'clave-ficticia-123']);
        $admin->rol = User::ADMINISTRADOR;
        $admin->save();
        $this->actingAs($admin);
        $archivos = $this->partialMock(ArchivosComprobante::class);
        $archivos->shouldReceive('firmarLoteBeta')->withArgs(fn ($xml, $ruc) => $ruc === '20123456786')
            ->andReturnUsing(fn ($xml) => $xml);
    }

    public function test_genera_xml_de_una_fecha_y_procesa_ticket_antes_de_aceptar(): void
    {
        $cdr = $this->cdr();
        Http::fakeSequence(ServicioSunatBeta::URL)
            ->push($this->soap('<ticket>1234</ticket>'))
            ->push($this->soap('<statusCode>98</statusCode>'))
            ->push($this->soap('<statusCode>0</statusCode><content>'.base64_encode($cdr).'</content>'));

        $this->getJson(self::URL.'?fecha='.self::FECHA)->assertOk()->assertJsonPath('pendientes', 2);
        $this->postJson(self::URL, ['fecha' => self::FECHA])->assertUnprocessable();
        $id = $this->generar();
        $ruta = self::URL.'/'.$id;
        $this->assertSame([1, 2], DB::table('tbl_resumen_detalles')->orderBy('id_comprobante')->pluck('id_comprobante')->all());
        $xml = $this->get($ruta.'/xml')->assertOk()->getContent();
        $this->assertStringContainsString('<cbc:ID>RC-20261226-1</cbc:ID>', $xml);
        $this->assertStringContainsString('<cbc:ReferenceDate>2026-12-26</cbc:ReferenceDate>', $xml);
        $this->assertStringContainsString('<cbc:IssueDate>2026-12-27</cbc:IssueDate>', $xml);
        $this->assertStringContainsString('<sac:TotalAmount currencyID="PEN">12.80</sac:TotalAmount>', $xml);
        $this->assertStringContainsString('<cbc:ID>B001-2</cbc:ID>', $xml);
        $documento = new \DOMDocument;
        $this->assertTrue($documento->loadXML($xml));
        $xpath = new \DOMXPath($documento);
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $tasas = $xpath->query('//cac:TaxCategory[cac:TaxScheme/cbc:ID="1000"]/cbc:Percent');
        $this->assertSame(['18.00', '0.00'], array_map(fn ($nodo) => $nodo->textContent, iterator_to_array($tasas)));
        Http::assertNothingSent();
        $this->postJson(self::URL, ['fecha' => self::FECHA, 'operacion_ficticia' => true])->assertConflict();

        try {
            app(EnviarComprobanteBeta::class)->ejecutar(1, 1, app(ServicioSunatBeta::class));
            $this->fail('El envío individual debe quedar bloqueado.');
        } catch (HttpException $error) {
            $this->assertStringContainsString('resumen diario', $error->getMessage());
        }

        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()->assertJsonPath('ticket', '1234');
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()->assertJsonPath('ticket', '1234');
        $this->assertFalse(ResumenDiarioBeta::aceptado(1));
        $this->postJson($ruta.'/consulta')->assertOk()->assertJsonPath('estado', 'en_proceso');
        $this->postJson($ruta.'/consulta')->assertOk()->assertJsonPath('estado', 'aceptado');
        $this->assertTrue(EnviarComprobanteBeta::aceptado(1));
        $this->assertSame($cdr, $this->get($ruta.'/cdr')->assertOk()->getContent());
        $this->getJson(self::URL.'?fecha='.self::FECHA)->assertJsonPath('pendientes', 0)->assertJsonPath('data.0.cdr', 1);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $req) => str_contains($req->body(), '<ser:sendSummary>')
            && str_contains($req->body(), '<fileName>'.self::NOMBRE.'.zip</fileName>'));
        Http::assertSent(fn (Request $req) => str_contains($req->body(), '<ser:getStatus><ticket>1234</ticket>'));
    }

    public function test_envio_sin_ticket_queda_bloqueado_y_solo_administrador_puede_operarlo(): void
    {
        $ruta = self::URL.'/'.$this->generar();
        Http::fake([ServicioSunatBeta::URL => Http::failedConnection()]);
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()->assertJsonPath('estado', 'incierto');
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertConflict();
        $this->postJson($ruta.'/consulta')->assertConflict();
        $vendedor = User::create(['nombre_usuario' => 'vendedor_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actingAs($vendedor)->withSession(['password_hash_web' => $vendedor->getAuthPassword()])
            ->getJson(self::URL)->assertForbidden();
    }

    public function test_un_cdr_ajeno_no_finaliza_el_lote_y_un_rechazo_confirmado_permite_nuevo_correlativo(): void
    {
        Http::fakeSequence(ServicioSunatBeta::URL)
            ->push($this->soap('<ticket>1234</ticket>'))
            ->push($this->soap('<statusCode>0</statusCode><content>'.base64_encode($this->cdr(referencia: 'RC-20261226-9')).'</content>'))
            ->push($this->soap('<statusCode>99</statusCode><content>'.base64_encode($this->cdr(codigo: '2800')).'</content>'));
        $ruta = self::URL.'/'.$this->generar();
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()->assertJsonPath('ticket', '1234');
        $this->postJson($ruta.'/consulta')->assertOk()->assertJsonPath('estado', 'en_proceso');
        $this->getJson($ruta.'/cdr')->assertNotFound();
        $this->postJson($ruta.'/consulta')->assertOk()->assertJsonPath('estado', 'rechazado')->assertJsonPath('codigo', '2800');
        $nuevo = $this->generar();
        $this->get(self::URL.'/'.$nuevo.'/xml')->assertOk()->assertSee('RC-20261226-2');
        $this->getJson(self::URL.'?fecha='.self::FECHA)->assertJsonPath('data.1.estado', 'rechazado');
    }

    public function test_fault_2992_es_rechazo_con_ticket_y_permite_generar_otro_lote(): void
    {
        Http::fakeSequence(ServicioSunatBeta::URL)->push($this->soap(
            '<s:Fault><faultcode>soap-env:Client.2992</faultcode><faultstring>'
            ."Tasa del tributo faltante para código 1000. Detalle: value='ticket: 1234 error: 2992'"
            .'</faultstring></s:Fault>'
        ), 500);
        $id = $this->generar();
        $ruta = self::URL.'/'.$id;
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()
            ->assertJsonPath('estado', 'rechazado')->assertJsonPath('codigo', '2992')->assertJsonPath('ticket', '1234');
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()->assertJsonPath('estado', 'rechazado');
        $this->assertDatabaseHas('tbl_resumenes_diarios', ['id' => $id, 'estado' => 'rechazado', 'codigo' => '2992', 'ticket' => '1234']);
        $this->assertGreaterThan($id, $this->generar());
        Http::assertSentCount(1);
    }

    public function test_baja_de_factura_requiere_confirmacion_y_solo_se_acepta_con_cdr(): void
    {
        $url = '/api/v1/comprobantes/5/baja-beta';
        $alta = ['no_otorgado' => true, 'operacion_ficticia' => true, 'motivo' => 'Factura duplicada sin entregar'];
        $this->postJson($url, $alta)->assertConflict();
        DB::table('tbl_envios_sunat_beta')->insert(['id_comprobante' => 5, 'resultado' => 'aceptado']);
        $this->postJson($url, array_replace($alta, ['no_otorgado' => false]))->assertUnprocessable();

        $id = $this->postJson($url, $alta)->assertCreated()->json('id');
        $this->postJson($url, $alta)->assertConflict();
        $this->assertTrue(BajaFiscalBeta::vigente(5));
        $ruta = self::URL.'/'.$id;
        $nombre = '20123456786-RA-20261227-1';
        $this->get($ruta.'/xml')->assertOk()->assertSee('<cbc:ID>RA-20261227-1</cbc:ID>', false)
            ->assertSee('<sac:DocumentSerialID>F001</sac:DocumentSerialID>', false)
            ->assertSee('<sac:DocumentNumberID>1</sac:DocumentNumberID>', false)
            ->assertSee('Factura duplicada sin entregar');
        Http::fakeSequence(ServicioSunatBeta::URL)
            ->push($this->soap('<ticket>6543</ticket>'))
            ->push($this->soap('<statusCode>0</statusCode><content>'
                .base64_encode($this->cdr(referencia: 'RA-20261227-1', nombre: $nombre)).'</content>'));
        $this->postJson($ruta.'/envio', ['operacion_ficticia' => true])->assertOk()->assertJsonPath('estado', 'en_proceso');
        $this->postJson($ruta.'/consulta')->assertOk()->assertJsonPath('estado', 'aceptado');
        $this->get($ruta.'/cdr')->assertOk();
        $this->assertDatabaseHas('tbl_ventas', ['id' => 50, 'estado' => 1]);
        $this->assertSame('aceptado', BajaFiscalBeta::estados([5])[5]->estado);
    }

    public function test_baja_de_boleta_usa_rc_con_estado_tres_y_reserva_el_documento(): void
    {
        $this->postJson('/api/v1/comprobantes/4/baja-beta', [
            'no_otorgado' => true, 'operacion_ficticia' => true, 'motivo' => 'No se entregó',
        ])->assertConflict();
        $id = $this->postJson('/api/v1/comprobantes/1/baja-beta', [
            'no_otorgado' => true, 'operacion_ficticia' => true, 'motivo' => 'No se entregó',
        ])->assertCreated()->json('id');
        $this->get(self::URL.'/'.$id.'/xml')->assertOk()->assertSee('RC-20261226-1')
            ->assertSee('<cbc:ConditionCode>3</cbc:ConditionCode>', false);
        $this->getJson(self::URL.'?fecha='.self::FECHA)->assertJsonPath('pendientes', 1)->assertJsonPath('total', 0);
        $this->assertFalse(ResumenDiarioBeta::aceptado(1));
        $this->assertTrue(ResumenDiarioBeta::reservado(1));
        $idEmision = $this->generar();
        $this->get(self::URL.'/'.$idEmision.'/xml')->assertOk()->assertSee('RC-20261226-2');
    }

    private function generar(): int
    {
        return $this->postJson(self::URL, ['fecha' => self::FECHA, 'operacion_ficticia' => true])->assertCreated()->json('id');
    }

    private function soap(string $body): string
    {
        return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'.$body.'</s:Body></s:Envelope>';
    }

    private function cdr(string $referencia = 'RC-20261226-1', string $codigo = '0', string $nombre = self::NOMBRE): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cdr-fixture-');
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::OVERWRITE);
        $zip->addFromString('R-'.$nombre.'.xml', <<<XML
            <ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
                xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
                xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
                <cac:DocumentResponse><cac:Response><cbc:ReferenceID>{$referencia}</cbc:ReferenceID>
                <cbc:ResponseCode>{$codigo}</cbc:ResponseCode><cbc:Description>Respuesta ficticia</cbc:Description></cac:Response></cac:DocumentResponse>
            </ApplicationResponse>
            XML);
        $zip->close();
        $contenido = file_get_contents($ruta);
        unlink($ruta);

        return $contenido;
    }
}
