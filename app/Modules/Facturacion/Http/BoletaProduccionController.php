<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\EnviarBoletaProduccion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class BoletaProduccionController
{
    public function enviar(Request $request, int $comprobante, EnviarBoletaProduccion $envio): JsonResponse
    {
        $datos = $request->validate(['confirmar_produccion' => ['accepted'], 'folio' => ['required', 'regex:/^B001-\d{1,8}$/D']]);

        return response()->json($envio->enviar($comprobante, $datos['folio'], $request->user()->id));
    }

    public function cdr(int $comprobante, EnviarBoletaProduccion $envio): Response
    {
        [$cdr, $nombre] = $envio->descargar($comprobante);

        return response($cdr, 200, ['Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"', 'Cache-Control' => 'private, no-store']);
    }
}
