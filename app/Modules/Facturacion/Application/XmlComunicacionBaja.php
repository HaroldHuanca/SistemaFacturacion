<?php

namespace App\Modules\Facturacion\Application;

use Greenter\Model\Company\Company;
use Greenter\Model\Voided\Voided;
use Greenter\Model\Voided\VoidedDetail;
use Greenter\Xml\Builder\VoidedBuilder;
use Illuminate\Support\Carbon;

class XmlComunicacionBaja
{
    public function construir(object $empresa, object $doc, string $fecha, string $generacion, int $numero, string $motivo): string
    {
        $cdata = fn (string $texto) => str_replace(']]>', ']]]]><![CDATA[>', $texto);
        $detalle = (new VoidedDetail)->setTipoDoc(sprintf('%02d', $doc->tipo))
            ->setSerie($doc->serie)->setCorrelativo((string) $doc->correlativo)->setDesMotivoBaja($cdata($motivo));
        $modelo = (new Voided)->setCorrelativo((string) $numero)
            ->setFecGeneracion(Carbon::parse($fecha, 'America/Lima'))
            ->setFecComunicacion(Carbon::parse($generacion, 'America/Lima'))
            ->setCompany((new Company)->setRuc($empresa->ruc)->setRazonSocial($cdata($empresa->razon_social)))
            ->setDetails([$detalle]);

        return (new VoidedBuilder)->build($modelo);
    }
}
