<?php

namespace App\Modules\Facturacion\Application;

use Dompdf\Dompdf;
use Dompdf\Options;
use Greenter\Model\Client\Client;
use Greenter\Model\Company\Address;
use Greenter\Model\Company\Company;
use Greenter\Model\Sale\FormaPagos\FormaPagoContado;
use Greenter\Model\Sale\Invoice;
use Greenter\Model\Sale\Legend;
use Greenter\Model\Sale\Note;
use Greenter\Model\Sale\SaleDetail;
use Greenter\Xml\Builder\InvoiceBuilder;
use Greenter\Xml\Builder\NoteBuilder;
use Greenter\XMLSecLibs\Sunat\SignedXml;
use Greenter\XMLSecLibs\XMLSecurityDSig;
use Greenter\XMLSecLibs\XMLSecurityKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Luecano\NumeroALetras\NumeroALetras;
use RuntimeException;

class ArchivosComprobante
{
    public function generar(array $documento, array $detalles): array
    {
        $xml = $this->xml($documento, $detalles);
        $carpeta = RutasComprobante::carpeta(RutasComprobante::entorno(), $documento['fecha']->format('Y-m-d'),
            $documento['ruc'], $documento['serie'], $documento['correlativo']);
        $nombre = RutasComprobante::nombre($documento['ruc'], $documento['tipo'], $documento['serie'], $documento['correlativo']);
        $ruta = $carpeta.'/'.$nombre.'.xml';
        // Al generar una venta nueva, la serie bloqueada aún no tiene este correlativo.
        $this->guardar($ruta, $xml, reemplazar: true);

        return ['ruta_xml' => $ruta, 'hash_xml' => hash('sha256', $xml, true), 'tamano_xml' => strlen($xml)];
    }

    public function guardar(string $ruta, string $contenido, bool $reemplazar = false): void
    {
        $disco = Storage::disk('comprobantes');
        if (! $reemplazar && $disco->exists($ruta)) {
            if ($disco->get($ruta) !== $contenido) {
                throw new RuntimeException('Existe otro archivo en la ruta de destino.');
            }

            return;
        }
        $carpeta = dirname($ruta);
        if (! $disco->makeDirectory($carpeta) || ! ($temporal = tempnam($disco->path($carpeta), '.cpe-'))) {
            throw new RuntimeException('No fue posible preparar el almacenamiento del comprobante.');
        }
        try {
            if (file_put_contents($temporal, $contenido) !== strlen($contenido)
                || ! rename($temporal, $disco->path($ruta))) {
                throw new RuntimeException('No fue posible guardar el comprobante local.');
            }
        } finally {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }
    }

    public function xml(array $doc, array $detalles): string
    {
        $cdata = static fn (string $texto): string => str_replace(']]>', ']]]]><![CDATA[>', $texto);
        $receptor = $doc['receptor'];
        $empresa = (new Company)->setRuc($doc['ruc'])->setRazonSocial($cdata($doc['emisor']))
            ->setAddress((new Address)->setCodigoPais('PE')->setCodLocal($doc['codigo_establecimiento'] ?? '0000')
                ->setUbigueo($doc['ubigeo'] ?? null)
                ->setDepartamento($doc['departamento'] ?? null)->setProvincia($doc['provincia'] ?? null)
                ->setDistrito($doc['distrito'] ?? null)->setDireccion($cdata($doc['direccion'])));
        $cliente = (new Client)->setTipoDoc($receptor['tipo'])->setNumDoc($receptor['documento'])
            ->setRznSocial($cdata($receptor['nombre']));
        $detalle = array_map(static fn (array $fila) => (new SaleDetail)
            ->setCodProducto((string) $fila['id_venta_individual'])->setDescripcion($cdata($fila['descripcion']))
            ->setUnidad($fila['codigo_unidad'])->setCantidad((float) $fila['cantidad'])
            ->setMtoValorUnitario((float) $fila['valor_unitario'])->setMtoPrecioUnitario((float) $fila['precio_unitario'])
            ->setTipAfeIgv($fila['codigo_afectacion_sunat'])->setMtoBaseIgv((float) $fila['base_imponible'])
            ->setMtoValorVenta((float) $fila['base_imponible'])->setIgv((float) $fila['igv'])
            ->setPorcentajeIgv($fila['codigo_afectacion_sunat'] === '10' ? 18 : 0)
            ->setTotalImpuestos((float) $fila['igv']), $detalles);

        // Greenter recibe float para serializar. La aritmética y el almacenamiento usan decimales.
        $esNota = $doc['tipo'] === 7;
        $modelo = $esNota
            ? (new Note)->setTipDocAfectado($doc['tipo_original'])->setNumDocfectado($doc['folio_original'])
                ->setCodMotivo($doc['codigo_motivo'])->setDesMotivo($cdata($doc['motivo']))
            : (new Invoice)->setTipoOperacion('0101');
        $modelo->setUblVersion('2.1')
            ->setTipoDoc(sprintf('%02d', $doc['tipo']))->setSerie($doc['serie'])
            ->setCorrelativo((string) $doc['correlativo'])->setFechaEmision($doc['fecha'])
            ->setTipoMoneda('PEN')->setCompany($empresa)->setClient($cliente)
            ->setMtoOperGravadas((float) $doc['bases']['10'])->setMtoOperExoneradas((float) $doc['bases']['20'])
            ->setMtoOperInafectas((float) $doc['bases']['30'])->setMtoIGV((float) $doc['igv'])
            ->setTotalImpuestos((float) $doc['igv'])->setValorVenta((float) $doc['base'])
            ->setSubTotal((float) $doc['total'])->setMtoImpVenta((float) $doc['total'])->setDetails($detalle)
            ->setLegends([(new Legend)->setCode('1000')->setValue(
                (new NumeroALetras)->toInvoice((float) $doc['total'], 2, 'SOLES')
            )]);
        if ($doc['tipo'] === 1) {
            $modelo->setFormaPago(new FormaPagoContado);
        }

        $xml = ($esNota ? new NoteBuilder : new InvoiceBuilder)->build($modelo);
        $dom = new \DOMDocument;
        if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('Los datos contienen caracteres incompatibles con el XML UBL.');
        }
        if (app(ConfiguracionFiscal::class)->baseProduccion()) {
            return $this->firmarProduccion($xml, $doc['ruc']);
        }
        if ($directorio = $this->directorioCertificadoBeta($doc['ruc'])) {
            return $this->firmar($xml, $doc['ruc'], $directorio);
        }
        if ((string) config('comprobantes.ruc_certificado') === $doc['ruc']) {
            return $this->firmar($xml, $doc['ruc']);
        }
        $extensiones = $dom->getElementsByTagNameNS(SignedXml::EXT_NS, 'UBLExtensions')->item(0);
        $extensiones?->parentNode->removeChild($extensiones);
        $firma = $dom->getElementsByTagNameNS('urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2', 'Signature')->item(0);
        $firma?->parentNode->removeChild($firma);

