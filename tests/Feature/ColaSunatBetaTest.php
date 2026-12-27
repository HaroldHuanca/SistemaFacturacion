<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Facturacion\Application\ColaSunatBeta;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Application\EnvioBetaOcupado;
use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ColaSunatBetaTest extends TestCase
{
    private const URL = '/api/v1/comprobantes/sunat-beta/cola';

    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::getDatabaseName());
        $this->travelTo(now('America/Lima')->setDate(2026, 12, 27)->setTime(21, 59));
        config([
            'cache.stores.file' => ['driver' => 'array'],
            'comprobantes.beta_base' => 'tienda_prueba_cola',
            'comprobantes.beta_automatico' => true,
            'comprobantes.beta_emisor_ficticio' => '20123456786',
            'comprobantes.beta_receptores_ficticios' => '20600055519',
            'comprobantes.hora_alerta' => '22:00',
        ]);
        Cache::forgetDriver('file');
        Storage::fake('comprobantes');
        Http::preventStrayRequests();
        (require database_path('migrations/2026_12_05_000000_create_access_tables.php'))->up();
        DB::unprepared(<<<'SQL'
            CREATE TABLE tbl_empresa (id INTEGER PRIMARY KEY, ruc TEXT);
            INSERT INTO tbl_empresa VALUES (1,'20123456786'),(2,'20999999999');
            CREATE TABLE tbl_comprobantes (id INTEGER PRIMARY KEY, tipo INTEGER, id_empresa INTEGER,
                fecha_emision TEXT, receptor_documento TEXT, receptor_nombre TEXT, id_comprobante_referencia INTEGER, ruta_xml TEXT, hash_xml BLOB);
            CREATE TABLE tbl_comprobante_ventas (id_comprobante INTEGER, id_venta INTEGER);
            CREATE TABLE tbl_ventas (id INTEGER, id_usuario INTEGER, estado INTEGER, id_cierre INTEGER);
            CREATE TABLE tbl_devoluciones (id_nota INTEGER, id_usuario INTEGER);
            CREATE TABLE tbl_venta_individual (id_venta INTEGER, id_producto INTEGER);
            CREATE TABLE tbl_productos (id INTEGER, codigo_interno TEXT);
            INSERT INTO tbl_productos VALUES (1,'PILOTO-AGUA'),(2,'COMERCIAL-FIXTURE');
            CREATE TABLE tbl_envios_sunat_beta (id INTEGER PRIMARY KEY, id_comprobante INTEGER, resultado TEXT);
        SQL);
        foreach (['2026_12_19_000000_queue_beta_receipts.php', '2026_12_27_020000_create_sunat_retry_batches.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::connection()->setDatabaseName('tienda_prueba_cola');
        $vendedor = User::create(['nombre_usuario' => 'cola_fixture', 'contrasena' => 'clave-ficticia-123']);
        $this->actor = $vendedor->id;
        $this->actingAs($vendedor);
    }

    public function test_un_intento_por_emision_y_reenvio_con_avance_para_vendedor(): void
    {
        $this->documento(1, 3);
        $this->documento(2, 1);
        $this->documento(3, 7, original: 1);
        $cola = app(ColaSunatBeta::class);
        foreach ([1, 2, 3, 3] as $id) {
            $cola->encolar($id, $this->actor);
        }
        $this->assertDatabaseCount('tbl_cola_envios_beta', 3);

        $beta = app(ServicioSunatBeta::class);
        $envio = $this->createMock(EnviarComprobanteBeta::class);
        $envio->expects($this->exactly(5))->method('ejecutar')->willReturnOnConsecutiveCalls(
            ['resultado' => 'sin_conexion'], ['resultado' => 'sin_conexion'], ['resultado' => 'incierto'],
            ['resultado' => 'aceptado'], ['resultado' => 'sin_conexion'],
        );
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($cola->procesarUno($envio, $beta));
        }
        $this->assertFalse($cola->procesarUno($envio, $beta));
        $this->getJson(self::URL)->assertOk()->assertJsonPath('pendientes', 2)
            ->assertJsonPath('revision', 1)->assertJsonPath('mostrar_alerta', false);

        $this->travel(1)->minutes();
        $this->getJson(self::URL)->assertJsonPath('mostrar_alerta', true)->assertJsonPath('alerta_cierre', true);
        $this->postJson(self::URL, [])->assertUnprocessable();
        $id = $this->postJson(self::URL, ['datos_ficticios' => true])->assertOk()
            ->assertJsonPath('lote.total', 2)->assertJsonPath('lote.procesados', 0)->json('lote.id');
        $this->postJson(self::URL, ['datos_ficticios' => true])->assertJsonPath('lote.id', $id);
        $this->assertTrue($cola->procesarUno($envio, $beta));
        $this->getJson(self::URL)->assertJsonPath('lote.procesados', 1);
        $this->assertTrue($cola->procesarUno($envio, $beta));
        $this->getJson(self::URL)->assertJsonPath('lote.procesados', 2)->assertJsonPath('lote.aceptados', 1)
            ->assertJsonPath('pendientes', 1)->assertJsonPath('revision', 1);
        $this->assertFalse($cola->procesarUno($envio, $beta));

        $this->travelTo(now('America/Lima')->addDay()->startOfDay()->addHours(8));
        $this->getJson(self::URL)->assertJsonPath('anteriores', 2)
            ->assertJsonPath('alerta_cierre', false)->assertJsonPath('mostrar_alerta', true);
    }

    public function test_verifica_firma_y_datos_ficticios_y_espera_si_el_canal_esta_ocupado(): void
    {
        $this->documento(1, 3, firmado: false);
        $this->documento(2, 3, producto: 2);
        $this->documento(3, 1, receptor: '20600055520');
        $this->documento(4, 1, empresa: 2);
        $this->documento(5, 3);
        $cola = app(ColaSunatBeta::class);
        foreach (range(1, 5) as $id) {
            $cola->encolar($id, $this->actor);
        }
        $this->assertDatabaseCount('tbl_cola_envios_beta', 1);
        $beta = app(ServicioSunatBeta::class);
        $envio = $this->createMock(EnviarComprobanteBeta::class);
        $intentos = 0;
        $envio->expects($this->exactly(2))->method('ejecutar')->with(5, $this->actor, $beta)
            ->willReturnCallback(function () use (&$intentos) {
                if (++$intentos === 1) {
                    throw new EnvioBetaOcupado;
                }

                return ['resultado' => 'rechazado'];
            });
        $this->assertFalse($cola->procesarUno($envio, $beta));
        $this->assertDatabaseHas('tbl_cola_envios_beta', ['id_comprobante' => 5, 'estado' => 'lista']);
        $this->assertTrue($cola->procesarUno($envio, $beta));
        $this->getJson(self::URL)->assertJsonPath('pendientes', 0)->assertJsonPath('revision', 1);
        $this->postJson(self::URL, ['datos_ficticios' => true])->assertJsonPath('lote', null);
    }

    public function test_al_arrancar_recupera_firmados_del_dia_sin_reenviarlos_automaticamente(): void
    {
        $this->documento(1, 3);
        $this->documento(2, 1);
        $this->documento(3, 3, firmado: false);
        $this->documento(4, 3);
        DB::table('tbl_comprobantes')->where('id', 4)->update(['fecha_emision' => '2026-12-26 20:00:00']);
        DB::table('tbl_envios_sunat_beta')->insert(['id_comprobante' => 2, 'resultado' => 'aceptado']);
        $cola = app(ColaSunatBeta::class);
        $cola->recuperarPendientesDeHoy();
        $cola->recuperarPendientesDeHoy();
        $this->assertDatabaseCount('tbl_cola_envios_beta', 1);
        $this->assertDatabaseHas('tbl_cola_envios_beta', ['id_comprobante' => 1, 'estado' => 'pendiente']);
        $envio = $this->createMock(EnviarComprobanteBeta::class);
        $envio->expects($this->never())->method('ejecutar');
        $this->assertFalse($cola->procesarUno($envio, app(ServicioSunatBeta::class)));
    }

    private function documento(
        int $id, int $tipo, ?int $original = null, bool $firmado = true, int $producto = 1,
        string $receptor = '20600055519', int $empresa = 1,
    ): void {
        $ruta = 'beta/20123456786/2026/12/'.($tipo === 1 ? 'F001' : 'B001')."-$id/20123456786-"
            .sprintf('%02d', $tipo).'-'.($tipo === 1 ? 'F001' : 'B001')."-$id.xml";
        $xml = $firmado ? '<Doc xmlns:ds="http://www.w3.org/2000/09/xmldsig#"><ds:SignatureValue>fixture</ds:SignatureValue></Doc>' : '<Doc/>';
        Storage::disk('comprobantes')->put($ruta, $xml);
        DB::table('tbl_comprobantes')->insert([
            'id' => $id, 'tipo' => $tipo, 'id_empresa' => $empresa, 'fecha_emision' => now('America/Lima'),
            'id_comprobante_referencia' => $original, 'ruta_xml' => $ruta, 'hash_xml' => hash('sha256', $xml, true),
            'receptor_documento' => $tipo === 1 ? $receptor : null,
            'receptor_nombre' => $tipo === 1 ? 'Receptor ficticio de pruebas' : 'Cliente habitual',
        ]);
        if ($original === null) {
            DB::table('tbl_ventas')->insert(['id' => $id, 'id_usuario' => $this->actor, 'estado' => 1]);
            DB::table('tbl_comprobante_ventas')->insert(['id_comprobante' => $id, 'id_venta' => $id]);
            DB::table('tbl_venta_individual')->insert(['id_venta' => $id, 'id_producto' => $producto]);
        }
    }
}
