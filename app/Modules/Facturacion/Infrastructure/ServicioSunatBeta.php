<?php

namespace App\Modules\Facturacion\Infrastructure;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

class ServicioSunatBeta
{
    public const URL = 'https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService';

    public function enviar(string $nombre, string $ruc, string $xml): array
    {
        $zip = $this->empaquetar($nombre.'.xml', $xml);
        $contenido = base64_encode($zip);
        $soap = <<<XML
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ser="http://service.sunat.gob.pe"
            xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">
            <soapenv:Header><wsse:Security><wsse:UsernameToken>
                <wsse:Username>{$ruc}MODDATOS</wsse:Username><wsse:Password>MODDATOS</wsse:Password>
            </wsse:UsernameToken></wsse:Security></soapenv:Header>
            <soapenv:Body><ser:sendBill><fileName>{$nombre}.zip</fileName><contentFile>{$contenido}</contentFile></ser:sendBill></soapenv:Body>
        </soapenv:Envelope>
        XML;
        $respuesta = Http::withoutRedirecting()->connectTimeout(5)->timeout(25)
            ->withHeaders(['SOAPAction' => '"urn:sendBill"'])
            ->withBody($soap, 'text/xml; charset=utf-8')->post(self::URL);
        $soap = $this->xml($respuesta->body());
        $fault = $soap->query('//*[local-name()="Fault"]')->item(0);
        if ($fault) {
            return [
                'resultado' => 'error_soap',
                'codigo' => $soap->evaluate('string(./*[local-name()="faultcode"])', $fault),
                'mensaje' => $soap->evaluate('string(./*[local-name()="faultstring"])', $fault),
            ];
        }
        $cdr = base64_decode($soap->evaluate('string(//*[local-name()="applicationResponse"])'), true);
        if (! $respuesta->successful() || ! $cdr || strlen($cdr) > 4_000_000) {
            throw new RuntimeException('Beta respondió sin un CDR interpretable.');
        }

        $xmlCdr = $this->leerCdr($nombre, $cdr);
        $respuestaCdr = $xmlCdr->query('/ar:ApplicationResponse/cac:DocumentResponse/cac:Response')->item(0);
        if (! $respuestaCdr) {
            throw new RuntimeException('El CDR de Beta carece de una respuesta de documento.');
        }
        $codigo = trim($xmlCdr->evaluate('string(cbc:ResponseCode)', $respuestaCdr));
        $referencia = $xmlCdr->evaluate('string(cbc:ReferenceID)', $respuestaCdr);
        if (! preg_match('/\A[0-9]{1,10}\z/', $codigo) ||
            ! str_ends_with($nombre, '-'.$referencia) || $referencia === '') {
            throw new RuntimeException('La constancia de Beta no corresponde al comprobante enviado.');
        }
        $mensaje = [$xmlCdr->evaluate('string(cbc:Description)', $respuestaCdr)];
        foreach ($xmlCdr->query('/ar:ApplicationResponse/cbc:Note') as $nota) {
            $mensaje[] = $nota->textContent;
        }

        return [
            'resultado' => $codigo !== '0' ? 'rechazado' : (count($mensaje) > 1 ? 'observado' : 'aceptado'),
            'codigo' => $codigo, 'mensaje' => implode("\n", $mensaje), 'cdr' => $cdr,
        ];
    }

    private function empaquetar(string $nombre, string $xml): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'sunat-beta-');
        if ($ruta === false) {
            throw new RuntimeException('No se pudo preparar el ZIP.');
        }
        try {
            $zip = new ZipArchive;
            if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo abrir el ZIP.');
            }
            $agregado = $zip->addFromString($nombre, $xml);
            if (! $zip->close() || ! $agregado || ! ($contenido = file_get_contents($ruta))) {
                throw new RuntimeException('No se pudo generar el ZIP.');
            }

            return $contenido;
        } finally {
            unlink($ruta);
        }
    }

    private function leerCdr(string $nombre, string $cdr): DOMXPath
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cdr-beta-');
        if ($ruta === false) {
            throw new RuntimeException('No se pudo preparar el CDR.');
        }
        try {
            $zip = new ZipArchive;
            if (file_put_contents($ruta, $cdr) !== strlen($cdr) || $zip->open($ruta, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('Beta devolvió un ZIP de CDR inválido.');
            }
            try {
                $xml = $zip->getFromName('R-'.$nombre.'.xml', 4_000_001, ZipArchive::FL_NOCASE);
                if (! $xml || strlen($xml) > 4_000_000) {
                    throw new RuntimeException('El ZIP de Beta carece del CDR esperado.');
                }

                return $this->xml($xml);
            } finally {
                $zip->close();
            }
        } finally {
            unlink($ruta);
        }
    }

    private function xml(string $contenido): DOMXPath
    {
        $doc = new DOMDocument;
        if ($contenido === '' || strlen($contenido) > 6_000_000 ||
            ! $doc->loadXML($contenido, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $doc->doctype) {
            throw new RuntimeException('El servicio devolvió una respuesta XML inválida.');
        }

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ar', 'urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

        return $xpath;
    }
}
