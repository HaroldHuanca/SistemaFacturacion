<?php

namespace App\Modules\Facturacion\Application;

use Brick\Math\BigDecimal;
use DOMDocument;
use DOMXPath;
use Greenter\Model\Company\Company;
use Greenter\Model\Sale\Document;
use Greenter\Model\Summary\Summary;
use Greenter\Model\Summary\SummaryDetail;
use Greenter\Xml\Builder\SummaryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class XmlResumenDiario
{
    public function construir(object $empresa, string $fecha, string $generacion, int $numero, Collection $documentos, bool $baja = false): string
    {
        $bases = DB::table('tbl_comprobante_detalles')->whereIn('id_comprobante', $documentos->pluck('id'))
            ->selectRaw('id_comprobante, codigo_afectacion_sunat, SUM(base_imponible) as base, SUM(igv) as igv')
            ->groupBy('id_comprobante', 'codigo_afectacion_sunat')->get()->groupBy('id_comprobante');
        $modelo = new class extends Summary
        {
            public function getXmlId(): string
            {
                // La plantilla usa fecGeneracion como ReferenceDate. El folio toma esa misma fecha.
                return 'RC-'.$this->getFecGeneracion()->format('Ymd').'-'.$this->getCorrelativo();
            }
        };
        $modelo->setFecGeneracion(Carbon::parse($fecha, 'America/Lima'))
            ->setFecResumen(Carbon::parse($generacion, 'America/Lima'))
            ->setCorrelativo((string) $numero)->setMoneda('PEN')
            ->setCompany((new Company)->setRuc($empresa->ruc)->setRazonSocial($this->cdata($empresa->razon_social)))
            ->setDetails($documentos->map(fn ($doc) => $this->detalle($doc, $bases->get($doc->id, collect()), $generacion, $baja))->all());

        return (new SummaryBuilder)->build($modelo);
    }

    private function detalle(object $doc, Collection $bases, string $generacion, bool $baja): SummaryDetail
    {
        $folio = $doc->serie.'-'.$doc->correlativo;
        abort_unless(preg_match('/\AB[A-Z0-9]{3}\z/', $doc->serie) && $bases->isNotEmpty(), 409,
            "Revisa la serie y el detalle fiscal de $folio.");
        $porTipo = $bases->keyBy('codigo_afectacion_sunat');
        $base = BigDecimal::zero();
        $igv = BigDecimal::zero();
        foreach ($bases as $fila) {
            abort_unless(in_array($fila->codigo_afectacion_sunat, ['10', '20', '30'], true), 409,
                "El resumen Beta todavía no admite la afectación de $folio.");
            $base = $base->plus($fila->base);
            $igv = $igv->plus($fila->igv);
        }
        abort_unless($igv->isEqualTo($doc->total_igv) && $base->plus($igv)->isEqualTo($doc->total), 409,
            "Los importes fiscales de $folio requieren revisión.");

        $detalle = (new SummaryDetail)->setTipoDoc(sprintf('%02d', $doc->tipo))->setSerieNro($folio)
            ->setEstado($baja ? '3' : '1')->setTotal((float) $doc->total)->setMtoIGV((float) $doc->total_igv)
            ->setPorcentajeIgv($porTipo->has('10') ? 18 : 0)
            ->setMtoOperGravadas($porTipo->has('10') ? (float) $porTipo['10']->base : null)
            ->setMtoOperExoneradas((float) ($porTipo['20']->base ?? 0))
            ->setMtoOperInafectas((float) ($porTipo['30']->base ?? 0));
        if ((int) $doc->tipo === 7) {
            $detalle->setDocReferencia((new Document)->setTipoDoc('03')
                ->setNroDoc($doc->serie_original.'-'.$doc->correlativo_original));
        }
        if ($doc->receptor_documento !== null) {
            $detalle->setClienteNro($doc->receptor_documento)->setClienteTipo($this->tipoReceptor($doc));
            if ($generacion >= '2027-01-01' && $doc->receptor_nombre) {
                $detalle->setClienteNombre($this->cdata($doc->receptor_nombre));
            }
        }

        return $detalle;
    }

    private function tipoReceptor(object $doc): string
    {
        $contenido = RutasComprobante::archivoValido($doc->ruta_xml, 'xml')
            ? Storage::disk('comprobantes')->get($doc->ruta_xml) : null;
        $xml = new DOMDocument;
        abort_unless($contenido && hash_equals($doc->hash_xml ?? '', hash('sha256', $contenido, true))
            && $xml->loadXML($contenido, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) && ! $xml->doctype, 409,
            'El XML original del receptor requiere revisión.');
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $id = '/*/cac:AccountingCustomerParty/cac:Party/cac:PartyIdentification/cbc:ID';
        $tipo = $xpath->evaluate('string('.$id.'/@schemeID)');
        abort_unless($xpath->evaluate('string('.$id.')') === $doc->receptor_documento
            && preg_match('/\A[A-Z0-9]\z/', $tipo) && $tipo !== '0', 409, 'El documento del receptor requiere revisión.');

        return $tipo;
    }

    private function cdata(string $valor): string
    {
        return str_replace(']]>', ']]]]><![CDATA[>', $valor);
    }
}
