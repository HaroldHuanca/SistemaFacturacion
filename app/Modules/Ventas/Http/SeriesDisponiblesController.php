<?php

namespace App\Modules\Ventas\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SeriesDisponiblesController
{
    public function __invoke(): JsonResponse
    {
        if (! Schema::hasTable('tbl_comprobantes')) {
            return response()->json([]);
        }

        $fiscal = app(\App\Modules\Facturacion\Application\ConfiguracionFiscal::class);
        if ($fiscal->baseProduccion() && ! $fiscal->activa()) {
            return response()->json([]);
        }
        $ultimo = DB::table('tbl_comprobantes')->selectRaw('id_serie, MAX(correlativo) as ultimo')->groupBy('id_serie');
        $series = DB::table('tbl_series as s')
            ->join('tbl_empresa as e', 's.id_empresa', '=', 'e.id')
            ->leftJoinSub($ultimo, 'c', 'c.id_serie', '=', 's.id')
            ->where(['s.activo' => true, 'e.activo' => true])->whereIn('s.tipo', [1, 3])
            ->when($fiscal->baseProduccion(), fn ($q) => $q->where(['s.tipo' => 3, 's.serie' => 'B001']))
            ->orderBy('s.serie')->orderBy('s.id')
            ->get(['s.id', 's.tipo', 's.serie', 's.contador', 'e.razon_social', 'c.ultimo'])
            ->map(function ($serie) {
                $ultimoUsado = max((int) $serie->contador, (int) $serie->ultimo);

                return [
                    'id' => (int) $serie->id, 'tipo' => (int) $serie->tipo, 'serie' => $serie->serie,
                    'emisor' => $serie->razon_social, 'siguiente' => $ultimoUsado < 99999999 ? $ultimoUsado + 1 : null,
                ];
            });

        return response()->json($series);
    }
}
