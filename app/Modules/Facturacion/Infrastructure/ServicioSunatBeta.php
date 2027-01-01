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
        $soap = $this->solicitar('sendBill', $ruc, "<fileName>{$nombre}.zip</fileName><contentFile>{$contenido}</contentFile>");
        if ($fallo = $this->fallo($soap)) {
            return $fallo;
        }

        return $this->constancia($nombre, $soap->evaluate('string(//*[local-name()="applicationResponse"])'));
    }

    public function enviarResumen(string $nombre, string $ruc, string $zip): array
    {
        $contenido = base64_encode($zip);
        $soap = $this->solicitar('sendSummary', $ruc, "<fileName>{$nombre}.zip</fileName><contentFile>{$contenido}</contentFile>");
        if ($fallo = $this->fallo($soap)) {
            $mensaje = $fallo['codigo'].' '.$fallo['mensaje'];
            if ($rechazo = self::rechazoTasaResumen($mensaje)) {
                return $rechazo;
            }
            throw new RuntimeException(mb_substr($mensaje, 0, 500));
        }
        $ticket = trim($soap->evaluate('string(//*[local-name()="ticket"])'));
        if (! preg_match('/\A[0-9]{1,40}\z/', $ticket)) {
            throw new RuntimeException('Beta no devolvió un ticket válido. Verifica el envío antes de repetirlo.');
        }

        return ['estado' => 'en_proceso', 'ticket' => $ticket,
            'mensaje' => 'SUNAT recibió el resumen. Consulta el ticket para obtener el CDR.'];
    }

    public static function rechazoTasaResumen(string $mensaje): ?array
    {
        // Este rechazo de validación identifica una línea del XML aunque venga en un SOAP Fault.
        if (! preg_match('/\A[^\s]*Client[.:]2992\b/i', $mensaje)) {
            return null;
        }
        preg_match('/\bticket:\s*([0-9]{1,40})\b/i', $mensaje, $ticket);

        return ['estado' => 'rechazado', 'codigo' => '2992', 'ticket' => $ticket[1] ?? null,
            'mensaje' => mb_substr($mensaje, 0, 4000)];
    }

    public function consultarResumen(string $nombre, string $ruc, string $ticket): array
    {
        $soap = $this->solicitar('getStatus', $ruc, "<ticket>{$ticket}</ticket>");
        $this->verificarRespuesta($soap);
        $codigo = trim($soap->evaluate('string(//*[local-name()="statusCode"])'));
        if ($codigo === '98') {
            return ['resultado' => 'en_proceso', 'codigo' => $codigo, 'mensaje' => 'SUNAT aún está procesando el resumen.'];
        }
        if ($codigo === '0127') {
            throw new RuntimeException('0127 · SUNAT Beta no reconoce el ticket.');
        }
        if (! in_array($codigo, ['0', '99'], true)) {
            throw new RuntimeException('Beta devolvió un estado de ticket desconocido.');
        }

        $resultado = $this->constancia($nombre, $soap->evaluate('string(//*[local-name()="content"])'));
        if ($codigo === '99' && $resultado['resultado'] !== 'rechazado') {
            throw new RuntimeException('El estado del ticket y el CDR de Beta no coinciden.');
        }

        return $resultado;
    }

    protected function acceso(string $ruc, string $operacion): array
    {
        return [self::URL, $ruc.'MODDATOS', 'MODDATOS'];
    }

    private function solicitar(string $operacion, string $ruc, string $cuerpo): DOMXPath
    {
        [$url, $usuario, $clave] = $this->acceso($ruc, $operacion);
        $usuario = htmlspecialchars($usuario, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $clave = htmlspecialchars($clave, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $soap = <<<XML
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ser="http://service.sunat.gob.pe"
            xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">
            <soapenv:Header><wsse:Security><wsse:UsernameToken>
                <wsse:Username>{$usuario}</wsse:Username><wsse:Password>{$clave}</wsse:Password>
            </wsse:UsernameToken></wsse:Security></soapenv:Header>
            <soapenv:Body><ser:{$operacion}>{$cuerpo}</ser:{$operacion}></soapenv:Body>
        </soapenv:Envelope>
        XML;
        $respuesta = Http::withoutRedirecting()->connectTimeout(5)->timeout(25)
            ->withHeaders(['SOAPAction' => '"urn:'.$operacion.'"'])
            ->withBody($soap, 'text/xml; charset=utf-8')->post($url);
        $xml = $this->xml($respuesta->body());
        if (! $respuesta->successful() && ! $this->fallo($xml)) {
            throw new RuntimeException('Beta respondió con un error HTTP sin detalle SOAP.');
        }

        return $xml;
    }

    private function fallo(DOMXPath $soap): ?array
    {
        $fault = $soap->query('//*[local-name()="Fault"]')->item(0);

        return $fault ? [
            'resultado' => 'error_soap',
            'codigo' => $soap->evaluate('string(./*[local-name()="faultcode"])', $fault),
            'mensaje' => $soap->evaluate('string(./*[local-name()="faultstring"])', $fault),
        ] : null;
    }

    private function verificarRespuesta(DOMXPath $soap): void
    {
        if ($fallo = $this->fallo($soap)) {
            throw new RuntimeException(mb_substr($fallo['codigo'].' '.$fallo['mensaje'], 0, 500));
        }
    }

    private function constancia(string $nombre, string $contenido): array
    {
        $cdr = base64_decode($contenido, true);
        if (! $cdr || strlen($cdr) > 4_000_000) {
            throw new RuntimeException('Beta respondió sin un CDR interpretable.');
        }

        $xmlCdr = $this->leerCdr($nombre, $cdr);
        $respuestas = $xmlCdr->query('/ar:ApplicationResponse/cac:DocumentResponse/cac:Response');
        $respuestaCdr = $respuestas->length === 1 ? $respuestas->item(0) : null;
        if (! $respuestaCdr) {
            throw new RuntimeException('El CDR de Beta carece de una respuesta de documento.');
        }
        $codigo = trim($xmlCdr->evaluate('string(cbc:ResponseCode)', $respuestaCdr));
        $referencia = trim($xmlCdr->evaluate('string(cbc:ReferenceID)', $respuestaCdr));
        $referencias = [$nombre, substr($nombre, 12)];
        if (! preg_match('/-(?:RC|RA)-/', $nombre)) {
            $referencias[] = substr($nombre, 15);
        }
        if (! preg_match('/\A[0-9]{1,10}\z/', $codigo) || ! in_array($referencia, $referencias, true)) {
            throw new RuntimeException('La constancia de Beta no corresponde al comprobante enviado.');
        }
        $mensaje = [$xmlCdr->evaluate('string(cbc:Description)', $respuestaCdr)];
        foreach ($xmlCdr->query('//cbc:Note | //cac:Status/cbc:StatusReason | //cac:Status/cbc:StatusReasonCode') as $nota) {
            if (trim($nota->textContent) !== '') {
                $mensaje[] = trim($nota->textContent);
            }
        }

        return [
            'resultado' => $codigo !== '0' ? 'rechazado' : (count($mensaje) > 1 ? 'observado' : 'aceptado'),
            'codigo' => $codigo, 'mensaje' => implode("\n", $mensaje), 'cdr' => $cdr,
        ];
    }

    public function empaquetar(string $nombre, string $xml): string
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
