<?php

namespace App\Modules\Ventas\Application;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AnularVentaIndividual
{
    public function ejecutar(int $lineaId, int $usuarioId, string $motivo): array
    {
        $tieneVinculosFiscales = Schema::hasTable('tbl_comprobante_ventas');

        return DB::transaction(function () use ($lineaId, $usuarioId, $motivo, $tieneVinculosFiscales) {
            $referencia = DB::table('tbl_venta_individual')->find($lineaId);
            abort_if(! $referencia, 404);

            $nuevoCobro = DB::table('tbl_cobro_lineas')->where('id_linea', $lineaId)->value('id_cobro');
            $esCaptura = $referencia->id_venta === null || $nuevoCobro !== null;
            if ($esCaptura) {
                DB::table('tbl_almacenes')->lockForUpdate()->find($referencia->id_almacen);
                $linea = DB::table('tbl_venta_individual')->lockForUpdate()->find($lineaId);
                abort_if($linea->id_venta !== null, 409, 'La línea ya está en un cierre y requiere su flujo de corrección.');
                $nuevoCobro = DB::table('tbl_cobro_lineas')->where('id_linea', $lineaId)->lockForUpdate()->value('id_cobro');
                abort_unless($nuevoCobro, 409, 'La línea aún está pendiente de cobro.');
                abort_if(DB::table('tbl_cobro_lineas')->where('id_cobro', $nuevoCobro)->count() !== 1, 409, 'Se requiere la devolución conjunta de las líneas.');
                $venta = (object) ['id' => null, 'estado' => $linea->anulada ? 2 : 1, 'estado_fiscal' => 1,
                    'id_almacen' => $linea->id_almacen, 'total' => $linea->importe];
            } else {
                $venta = DB::table('tbl_ventas')->lockForUpdate()->find($referencia->id_venta);
                $grupo = DB::table('tbl_cobro_ventas')->where('id_venta', $venta->id)->value('id_cobro');
                if ($grupo && DB::table('tbl_cobro_ventas')->where('id_cobro', $grupo)->count() > 1) {
                    throw new ConflictHttpException('Esta venta pertenece a un cobro conjunto y necesita una devolución conjunta.');
                }
                $lineas = DB::table('tbl_venta_individual')->where('id_venta', $venta->id)->lockForUpdate()->get();
                $linea = $lineas->first();
                if ($lineas->count() !== 1 || (int) $linea->id !== $lineaId) {
                    throw new ConflictHttpException('La venta no corresponde a una operación individual de una sola línea.');
                }
            }

            $pago = $this->pagoCompleto($venta, $esCaptura ? (int) $nuevoCobro : null);
            $claveSaldo = ['id_producto' => $linea->id_producto, 'id_almacen' => $venta->id_almacen];
            $saldo = DB::table('tbl_existencias')->where($claveSaldo)->lockForUpdate()->first();
            $movimiento = DB::table('tbl_movimientos_inventario')->where($claveSaldo)
                ->where(['id_venta_individual' => $lineaId, 'tipo' => 1])->lockForUpdate()->first();

            if (! $saldo || ! $movimiento
                || ! BigDecimal::of($movimiento->cantidad)->negated()->isEqualTo($linea->cantidad_base)) {
                throw new ConflictHttpException('El movimiento original de inventario requiere revisión.');
            }

            $reverso = DB::table('tbl_movimientos_inventario')->where('id_reverso_de', $movimiento->id)->lockForUpdate()->first();
            if ((int) $venta->estado === 2 && $linea->anulada && $pago->revertido && $reverso) {
                return ['id_venta' => $esCaptura ? null : (int) $venta->id, 'id_reverso' => (int) $reverso->id, 'repetida' => true];
            }
            if ((int) $venta->estado !== 1 || $linea->anulada || $pago->revertido || $reverso) {
                throw new ConflictHttpException('El estado de la venta requiere revisión antes de anular.');
            }
            if ((int) $venta->estado_fiscal === 2
                || (! $esCaptura && $tieneVinculosFiscales && DB::table('tbl_comprobante_ventas')->where('id_venta', $venta->id)->exists())) {
                throw new ConflictHttpException('La venta tiene un comprobante asociado y requiere el flujo tributario correspondiente.');
            }

            $cantidad = BigDecimal::of($movimiento->cantidad)->negated();
            $posterior = $cantidad->plus($saldo->cantidad);
            if ($posterior->isGreaterThan('999999.999')) {
                throw new ConflictHttpException('La reposición excede el rango del saldo de inventario.');
            }

            $tipo = DB::table('tbl_tipos_movimiento')->where('codigo', 'REVERSO')->sole()->id;
            $idReverso = DB::table('tbl_movimientos_inventario')->insertGetId($claveSaldo + [
                'id_usuario' => $usuarioId,
                'tipo' => $tipo,
                'cantidad' => (string) $cantidad,
                'stock_anterior' => $saldo->cantidad,
                'stock_posterior' => (string) $posterior,
                'id_reverso_de' => $movimiento->id,
                'motivo' => $motivo,
            ]);
            DB::table('tbl_existencias')->where($claveSaldo)->update(['cantidad' => (string) $posterior]);
            DB::table('tbl_pagos')->where('id', $pago->id)->update(['revertido' => true]);
            DB::table('tbl_venta_individual')->where('id', $lineaId)->update(['anulada' => true]);
            if (! $esCaptura) {
                DB::table('tbl_ventas')->where('id', $venta->id)->update(['estado' => 2, 'motivo_anulacion' => $motivo]);
            }
            DB::table('tbl_auditoria')->insert([
                'id_usuario' => $usuarioId,
                'entidad' => $esCaptura ? 'tbl_venta_individual' : 'tbl_ventas',
                'id_entidad' => (string) ($venta->id ?? $lineaId),
                'accion' => 'ANULAR_VENTA_REEMBOLSO_TOTAL',
                'detalle' => json_encode([
                    'motivo' => $motivo,
                    'id_pago' => $pago->id,
                    'importe_devuelto' => (string) $pago->importe,
                    'id_reverso' => $idReverso,
                ], JSON_THROW_ON_ERROR),
            ]);

            return ['id_venta' => $esCaptura ? null : (int) $venta->id, 'id_reverso' => (int) $idReverso, 'repetida' => false];
        }, 3);
    }

    private function pagoCompleto(object $venta, ?int $cobro): object
    {
        $pagos = DB::table('tbl_pagos as p')->join('tbl_medios_pago as m', 'm.id', '=', 'p.medio')
            ->where($cobro ? 'p.id_cobro' : 'p.id_venta', $cobro ?? $venta->id)->lockForUpdate()->get(['p.id', 'p.importe', 'p.revertido', 'm.codigo']);
        $pago = $pagos->first();
        if ($pagos->count() !== 1 || $pago->codigo !== 'EFECTIVO'
            || ! BigDecimal::of($pago->importe)->isEqualTo($venta->total)) {
            throw new ConflictHttpException('Solo se puede anular una venta con un cobro completo en efectivo.');
        }

        return $pago;
    }
}
