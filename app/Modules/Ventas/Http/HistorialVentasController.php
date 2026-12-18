<?php

namespace App\Modules\Ventas\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HistorialVentasController
{
    public function __invoke(Request $request): JsonResponse
    {
        $filtros = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d']]);
        $ventas = DB::table('tbl_ventas as v')
            ->leftJoin('tbl_clientes as c', 'c.id', '=', 'v.id_cliente')
            ->join('tbl_estados_venta as e', 'e.id', '=', 'v.estado')
            ->join('tbl_estados_fiscales as ef', 'ef.id', '=', 'v.estado_fiscal')
            ->select('v.id', 'v.id_cierre', 'v.fecha_hora', 'v.total', 'c.nombre as cliente', 'e.descripcion as estado', 'ef.descripcion as estado_fiscal')
            ->selectRaw('CASE WHEN v.solicitud_directa_id IS NOT NULL AND v.estado = 1 THEN 1 ELSE 0 END AS directa_vigente')
            ->selectRaw('(SELECT COUNT(*) FROM tbl_venta_individual i WHERE i.id_venta = v.id) AS lineas')
            ->selectRaw(Schema::hasTable('tbl_comprobante_ventas')
                ? '(SELECT cv.id_comprobante FROM tbl_comprobante_ventas cv WHERE cv.id_venta = v.id) AS comprobante'
                : 'NULL AS comprobante')
            ->selectRaw('(SELECT COALESCE(SUM(p.importe), 0) FROM tbl_pagos p WHERE p.revertido = 0 AND (p.id_venta = v.id OR p.id_cobro IN (SELECT c.id_cobro FROM tbl_cobro_lineas c JOIN tbl_venta_individual li ON li.id = c.id_linea WHERE li.id_venta = v.id))) AS cobrado')
            ->when(isset($filtros['fecha']), function ($query) use ($filtros) {
                $dia = Carbon::parse($filtros['fecha'], 'America/Lima')->startOfDay();
                $query->where('v.fecha_hora', '>=', $dia->toDateTimeString())
                    ->where('v.fecha_hora', '<', $dia->copy()->addDay()->toDateTimeString());
            })
            ->orderByDesc('v.id')->paginate(25);

        return response()->json($ventas);
    }
}