        return $dom->saveXML();
    }

    public function pdf(array $doc, array $detalles, string $papel = '80'): string
    {
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $alto = min(260, 118 + count($detalles) * 16);
        $pdf->setPaper($papel === 'a4' ? 'A4' : [0, 0, (int) $papel * 72 / 25.4, $alto * 72 / 25.4]);
        $pdf->loadHtml(view('comprobantes.ticket', compact('doc', 'detalles', 'papel'))->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    public function firmarLoteBeta(string $xml, string $ruc): string
    {
        $directorio = $this->directorioCertificadoBeta($ruc);
        abort_unless($directorio, 409, 'Configura el certificado de pruebas del emisor antes de generar el lote fiscal.');

        return $this->firmar($xml, $ruc, $directorio);
    }

    private function directorioCertificadoBeta(string $ruc): ?string
    {
        $base = DB::getDatabaseName();
        if (RutasComprobante::entorno() !== 'beta' || ! preg_match('/\A[a-zA-Z0-9_]+\z/', $base)
            || ! preg_match('/\A[0-9]{11}\z/', $ruc)) {
            return null;
        }

        $ruta = storage_path('certificates/beta/'.$base.'/'.$ruc);

        return is_dir($ruta) ? $ruta : null;
    }

    public function firmarProduccion(string $xml, string $ruc): string
    {
        $config = app(ConfiguracionFiscal::class)->credenciales($ruc);
        $p12 = Storage::disk('certificados_fiscales')->get($config->ruta_certificado);
        $clave = \Illuminate\Support\Facades\Crypt::decryptString($config->clave_certificado);
        abort_unless($p12, 409, 'No se encuentra el certificado de producción.');

        return $this->firmarConCertificado($xml, $p12, $clave, true, $ruc);
    }

    private function firmar(string $xml, string $ruc, ?string $directorioBeta = null): string
    {
        $ruta = $directorioBeta ? $directorioBeta.'/test.p12' : storage_path('certificates/'.$ruc.'.p12');
        $clave = $directorioBeta ? @file_get_contents($directorioBeta.'/clave') : config('comprobantes.clave_certificado');
        abort_if($directorioBeta && ! $clave, 409, 'Falta la clave del certificado de pruebas.');
        $p12 = is_readable($ruta) ? file_get_contents($ruta) : false;
        return $this->firmarConCertificado($xml, $p12 ?: '', (string) $clave, (bool) $directorioBeta);
    }

    private function firmarConCertificado(string $xml, #[\SensitiveParameter] string $p12,
        #[\SensitiveParameter] string $clave, bool $sha256, ?string $ruc = null): string
    {
        $certificado = [];
        abort_unless($p12 && @openssl_pkcs12_read($p12, $certificado, (string) $clave)
            && isset($certificado['cert'], $certificado['pkey']), 409, 'El certificado local del emisor no se pudo abrir.');
        $metadata = openssl_x509_parse($certificado['cert']);
        abort_unless($metadata && $metadata['validFrom_time_t'] <= time() && $metadata['validTo_time_t'] >= time()
            && openssl_x509_check_private_key($certificado['cert'], $certificado['pkey']), 409,
            'El certificado local no está vigente o su clave privada no corresponde.');
        $firmador = new SignedXml;
        if ($ruc !== null) {
            abort_unless(preg_match('/(?<![0-9])'.preg_quote($ruc, '/').'(?![0-9])/', json_encode($metadata['subject'])),
                409, 'El certificado no corresponde al emisor activo.');
        }
        if ($sha256) {
            $firmador->setSignatureAlgorithm(XMLSecurityKey::RSA_SHA256);
            $firmador->setDigestAlgorithm(XMLSecurityDSig::SHA256);
        }
        $firmador->setCertificate($certificado['cert']."\n".$certificado['pkey']);

        return $firmador->signXml($xml);
    }
}
