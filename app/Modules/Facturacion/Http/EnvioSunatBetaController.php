<?php

namespace App\Modules\Facturacion\Http;

use App\Models\User;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnvioSunatBetaController
{
    public function __invoke(Request $request, int $comprobante, EnviarComprobanteBeta $envio, ServicioSunatBeta $beta): JsonResponse
    {
        abort_unless((int) $request->user()->rol === User::ADMINISTRADOR, 403);
        $request->validate(['datos_ficticios' => ['required', 'accepted']]);

        return response()->json($envio->ejecutar($comprobante, (int) $request->user()->id, $beta));
    }
}
