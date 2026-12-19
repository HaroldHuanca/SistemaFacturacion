<?php

namespace Tests\Unit;

use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class ServicioSunatBetaTest extends TestCase
{
    public function test_reads_cdr_and_observations_from_individual_beta_response(): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'test-cdr-');
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($archivo, ZipArchive::OVERWRITE));
            $zip->addFromString('R-20123456786-03-B001-1.xml', <<<'XML'
            <ar:ApplicationResponse xmlns:ar="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2"
                xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
                xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
                <cbc:Note>4001 - Observación de prueba</cbc:Note>
                <cac:DocumentResponse><cac:Response><cbc:ReferenceID>B001-1</cbc:ReferenceID>
                    <cbc:ResponseCode>0</cbc:ResponseCode><cbc:Description>Estructura aceptada</cbc:Description>
                </cac:Response></cac:DocumentResponse>
            </ar:ApplicationResponse>
            XML);
            $zip->close();
            $cdr = file_get_contents($archivo);
        } finally {
            unlink($archivo);
        }
        Http::preventStrayRequests();
        Http::fake([ServicioSunatBeta::URL => Http::response(
            '<Envelope><Body><sendBillResponse><applicationResponse>'.base64_encode($cdr).'</applicationResponse></sendBillResponse></Body></Envelope>'
        )]);

        $resultado = (new ServicioSunatBeta)->enviar('20123456786-03-B001-1', '20123456786', '<Invoice/>');

        $this->assertSame('observado', $resultado['resultado']);
        $this->assertSame('0', $resultado['codigo']);
        $this->assertStringContainsString('4001', $resultado['mensaje']);
        $this->assertSame($cdr, $resultado['cdr']);
        Http::assertSent(fn (Request $r) => $r->url() === ServicioSunatBeta::URL
            && str_contains($r->body(), '20123456786MODDATOS')
            && str_contains($r->body(), '<fileName>20123456786-03-B001-1.zip</fileName>'));
    }

    public function test_soap_fault_has_diagnostic_and_no_cdr(): void
    {
        Http::preventStrayRequests();
        Http::fake([ServicioSunatBeta::URL => Http::response(
            '<Envelope><Body><Fault><faultcode>Client.0306</faultcode><faultstring>Contenido inválido</faultstring></Fault></Body></Envelope>',
            500
        )]);

        $resultado = (new ServicioSunatBeta)->enviar('20123456786-01-F001-1', '20123456786', '<Invoice/>');

        $this->assertSame(['resultado' => 'error_soap', 'codigo' => 'Client.0306', 'mensaje' => 'Contenido inválido'], $resultado);
    }
}
