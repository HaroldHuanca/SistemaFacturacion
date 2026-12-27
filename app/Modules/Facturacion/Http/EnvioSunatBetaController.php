<?php

namespace App\Modules\Facturacion\Http;

use App\Models\User;
use App\Modules\Facturacion\Application\ColaSunatBeta;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Application\RutasComprobante;
use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EnvioSunatBetaController
{
    public function cdr(Request $request, int $comprobante)
    {
        abort_unless((int) $request->user()->rol === User::ADMINISTRADOR && EnviarComprobanteBeta::habilitado(), 403);
        $intento = DB::table('tbl_envios_sunat_beta')->where('id_comprobante', $comprobante)->latest('id')->first();
        abort_unless($intento?->ruta_cdr, 404, 'No hay CDR disponible.');
        $doc = DB::table('tbl_comprobantes as c')
            ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->where('c.id', $comprobante)
            ->first(['c.fecha_emision', 'e.ruc', 's.serie', 'c.correlativo', 'c.tipo']);
        abort_unless($doc, 404);
        $carpeta = RutasComprobante::carpeta('beta', $doc->fecha_emision, $doc->ruc, $doc->serie, $doc->correlativo);
        $nombre = RutasComprobante::nombre($doc->ruc, $doc->tipo, $doc->serie, $doc->correlativo);
        abort_unless($intento->ruta_cdr === "$carpeta/cdr/intento-$intento->id/R-$nombre.zip", 409,
            'El CDR no corresponde al comprobante.');
        $zip = Storage::disk('comprobantes')->get($intento->ruta_cdr);
        abort_unless(is_string($zip) && hash_equals((string) $intento->hash_cdr, hash('sha256', $zip)), 409,
            'No se pudo verificar la integridad del CDR.');

        return response($zip, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.basename($intento->ruta_cdr).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function __invoke(Request $request, int $comprobante, EnviarComprobanteBeta $envio, ServicioSunatBeta $beta): JsonResponse
    {
        abort_unless((int) $request->user()->rol === User::ADMINISTRADOR, 403);
        $request->validate(['datos_ficticios' => ['required', 'accepted']]);
        abort_if(app(ColaSunatBeta::class)->controla($comprobante), 409, 'Revisa el comprobante en la cola de envíos.');

        return response()->json($envio->ejecutar($comprobante, (int) $request->user()->id, $beta));
    }
}
