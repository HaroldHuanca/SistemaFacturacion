<?php

namespace Tests\Unit;

use App\Modules\Facturacion\Application\ArchivosComprobante;
use App\Modules\Facturacion\Application\DatosComprobante;
use App\Modules\Facturacion\Application\ImprimirComprobanteLocal;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use Greenter\XMLSecLibs\Sunat\SignedXml;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ComprobanteLocalTest extends TestCase
{
    public function test_tax_breakdown_and_ubl_for_both_document_types(): void
    {
        $detalles = $this->detalles();
        $this->assertSame(['10', '20', '30'], array_column($detalles, 'codigo_afectacion_sunat'));
        $this->assertSame(['0.38', '0.00', '0.00'], array_column($detalles, 'igv'));
        $this->assertSame(['2.12', '2.50', '2.50'], array_column($detalles, 'base_imponible'));

        foreach ([1 => 'F001', 3 => 'B001'] as $tipo => $serie) {
            $archivos = new ArchivosComprobante;
            $doc = $this->documento($tipo, $serie);
            $dom = new DOMDocument;
            $this->assertTrue($dom->loadXML($archivos->xml($doc, $detalles), LIBXML_NONET));
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
            $this->assertSame('2.1', $xpath->evaluate('string(//cbc:UBLVersionID)'));
            $this->assertSame($serie.'-1', $xpath->evaluate('string(//cbc:ID)'));
            $this->assertSame('0'.$tipo, $xpath->evaluate('string(//cbc:InvoiceTypeCode)'));
            $this->assertSame('7.50', $xpath->evaluate('string(//cbc:PayableAmount)'));
            $this->assertStringStartsWith('%PDF-', $archivos->pdf($doc, $detalles));
        }
    }

    public function test_rejects_unclassified_product_and_unidentified_invoice_customer(): void
    {
        $datos = new DatosComprobante;
        try {
            $datos->detalle((object) ['afectacion' => 4, 'descripcion_producto' => 'Producto ficticio']);
            $this->fail('La afectación pendiente debe bloquear el comprobante.');
        } catch (HttpException $error) {
            $this->assertSame(422, $error->getStatusCode());
        }

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Selecciona un cliente con RUC');
        $datos->receptor((object) ['tipo_documento' => 0, 'documento' => null], 1, BigDecimal::of('7.50'));
    }

    public function test_print_formats_use_a4_and_58_mm_without_changing_the_xml(): void
    {
        $archivos = new ArchivosComprobante;
        $xml = $archivos->xml($this->documento(3, 'B001'), $this->detalles());
        $impresion = new ImprimirComprobanteLocal($archivos);

        $this->assertStringContainsString('/MediaBox [0.000 0.000 595.280 841.890]', $impresion->generar($xml, 'a4'));
        $this->assertStringContainsString('/MediaBox [0.000 0.000 164.409 ', $impresion->generar($xml, '58'));
    }

    public function test_credit_notes_preserve_the_origin_and_render_a_ticket_pdf(): void
    {
        $archivos = new ArchivosComprobante;
        $impresion = new ImprimirComprobanteLocal($archivos);

        foreach ([['B001-1', 'BC01', '03', '06'], ['F001-1', 'FC01', '01', '07']] as [$folio, $serie, $tipo, $motivo]) {
            $xml = $archivos->xml($this->documento(7, $serie) + [
                'tipo_original' => $tipo, 'folio_original' => $folio, 'codigo_motivo' => $motivo,
                'motivo' => 'Devolución de prueba',
            ], $this->detalles());
            [$doc, $lineas] = $impresion->leer($xml);
            $this->assertSame(7, $doc['tipo']);
            $this->assertSame($folio, $doc['folio_original']);
            $this->assertSame('7.50', $doc['total']);
            $this->assertStringContainsString('<cbc:ResponseCode>'.$motivo.'</cbc:ResponseCode>', $xml);
            $this->assertCount(3, $lineas);
            $this->assertStringStartsWith('%PDF-', $impresion->generar($xml, '58'));
        }
    }

    public function test_signs_with_an_isolated_pkcs12_and_verifies_integrity(): void
    {
        $antes = storage_path();
        $temporal = sys_get_temp_dir().'/p12-piloto-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($temporal);
        File::makeDirectory(storage_path('certificates'), 0700, true);
        try {
            $doc = $this->documento(3, 'B001');
            config(['comprobantes.ruc_certificado' => $doc['ruc'], 'comprobantes.clave_certificado' => 'ficticia']);
            $privada = openssl_pkey_new(['private_key_bits' => 2048]);
            $solicitud = openssl_csr_new(['commonName' => $doc['ruc']], $privada);
            $x509 = openssl_csr_sign($solicitud, null, $privada, 1);
            $this->assertTrue(openssl_pkcs12_export_to_file(
                $x509, storage_path('certificates/'.$doc['ruc'].'.p12'), $privada, 'ficticia'
            ));
            $xml = (new ArchivosComprobante)->xml($doc, $this->detalles());
            $this->assertTrue((new SignedXml)->verifyXml($xml));
        } finally {
            $this->app->useStoragePath($antes);
            File::deleteDirectory($temporal);
        }
    }

    public function test_firma_de_prueba_se_limita_a_la_base_beta_configurada(): void
    {
        $antes = storage_path();
        $temporal = sys_get_temp_dir().'/beta-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($temporal);
        $base = 'tienda_piloto_test';
        $doc = $this->documento(3, 'B001');
        $dir = storage_path('certificates/beta/'.$base.'/'.$doc['ruc']);
        File::makeDirectory($dir, 0700, true);
        try {
            config(['comprobantes.beta_base' => $base, 'comprobantes.ruc_certificado' => null]);
            $privada = openssl_pkey_new(['private_key_bits' => 2048]);
            $csr = openssl_csr_new(['commonName' => 'Prueba'], $privada);
            $cert = openssl_csr_sign($csr, null, $privada, 1);
            $this->assertTrue(openssl_pkcs12_export_to_file($cert, $dir.'/test.p12', $privada, 'prueba'));
            file_put_contents($dir.'/clave', 'prueba');
            $archivos = new ArchivosComprobante;
            $detalles = $this->detalles();
            DB::shouldReceive('getDatabaseName')->andReturn($base);
            $xml = $archivos->xml($doc, $detalles);
            $this->assertStringContainsString('rsa-sha256', $xml);
            $this->assertTrue((new SignedXml)->verifyXml($xml));
            $factura = $archivos->xml($this->documento(1, 'F001'), $detalles);
            $this->assertTrue((new SignedXml)->verifyXml($factura));
            foreach (['BC01' => 'B001-2', 'FC01' => 'F001-1'] as $serie => $folio) {
                $nota = $archivos->xml($this->documento(7, $serie) + [
                    'tipo_original' => $serie === 'BC01' ? '03' : '01', 'folio_original' => $folio,
                    'codigo_motivo' => '01', 'motivo' => 'Anulación de prueba',
                ], $detalles);
                $this->assertTrue((new SignedXml)->verifyXml($nota));
                $this->assertStringContainsString('<cbc:ResponseCode>01</cbc:ResponseCode>', $nota);
                $this->assertStringContainsString('<cbc:ReferenceID>'.$folio.'</cbc:ReferenceID>', $nota);
            }
            config(['comprobantes.beta_base' => 'otra_prueba']);
            $this->assertStringNotContainsString('SignatureValue', $archivos->xml($doc, $detalles));
            config(['comprobantes.beta_base' => $base]);
            File::delete($dir.'/clave');
            $this->expectException(HttpException::class);
            $this->expectExceptionMessage('Falta la clave');
            $archivos->xml($doc, $detalles);
        } finally {
            $this->app->useStoragePath($antes);
            File::deleteDirectory($temporal);
        }
    }

    public function test_cobro_suma_importes_redondeados_y_respeta_primera_captura(): void
    {
        $datos = new DatosComprobante;
        $primera = $this->captura(7);
        $lineas = [$primera, $this->captura(8, ['id_producto' => 2, 'id_presentacion' => 2]), $this->captura(9)];
        $detalles = $datos->detalles($lineas, agrupar: true);

        $this->assertSame([7, 8], array_column($detalles, 'id_venta_individual'));
        $this->assertSame('0.666', $detalles[0]['cantidad']);
        // 0.333 × 2.50 redondea a 0.83 por captura. Recalcular el total daría 1.67.
        $this->assertSame('1.66', $detalles[0]['importe']);
        $this->assertSame('1.41', $detalles[0]['base_imponible']);
        $this->assertSame('0.25', $detalles[0]['igv']);
        $this->assertSame('0.333', $primera->cantidad);
        $this->assertCount(3, $datos->detalles($lineas, agrupar: false));
    }

    public function test_cobro_separa_presentaciones_precios_y_afectaciones(): void
    {
        $lineas = [
            $this->captura(1),
            $this->captura(2, ['id_presentacion' => 2]),
            $this->captura(3, ['precio_venta' => '3.0000', 'importe' => '1.00']),
            $this->captura(4, ['afectacion' => 2]),
            $this->captura(5, ['factor_conversion' => '6.000']),
        ];

        $this->assertCount(5, (new DatosComprobante)->detalles($lineas, agrupar: true));
    }

    private function captura(int $id, array $cambios = []): object
    {
        return (object) ($cambios + [
            'id' => $id, 'id_producto' => 1, 'id_presentacion' => 1, 'afectacion' => 1,
            'descripcion_producto' => 'Producto ficticio', 'nombre_presentacion' => 'Kilo',
            'unidad' => 'KGM', 'factor_conversion' => '1.000', 'tipo_operacion' => 'ONEROSA',
            'cantidad' => '0.333', 'importe' => '0.83', 'precio_venta' => '2.5000',
            'descuento' => '0.00', 'valor_referencial' => null,
        ]);
    }

    private function detalles(): array
    {
        $datos = new DatosComprobante;

        return array_map(fn (int $afectacion) => $datos->detalle((object) [
            'id' => $afectacion, 'afectacion' => $afectacion, 'descripcion_producto' => 'Producto ]]> ficticio',
            'nombre_presentacion' => 'Paquete', 'factor_conversion' => '6.000', 'unidad' => 'NIU',
            'importe' => '2.50', 'cantidad' => '1.000', 'precio_venta' => '2.5000', 'descuento' => '0.00',
        ]), [1, 2, 3]);
    }

    private function documento(int $tipo, string $serie): array
    {
        return [
            'tipo' => $tipo, 'serie' => $serie, 'correlativo' => 1, 'fecha' => new DateTimeImmutable('2026-12-18T07:00:00-05:00'),
            'ruc' => '20123456786', 'emisor' => 'Emisor ficticio', 'direccion' => 'Dirección ficticia',
            'receptor' => ['tipo' => '6', 'documento' => '20987654320', 'nombre' => 'Cliente ficticio'],
            'bases' => ['10' => '2.12', '20' => '2.50', '30' => '2.50'], 'igv' => '0.38',
            'base' => '7.12', 'total' => '7.50',
        ];
    }
}
