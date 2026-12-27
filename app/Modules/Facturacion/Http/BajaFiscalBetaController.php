<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\BajaFiscalBeta;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BajaFiscalBetaController
{
    public function __invoke(Request $request, int $comprobante, ResumenDiarioBeta $lotes): JsonResponse
    {
        abort_unless(BajaFiscalBeta::habilitado(), 409, 'Las bajas fiscales están deshabilitadas en esta base.');
        $datos = $request->validate([
            'no_otorgado' => ['accepted'],
            'operacion_ficticia' => ['accepted'],
            'motivo' => ['required', 'string', 'min:5', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
        ]);

        return response()->json(['id' => $lotes->generarBaja($comprobante, $request->user()->id, trim($datos['motivo']))], 201);
    }
}
