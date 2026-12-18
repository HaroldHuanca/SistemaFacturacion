<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ImprimirComprobanteLocal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ComprobanteLocalController
{
    public function __invoke(int $comprobante, string $formato, ImprimirComprobanteLocal $impresion)
    {
        $papel = match ($formato) {
            'pdf-a4' => 'a4',
            'pdf-58' => '58',
            default => null,
        };
        $archivo = $papel === null ? $formato : 'xml';
        abort_unless(Schema::hasTable('tbl_comprobantes'), 404);
        $registro = DB::table('tbl_comprobantes as c')
            ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->where('c.id', $comprobante)->first([
                'e.ruc', 'c.tipo', 's.serie', 'c.correlativo', 'c.ruta_'.$archivo, 'c.hash_'.$archivo, 'c.tamano_'.$archivo,
            ]);
        $ruta = $registro?->{'ruta_'.$archivo};
        abort_unless($ruta && preg_match('/\Acomprobantes\/[0-9]{11}\/[0-9a-f]{64}\.(?:pdf|xml)\z/', $ruta), 404);
        $contenido = Storage::disk('comprobantes')->get($ruta);
        abort_unless(is_string($contenido) && strlen($contenido) === (int) $registro->{'tamano_'.$archivo}
            && hash_equals($registro->{'hash_'.$archivo}, hash('sha256', $contenido, true)), 409,
            'El archivo local no está disponible o requiere una revisión de integridad.');
        $nombre = implode('-', [$registro->ruc, sprintf('%02d', $registro->tipo), $registro->serie, $registro->correlativo]);
        if ($papel !== null) {
            $contenido = $impresion->generar($contenido, $papel);
            $nombre .= '-'.$papel;
            $formato = 'pdf';
        }

        return response($contenido, 200, [
            'Content-Type' => $formato === 'pdf' ? 'application/pdf' : 'application/xml; charset=UTF-8',
            'Content-Disposition' => ($formato === 'pdf' ? 'inline' : 'attachment').'; filename="'.$nombre.'.'.$formato.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
