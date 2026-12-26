<?php

namespace App\Modules\Ventas\Application;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AnularVentaIndividual
{
    public function ejecutar(int $lineaId, int $usuarioId, string $motivo, bool $reembolsoConfirmado): array
    {
        $tieneVinculosFiscales = Schema::hasTable('tbl_comprobante_ventas');

        return DB::transaction(function () use ($lineaId, $usuarioId, $motivo, $reembolsoConfirmado, $tieneVinculosFiscales) {
            $referencia = DB::table('tbl_venta_individual')->find($lineaId);
            abort_if(! $referencia, 404);

            $nuevoCobro = DB::table('tbl_cobro_lineas')->where('id_linea', $lineaId)->value('id_cobro');
            if ($referencia->id_venta === null || $nuevoCobro !== null) {
                return $this->anularCaptura($referencia, $usuarioId, $motivo, $reembolsoConfirmado);
            }

            $venta = DB::table('tbl_ventas')->lockForUpdate()->find($referencia->id_venta);
            abort_unless($venta && $venta->solicitud_directa_id === null && $venta->id_cierre === null, 409,
                'Esta venta requiere su propio flujo de corrección.');
            $grupo = DB::table('tbl_cobro_ventas')->where('id_venta', $venta->id)->value('id_cobro');
            if ($grupo && DB::table('tbl_cobro_ventas')->where('id_cobro', $grupo)->count() > 1) {
                throw new ConflictHttpException('Esta venta pertenece a un cobro conjunto y necesita una devolución conjunta.');
            }
            $lineas = DB::table('tbl_venta_individual')->where('id_venta', $venta->id)->lockForUpdate()->get();
            $linea = $lineas->first();
            if ($lineas->count() !== 1 || (int) $linea->id !== $lineaId) {
                throw new ConflictHttpException('La venta no corresponde a una operación individual de una sola línea.');
            }

            $pago = $this->pagoCompleto($venta, null);
            if ((int) $venta->estado === 2 && $linea->anulada && $pago->revertido) {
                $idReverso = $this->reponerInventario($linea, (int) $venta->id_almacen, $usuarioId, $motivo, true);

                return ['id_venta' => (int) $venta->id, 'id_reverso' => $idReverso, 'repetida' => true];
            }
            abort_if((int) $venta->estado !== 1 || $linea->anulada || $pago->revertido, 409,
                'El estado de la venta requiere revisión antes de anular.');
            $this->verificarReembolso($reembolsoConfirmado);

            if ((int) $venta->estado_fiscal === 2
                || ($tieneVinculosFiscales && DB::table('tbl_comprobante_ventas')->where('id_venta', $venta->id)->exists())) {
                throw new ConflictHttpException('La venta tiene un comprobante asociado y requiere el flujo tributario correspondiente.');
            }

            $idReverso = $this->reponerInventario($linea, (int) $venta->id_almacen, $usuarioId, $motivo);
            DB::table('tbl_pagos')->where('id', $pago->id)->update(['revertido' => true]);
            DB::table('tbl_venta_individual')->where('id', $lineaId)->update(['anulada' => true]);
            DB::table('tbl_ventas')->where('id', $venta->id)->update(['estado' => 2, 'motivo_anulacion' => $motivo]);
            $this->auditar($usuarioId, 'tbl_ventas', (int) $venta->id, $motivo, [$idReverso], $pago);

            return ['id_venta' => (int) $venta->id, 'id_reverso' => $idReverso, 'repetida' => false];
        }, 3);
    }

    private function anularCaptura(object $referencia, int $usuario, string $motivo, bool $reembolsoConfirmado): array
    {
        $almacen = (int) $referencia->id_almacen;
        DB::table('tbl_almacenes')->lockForUpdate()->find($almacen);
        $cobro = DB::table('tbl_cobro_lineas')->where('id_linea', $referencia->id)->lockForUpdate()->value('id_cobro');
        $ids = $cobro ? DB::table('tbl_cobro_lineas')->where('id_cobro', $cobro)->pluck('id_linea') : [$referencia->id];
        $lineas = DB::table('tbl_venta_individual')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        abort_if($lineas->isEmpty() || $lineas->contains(fn ($linea) => $linea->id_venta !== null
            || (int) $linea->id_almacen !== $almacen), 409, 'La operación pertenece a un cierre o requiere revisión.');

        $total = $lineas->reduce(fn (BigDecimal $total, $linea) => $total->plus($linea->importe), BigDecimal::zero());
        $pago = $cobro ? $this->pagoCompleto((object) ['total' => (string) $total], (int) $cobro) : null;
        $repetida = $lineas->every(fn ($linea) => $linea->anulada) && ($pago === null || $pago->revertido);
        if (! $repetida) {
            abort_if($lineas->contains(fn ($linea) => $linea->anulada) || ($pago && $pago->revertido), 409,
                'El estado de la operación requiere revisión antes de anular.');
            if ($pago) {
                $this->verificarReembolso($reembolsoConfirmado);
            }
        }

        $reversos = [];
        foreach ($lineas as $linea) {
            $reversos[$linea->id] = $this->reponerInventario($linea, $almacen, $usuario, $motivo, $repetida);
        }
        if (! $repetida) {
            DB::table('tbl_venta_individual')->whereIn('id', $ids)->update(['anulada' => true]);
            if ($pago) {
                DB::table('tbl_pagos')->where('id', $pago->id)->update(['revertido' => true]);
            }
            $this->auditar($usuario, 'tbl_venta_individual', (int) $referencia->id, $motivo, $reversos, $pago);
        }

        return ['id_venta' => null, 'id_reverso' => $reversos[$referencia->id], 'repetida' => $repetida,
            'lineas_anuladas' => $lineas->count(), 'reembolso' => $pago !== null];
    }

