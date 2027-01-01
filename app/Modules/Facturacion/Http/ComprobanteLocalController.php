<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ImprimirComprobanteLocal;
use App\Modules\Facturacion\Application\PreferenciasImpresion;
use App\Modules\Facturacion\Application\RutasComprobante;
use App\Modules\Facturacion\Application\TicketTermico;
use App\Modules\Facturacion\Infrastructure\ColasCups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class ComprobanteLocalController
{
    public function __invoke(int $comprobante, string $formato, ImprimirComprobanteLocal $impresion)
    {
        [$contenido, $nombre, $formato, $produccion] = $this->archivo($comprobante, $formato);
        $papel = match ($formato) {
            'pdf-a4' => 'a4',
            'pdf-58' => '58',
            'pdf-80' => '80',
            default => null,
        };
        if ($papel !== null) {
            $contenido = $impresion->generar($contenido, $papel, $produccion);
            if ($formato !== 'pdf-80') {
                $nombre .= '-'.$papel;
            }
            $formato = 'pdf';
        }

        return response($contenido, 200, [
            'Content-Type' => $formato === 'pdf' ? 'application/pdf' : 'application/xml; charset=UTF-8',
            'Content-Disposition' => ($formato === 'pdf' ? 'inline' : 'attachment').'; filename="'.$nombre.'.'.$formato.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function ticket(
        int $comprobante,
        Request $request,
        ImprimirComprobanteLocal $impresion,
        TicketTermico $ticket,
        PreferenciasImpresion $preferencias,
        ColasCups $cups,
    ): JsonResponse {
        [$xml, , , $produccion] = $this->archivo($comprobante, 'xml');
        $preferencia = $preferencias->actual();
        abort_unless($preferencia, 503, 'Pide al administrador que elija una impresora en el módulo Impresoras.');
        ['cola' => $cola, 'formato' => $formato] = $preferencia;
        if ($formato === 'escpos-58') {
            [$documento, $detalles] = $impresion->leer($xml, $produccion);
            $datos = $ticket->formatear($documento, $detalles);
        } else {
            $datos = $impresion->generar($xml, substr($formato, 4), $produccion);
        }
        $trabajo = $cups->enviar($comprobante, $cola, $formato, $datos);

        return response()->json([
            'mensaje' => 'Comprobante enviado a la cola de impresión.',
            'seguimiento' => $trabajo === null ? null : URL::temporarySignedRoute('impresion.trabajo', now()->addMinutes(2), [
                'cola' => $cola, 'trabajo' => $trabajo, 'operador' => $request->user()->id,
            ], absolute: false),
        ], 202);
    }

    private function archivo(int $comprobante, string $formato): array
    {
        abort_unless(Schema::hasTable('tbl_comprobantes'), 404);
        $registro = DB::table('tbl_comprobantes as c')
            ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->where('c.id', $comprobante)->first([
                'e.ruc', 'c.tipo', 's.serie', 'c.correlativo',
                'c.ruta_xml', 'c.hash_xml', 'c.tamano_xml', 'c.ruta_pdf', 'c.hash_pdf', 'c.tamano_pdf',
            ]);
        if ($formato === 'pdf' && $registro && $registro->ruta_pdf === null) {
            $formato = 'pdf-80';
        }
        $archivo = str_starts_with($formato, 'pdf-') ? 'xml' : $formato;
        $ruta = $registro?->{'ruta_'.$archivo};
        abort_unless(RutasComprobante::archivoValido($ruta, $archivo), 404);
        $contenido = Storage::disk('comprobantes')->get($ruta);
        abort_unless(is_string($contenido) && strlen($contenido) === (int) $registro->{'tamano_'.$archivo}
            && hash_equals($registro->{'hash_'.$archivo}, hash('sha256', $contenido, true)), 409,
            'El archivo local no está disponible o requiere una revisión de integridad.');
        $nombre = implode('-', [$registro->ruc, sprintf('%02d', $registro->tipo), $registro->serie, $registro->correlativo]);

        return [$contenido, $nombre, $formato, str_starts_with($ruta, 'produccion/')];
    }
}
