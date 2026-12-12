<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Ventas\Application\CerrarCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CierreCajaController
{
    public function __invoke(Request $request, CerrarCaja $cerrar): JsonResponse
    {
        $data = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('America/Lima')->toDateString()],
            'confirmado' => ['required', 'accepted'],
        ]);
        $almacen = DB::table('tbl_almacenes')->where(['nombre' => 'Tienda principal', 'activo' => 1])->value('id');
        abort_unless($almacen, 409, 'Configura el almacén principal.');

        return response()->json($cerrar->ejecutar($almacen, $data['fecha'] ?? now('America/Lima')->toDateString(), $request->user()->id));
    }
}
