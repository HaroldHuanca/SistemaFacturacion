<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\ColaSunatBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ColaSunatBetaController
{
    public function estado(ColaSunatBeta $cola): JsonResponse
    {
        return response()->json($cola->estado());
    }

    public function reenviar(Request $request, ColaSunatBeta $cola): JsonResponse
    {
        abort_unless($cola->habilitada(), 409, 'La cola automática de SUNAT Beta está deshabilitada.');
        $request->validate(['datos_ficticios' => ['required', 'accepted']]);

        return response()->json(['lote' => $cola->reencolarPendientes((int) $request->user()->id)]);
    }
}
