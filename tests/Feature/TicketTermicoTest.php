<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Facturacion\Application\TicketTermico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketTermicoTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/comprobantes/1/ticket';

    private const RUTA = 'local/20123456786/2026/12/B001-1/20123456786-03-B001-1.xml';

    private const COLAS = "printer Prueba_58 is idle. enabled since Friday\n\tAlerts: none\nprinter Oficina is idle. enabled since Friday\nPrueba_58 accepting requests since Friday\nOficina accepting requests since Friday\n";

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.stores.file' => ['driver' => 'array'], 'comprobantes.impresora_ticket' => 'Prueba_58']);
        Cache::forgetDriver('file');
        Storage::fake('local');
        Storage::fake('comprobantes');
        Process::preventStrayProcesses();
        $this->cups();
    }

    private function cups(string $colas = self::COLAS, string $trabajos = '', int $salidaLp = 0): void
    {
        Process::fake(fn ($proceso) => match ($proceso->command[0]) {
            '/usr/bin/lp' => Process::result(output: "request id is {$proceso->command[4]}-123 (1 file(s))", exitCode: $salidaLp),
            '/usr/bin/lpstat' => Process::result(output: in_array('-W', $proceso->command, true) ? $trabajos : $colas),
        });
    }

    private function preparar(): void
    {
        $this->actingAs(User::create(['nombre_usuario' => 'operador', 'contrasena' => 'solo-pruebas']));
        DB::statement('CREATE TABLE tbl_empresa (id INTEGER, ruc TEXT)');
        DB::statement('CREATE TABLE tbl_series (id INTEGER, serie TEXT)');
        DB::statement('CREATE TABLE tbl_comprobantes (id INTEGER, id_empresa INTEGER, id_serie INTEGER,
            tipo INTEGER, correlativo INTEGER, ruta_xml TEXT, hash_xml BLOB, tamano_xml INTEGER,
            ruta_pdf TEXT, hash_pdf BLOB, tamano_pdf INTEGER)');
        DB::table('tbl_empresa')->insert(['id' => 1, 'ruc' => '20123456786']);
        DB::table('tbl_series')->insert(['id' => 1, 'serie' => 'B001']);
        $xml = <<<'XML'
        <Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
          xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
          xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
          <cbc:ID>B001-1</cbc:ID><cbc:InvoiceTypeCode>03</cbc:InvoiceTypeCode>
          <cbc:IssueDate>2026-12-19</cbc:IssueDate><cbc:IssueTime>10:00:00</cbc:IssueTime>
          <cac:TaxTotal><cbc:TaxAmount>0.00</cbc:TaxAmount></cac:TaxTotal>
          <cac:LegalMonetaryTotal><cbc:PayableAmount>7.50</cbc:PayableAmount></cac:LegalMonetaryTotal>
          <cac:InvoiceLine>
            <cbc:InvoicedQuantity unitCode="NIU">3</cbc:InvoicedQuantity>
            <cac:Item><cbc:Description>Café de prueba</cbc:Description></cac:Item>
            <cac:PricingReference><cac:AlternativeConditionPrice><cbc:PriceAmount>2.50</cbc:PriceAmount></cac:AlternativeConditionPrice></cac:PricingReference>
            <cac:TaxTotal><cac:TaxSubtotal><cbc:TaxableAmount>7.50</cbc:TaxableAmount><cbc:TaxAmount>0</cbc:TaxAmount>
              <cac:TaxCategory><cbc:TaxExemptionReasonCode>20</cbc:TaxExemptionReasonCode></cac:TaxCategory>
            </cac:TaxSubtotal></cac:TaxTotal>
          </cac:InvoiceLine>
        </Invoice>
        XML;
        Storage::disk('comprobantes')->put(self::RUTA, $xml);
        DB::table('tbl_comprobantes')->insert([
            'id' => 1, 'id_empresa' => 1, 'id_serie' => 1, 'tipo' => 3, 'correlativo' => 1,
            'ruta_xml' => self::RUTA, 'hash_xml' => hash('sha256', $xml, true), 'tamano_xml' => strlen($xml),
        ]);
    }

    public function test_solo_usa_la_cola_configurada_y_evita_doble_impresion(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
        $this->preparar();
        $this->postJson(self::URL, ['impresora' => 'Otra'])->assertAccepted();
        $this->postJson(self::URL)->assertConflict();
        Process::assertRanTimes(function ($proceso) {
            if ($proceso->command[0] !== '/usr/bin/lp') {
                return false;
            }
            $this->assertSame(['/usr/bin/lp', '-h', 'localhost', '-d', 'Prueba_58', '-o', 'raw', '-n', '1', '-t', 'Comprobante de caja', '-'], $proceso->command);
            $this->assertStringStartsWith("\x1b@\x1bt\x02", $proceso->input);
            $this->assertStringContainsString("Caf\x82 de prueba", $proceso->input);
            $this->assertStringContainsString('3 NIU x 2.50', $proceso->input);
            $this->assertMatchesRegularExpression('~TOTAL S/ +7\.50~', $proceso->input);

            return true;
        }, 1);
    }

    public function test_exige_configuracion_y_xml_integro(): void
    {
        $this->preparar();
        foreach (['', '-d', 'Otra;lp'] as $cola) {
            config(['comprobantes.impresora_ticket' => $cola]);
            $this->postJson(self::URL)->assertStatus(503);
        }
        config(['comprobantes.impresora_ticket' => 'Prueba_58']);
        Storage::disk('comprobantes')->put(self::RUTA, 'alterado');
        $this->postJson(self::URL)->assertConflict();
        Process::assertNothingRan();
    }

    public function test_ajusta_textos_largos_y_elimina_comandos_de_los_datos(): void
    {
        $salida = (new TicketTermico)->formatear([
            'emisor' => "Prueba\x1b@\n\x1dV", 'ruc' => '20123456786', 'direccion' => 'Dirección',
            'tipo' => 1, 'serie' => 'F001', 'correlativo' => 1, 'fecha' => now(),
            'receptor' => ['tipo' => '6', 'nombre' => str_repeat('a', 90), 'documento' => '20123456789'],
            'bases' => [10 => '0.00', 20 => '2.50', 30 => '0.00'], 'igv' => '0.00', 'total' => '2.50',
        ], [[
            'descripcion' => str_repeat('ñ', 80), 'cantidad' => '1', 'codigo_unidad' => 'NIU',
            'precio_unitario' => '2.50', 'importe' => '2.50',
        ]]);
        $this->assertSame(1, substr_count($salida, "\x1b@"));
        $this->assertStringNotContainsString("\x1d", $salida);
        $this->assertStringContainsString('FACTURA F001-1', $salida);
        $texto = preg_replace('/\x1b(?:@|[taE].)/', '', $salida);
        $this->assertLessThanOrEqual(32, max(array_map('strlen', explode("\n", $texto))));
    }

    public function test_no_confirma_un_trabajo_rechazado_por_cups(): void
    {
        $this->preparar();
        $this->cups(salidaLp: 1);
        $this->postJson(self::URL)->assertStatus(503)->assertJsonPath('message',
            'CUPS no aceptó el comprobante. Revisa la impresora y el formato configurado.');
    }

    public function test_administrador_elige_una_cola_real_y_el_vendedor_imprime_en_pdf(): void
    {
        $this->preparar();
        $vendedor = auth()->user();
        $ruta = '/api/v1/impresoras';
        $this->getJson($ruta)->assertForbidden();
        $this->putJson($ruta, ['cola' => 'Oficina', 'formato' => 'pdf-a4'])->assertForbidden();
        $admin = User::create(['nombre_usuario' => 'administrador', 'contrasena' => 'solo-pruebas']);
        $admin->rol = User::ADMINISTRADOR;
        $admin->save();
        $this->actingAs($admin)->withSession(['password_hash_web' => null]);
        $this->getJson($ruta)->assertOk()->assertJsonCount(2, 'colas')->assertJsonPath('seleccion.cola', 'Prueba_58');
        $this->putJson($ruta, ['cola' => 'Falsa', 'formato' => 'pdf-a4'])->assertUnprocessable();
        $this->putJson($ruta, ['cola' => 'Oficina', 'formato' => 'otro'])->assertUnprocessable();
        $this->putJson($ruta, ['cola' => 'Oficina', 'formato' => 'pdf-a4'])->assertOk();
        $this->getJson($ruta)->assertOk()->assertJsonPath('seleccion.cola', 'Oficina');
        $this->actingAs($vendedor)->withSession(['password_hash_web' => null])
            ->postJson(self::URL, ['impresora' => 'Prueba_58'])->assertAccepted();
        Process::assertRan(function ($proceso) {
            if ($proceso->command[0] !== '/usr/bin/lp') {
                return false;
            }
            $this->assertSame(['Oficina', '-o', 'media=A4'], array_slice($proceso->command, 4, 3));
            $this->assertStringStartsWith('%PDF', $proceso->input);

            return true;
        });
    }

    public function test_evitar_encolar_cuando_cups_informa_desconexion(): void
    {
        $this->preparar();
        $this->cups(str_replace('Alerts: none', 'Alerts: offline-report', self::COLAS));
        $this->postJson(self::URL)->assertStatus(503)->assertJsonPath('message',
            'La impresora no responde. Comprueba que esté encendida y conectada.');
        Process::assertNotRan(fn ($proceso) => $proceso->command[0] === '/usr/bin/lp');
    }

    public function test_soporta_aviso_de_desconexion_detectada_despues_de_encolar(): void
    {
        $this->preparar();
        $this->cups(trabajos: "Prueba_58-123 operador 512 Friday\n\tStatus: Waiting for printer to become available.\n");
        $seguimiento = $this->postJson(self::URL)->assertAccepted()->json('seguimiento');
        $this->getJson($seguimiento)->assertOk()->assertJsonPath('problema',
            'La impresora no responde. Comprueba que esté encendida y conectada.');
        $this->getJson($seguimiento.'&cola=Oficina')->assertForbidden();
        Process::assertRanTimes(fn ($proceso) => $proceso->command[0] === '/usr/bin/lp', 1);
    }
}
