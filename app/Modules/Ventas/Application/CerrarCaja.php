<?php

namespace App\Modules\Ventas\Application;

use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CerrarCaja
{
    public function ejecutar(int $almacen, string $fecha, int $actor): array
    {
        return DB::transaction(function () use ($almacen, $fecha, $actor) {
            abort_unless(DB::table('tbl_almacenes')->where('activo', 1)->lockForUpdate()->find($almacen), 404);
            $clave = ['id_almacen' => $almacen, 'fecha' => $fecha];
            $existente = DB::table('tbl_cierres_caja')->where($clave)->lockForUpdate()->first();
            if ($existente) {
                return ['id' => (int) $existente->id, 'creados' => (int) $existente->creados, 'arrastre' => (string) $existente->arrastre, 'repetido' => true];
            }
            $ultimo = DB::table('tbl_cierres_caja')->where('id_almacen', $almacen)->max('fecha');
            abort_if($ultimo && $fecha < $ultimo, 409, 'Ya existe un cierre posterior en este almacén.');
            $cliente = DB::table('tbl_clientes')->where(['nombre' => 'clientehabitual', 'tipo_documento' => 0, 'activo' => 1])->first();
            abort_unless($cliente, 409, 'Debe existir un clientehabitual activo.');

            $limite = Carbon::parse($fecha, 'America/Lima')->addDay()->startOfDay()->toDateTimeString();
            $grupos = DB::table('tbl_venta_individual as i')
                ->join('tbl_cobro_lineas as c', 'c.id_linea', '=', 'i.id')
                ->join('tbl_pagos as p', 'p.id_cobro', '=', 'c.id_cobro')
                ->where('i.id_almacen', $almacen)->where('i.fecha_hora', '<', $limite)
                ->where('p.fecha_hora', '<', $limite)->where('p.revertido', 0)
                ->orderBy('i.id')->get(['i.id', 'i.importe', 'i.id_venta', 'i.anulada', 'i.solicita_comprobante', 'c.id_cobro', 'p.importe as pagado'])
                ->groupBy('id_cobro');

            $id = DB::table('tbl_cierres_caja')->insertGetId($clave + ['id_usuario' => $actor]);
            $creados = 0;
            $pendientes = [];
            $total = BigDecimal::of('0.00');
            $arrastre = BigDecimal::of('0.00');

            $guardarLote = function () use (&$pendientes, &$total, &$creados, $actor, $almacen, $cliente, $id, $fecha) {
                $venta = DB::table('tbl_ventas')->insertGetId([
                    'id_usuario' => $actor, 'id_cliente' => $cliente->id, 'id_almacen' => $almacen,
                    'id_cierre' => $id, 'fecha_hora' => $fecha.' 23:59:59',
                    'estado_fiscal' => 3, 'total' => (string) $total,
                ]);
                DB::table('tbl_venta_individual')->whereIn('id', $pendientes)->whereNull('id_venta')->update(['id_venta' => $venta]);
                $creados++;
                $pendientes = [];
                $total = BigDecimal::of('0.00');
            };

            foreach ($grupos as $grupo) {
                if ($grupo->contains(fn ($linea) => $linea->id_venta || $linea->anulada || $linea->solicita_comprobante)) {
                    continue;
                }
                $importe = $grupo->reduce(fn (BigDecimal $suma, $linea) => $suma->plus($linea->importe), BigDecimal::zero());
                if (! $importe->isEqualTo($grupo->first()->pagado) || $importe->isGreaterThan('200.00')) {
                    continue;
                }
                if ($total->plus($importe)->isGreaterThan('200.00') && $pendientes) {
                    if ($total->isGreaterThanOrEqualTo('30.00')) {
                        $guardarLote();
                    } else {
                        $arrastre = $arrastre->plus($total);
                        $pendientes = [];
                        $total = BigDecimal::of('0.00');
                    }
                }
                $pendientes = array_merge($pendientes, $grupo->pluck('id')->all());
                $total = $total->plus($importe);
            }
            if ($total->isGreaterThanOrEqualTo('30.00')) {
                $guardarLote();
            }

            $arrastre = $arrastre->plus($total);
            DB::table('tbl_cierres_caja')->where('id', $id)->update(['arrastre' => (string) $arrastre, 'creados' => $creados]);

            return ['id' => $id, 'creados' => $creados, 'arrastre' => (string) $arrastre, 'repetido' => false];
        }, 3);
    }
}
