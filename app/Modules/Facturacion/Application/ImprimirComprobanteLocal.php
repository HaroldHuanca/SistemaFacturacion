<?php

namespace App\Modules\Facturacion\Application;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMNode;
use DOMXPath;

class ImprimirComprobanteLocal
{
    public function __construct(private ArchivosComprobante $archivos) {}

    public function generar(string $xml, string $papel, bool $produccion = false): string
    {
        [$documento, $detalles] = $this->leer($xml, $produccion);

        return $this->archivos->pdf($documento, $detalles, $papel);
    }

    public function leer(string $xml, bool $produccion = false): array
    {
        $dom = new DOMDocument;
        abort_unless($dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING), 409,
            'El XML del comprobante requiere revisión.');
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('ubl', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xpath->registerNamespace('nc', 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2');
        $raiz = $xpath->query('/ubl:Invoice | /nc:CreditNote')->item(0);
        $nota = $raiz?->localName === 'CreditNote';
        abort_unless($raiz, 409, 'El XML del comprobante requiere revisión.');
        $leer = static fn (string $ruta, DOMNode $nodo): string => $xpath->evaluate('string('.$ruta.')', $nodo);

        [$serie, $correlativo] = explode('-', $leer('cbc:ID', $raiz), 2);
        $emisor = 'cac:AccountingSupplierParty/cac:Party/';
        $cliente = 'cac:AccountingCustomerParty/cac:Party/';
        $bases = array_fill_keys(['10', '20', '30'], BigDecimal::of('0.00'));
        $detalles = [];
        foreach ($xpath->query($nota ? 'cac:CreditNoteLine' : 'cac:InvoiceLine', $raiz) as $linea) {
            $tributo = 'cac:TaxTotal/cac:TaxSubtotal';
            $base = BigDecimal::of($leer($tributo.'/cbc:TaxableAmount', $linea));
            $igv = BigDecimal::of($leer($tributo.'/cbc:TaxAmount', $linea));
            $codigo = $leer($tributo.'/cac:TaxCategory/cbc:TaxExemptionReasonCode', $linea);
            abort_unless(isset($bases[$codigo]), 409, 'La afectación del XML requiere revisión.');
            $bases[$codigo] = $bases[$codigo]->plus($base);
            $cantidad = $nota ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity';
            $precio = $leer('cac:PricingReference/cac:AlternativeConditionPrice/cbc:PriceAmount', $linea);
            $detalles[] = [
                'descripcion' => $leer('cac:Item/cbc:Description', $linea),
                'cantidad' => $leer($cantidad, $linea),
                'codigo_unidad' => $leer($cantidad.'/@unitCode', $linea),
                'precio_unitario' => $precio,
                'importe' => (string) $base->plus($igv)->toScale(2),
            ];
        }

        return [[
            'produccion' => $produccion,
            'tipo' => $nota ? 7 : (int) $leer('cbc:InvoiceTypeCode', $raiz), 'serie' => $serie, 'correlativo' => $correlativo,
            'fecha' => new DateTimeImmutable(
                $leer('cbc:IssueDate', $raiz).' '.$leer('cbc:IssueTime', $raiz), new DateTimeZone('America/Lima')
            ),
            'emisor' => $leer($emisor.'cac:PartyLegalEntity/cbc:RegistrationName', $raiz),
            'ruc' => $leer($emisor.'cac:PartyIdentification/cbc:ID', $raiz),
            'direccion' => $leer($emisor.'cac:PartyLegalEntity/cac:RegistrationAddress/cac:AddressLine/cbc:Line', $raiz),
            'ubigeo' => $leer($emisor.'cac:PartyLegalEntity/cac:RegistrationAddress/cbc:ID', $raiz),
            'departamento' => $leer($emisor.'cac:PartyLegalEntity/cac:RegistrationAddress/cbc:CountrySubentity', $raiz),
            'provincia' => $leer($emisor.'cac:PartyLegalEntity/cac:RegistrationAddress/cbc:CityName', $raiz),
            'distrito' => $leer($emisor.'cac:PartyLegalEntity/cac:RegistrationAddress/cbc:District', $raiz),
            'receptor' => [
                'tipo' => $leer($cliente.'cac:PartyIdentification/cbc:ID/@schemeID', $raiz),
                'documento' => $leer($cliente.'cac:PartyIdentification/cbc:ID', $raiz),
                'nombre' => $leer($cliente.'cac:PartyLegalEntity/cbc:RegistrationName', $raiz),
            ],
            'folio_original' => $leer('cac:DiscrepancyResponse/cbc:ReferenceID', $raiz),
            'motivo' => $leer('cac:DiscrepancyResponse/cbc:Description', $raiz),
            'bases' => array_map('strval', $bases), 'igv' => $leer('cac:TaxTotal/cbc:TaxAmount', $raiz),
            'total' => $leer('cac:LegalMonetaryTotal/cbc:PayableAmount', $raiz),
        ], $detalles];
    }
}
