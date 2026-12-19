<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ImprimirComprobanteLocal;
use App\Modules\Facturacion\Application\RutasComprobante;
use App\Modules\Facturacion\Application\TicketTermico;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ComprobanteLocalController
{
    public function __invoke(int $comprobante, string $formato, ImprimirComprobanteLocal $impresion)
    {
        [$contenido, $nombre, $formato] = $this->archivo($comprobante, $formato);
        $papel = match ($formato) {
            'pdf-a4' => 'a4',
            'pdf-58' => '58',
            'pdf-80' => '80',
            default => null,
        };
        if ($papel !== null) {
            $contenido = $impresion->generar($contenido, $papel);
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

    public function ticket(int $comprobante, ImprimirComprobanteLocal $impresion, TicketTermico $ticket): JsonResponse
    {
        [$xml] = $this->archivo($comprobante, 'xml');
        [$documento, $detalles] = $impresion->leer($xml);
        $ticket->enviar($comprobante, $documento, $detalles);

        return response()->json(['mensaje' => 'Ticket enviado a la cola de impresión.'], 202);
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

        return [$contenido, $nombre, $formato];
    }
}
