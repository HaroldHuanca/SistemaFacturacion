<?php

namespace App\Modules\Facturacion\Http;

use App\Models\User;
use App\Modules\Facturacion\Application\ColaSunatBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ColaSunatBetaController
{
    public function estado(Request $request, ColaSunatBeta $cola): JsonResponse
    {
        if ((int) $request->user()->rol !== User::ADMINISTRADOR) {
            return response()->json(['habilitada' => false]);
        }

        return response()->json($cola->estado());
    }

    public function reenviar(Request $request, ColaSunatBeta $cola): JsonResponse
    {
        abort_unless((int) $request->user()->rol === User::ADMINISTRADOR, 403);
        abort_unless($cola->habilitada(), 409, 'La cola automática de SUNAT Beta está deshabilitada.');
        $request->validate(['datos_ficticios' => ['required', 'accepted']]);

        return response()->json(['encolados' => $cola->reencolarPendientes((int) $request->user()->id)]);
    }
}