    private function verificarReembolso(bool $confirmado): void
    {
        if (! $confirmado) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'reembolso_confirmado' => 'Confirma la devolución completa del efectivo antes de anular.',
            ]);
        }
    }

    private function reponerInventario(object $linea, int $almacen, int $usuario, string $motivo, bool $repetida = false): int
    {
        $clave = ['id_producto' => $linea->id_producto, 'id_almacen' => $almacen];
        $saldo = DB::table('tbl_existencias')->where($clave)->lockForUpdate()->first();
        $original = DB::table('tbl_movimientos_inventario')->where($clave)
            ->where(['id_venta_individual' => $linea->id, 'tipo' => 1])->lockForUpdate()->first();
        abort_unless($saldo && $original, 409, 'Falta el movimiento de la venta.');
        $cantidad = BigDecimal::of($original->cantidad)->negated();
        $ajustes = DB::table('tbl_auditoria')->where([
            'entidad' => 'tbl_venta_individual', 'id_entidad' => (string) $linea->id, 'accion' => 'CAMBIAR_CANTIDAD',
        ])->pluck('detalle')->map(fn ($detalle) => json_decode($detalle, true, flags: JSON_THROW_ON_ERROR)['id_movimiento']);
        if ($ajustes->isNotEmpty()) {
            $movimientos = DB::table('tbl_movimientos_inventario')->where($clave)->where('tipo', 4)
                ->whereIn('id', $ajustes)->lockForUpdate()->pluck('cantidad');
            abort_if($movimientos->count() !== $ajustes->count(), 409, 'Faltan ajustes de la captura.');
            foreach ($movimientos as $ajuste) {
                $cantidad = $cantidad->minus($ajuste);
            }
        }
        abort_unless($cantidad->isEqualTo($linea->cantidad_base),
            409, 'El movimiento original de inventario requiere revisión.');
        $reverso = DB::table('tbl_movimientos_inventario')->where('id_reverso_de', $original->id)->lockForUpdate()->value('id');
        if ($repetida && $reverso) {
            return (int) $reverso;
        }
        abort_if($repetida || $reverso, 409, 'El reverso de inventario requiere revisión.');
        $posterior = $cantidad->plus($saldo->cantidad);
        abort_if($posterior->isGreaterThan('999999.999'), 409, 'La reposición excede el rango del saldo de inventario.');

        $tipo = DB::table('tbl_tipos_movimiento')->where('codigo', 'REVERSO')->sole()->id;
        $id = DB::table('tbl_movimientos_inventario')->insertGetId($clave + [
            'id_usuario' => $usuario, 'tipo' => $tipo, 'cantidad' => (string) $cantidad,
            'stock_anterior' => $saldo->cantidad, 'stock_posterior' => (string) $posterior,
            'id_reverso_de' => $original->id, 'motivo' => $motivo,
        ]);
        DB::table('tbl_existencias')->where($clave)->update(['cantidad' => (string) $posterior]);

        return $id;
    }

    private function auditar(int $usuario, string $entidad, int $id, string $motivo, array $reversos, ?object $pago): void
    {
        DB::table('tbl_auditoria')->insert([
            'id_usuario' => $usuario, 'entidad' => $entidad, 'id_entidad' => (string) $id,
            'accion' => $pago ? 'ANULAR_VENTA_REEMBOLSO_TOTAL' : 'ANULAR_VENTA_PENDIENTE',
            'detalle' => json_encode([
                'motivo' => $motivo, 'id_pago' => $pago->id ?? null, 'importe_devuelto' => (string) ($pago->importe ?? '0.00'),
                'id_reverso' => reset($reversos), 'reversos' => $reversos,
            ], JSON_THROW_ON_ERROR),
        ]);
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
