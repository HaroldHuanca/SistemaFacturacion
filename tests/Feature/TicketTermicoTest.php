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

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.stores.file' => ['driver' => 'array'], 'comprobantes.impresora_ticket' => 'Prueba_58']);
        Cache::forgetDriver('file');
        Storage::fake('comprobantes');
        Process::preventStrayProcesses();
        Process::fake();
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
            $this->assertSame(['/usr/bin/lp', '-d', 'Prueba_58', '-o', 'raw', '-n', '1', '-t', 'Ticket de caja', '-'], $proceso->command);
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
        Process::fake(['*' => Process::result(exitCode: 1)]);
        $this->postJson(self::URL)->assertStatus(503);
    }
}
