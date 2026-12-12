<?php

namespace App\Modules\Ventas\Application;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ConfirmarCobroIndividual
{
    public function ejecutar(int $lineaId, int $usuarioId): array
    {
        return DB::transaction(function () use ($lineaId, $usuarioId) {
            $referencia = DB::table('tbl_venta_individual')->find($lineaId, ['id_venta']);
            abort_if(! $referencia, 404);

            $venta = DB::table('tbl_ventas')->lockForUpdate()->find($referencia->id_venta);
            $lineas = DB::table('tbl_venta_individual')->where('id_venta', $venta->id)->lockForUpdate()->get(['id', 'anulada']);
            if ((int) $venta->estado !== 1 || $lineas->count() !== 1 || $lineas->first()->anulada) {
                throw new ConflictHttpException('Solo se puede cobrar una venta individual vigente.');
            }

            $pagos = DB::table('tbl_pagos')->where('id_venta', $venta->id)->lockForUpdate()->get(['id', 'importe', 'revertido']);
            if ($pagos->isNotEmpty()) {
                $pago = $pagos->first();
                if ($pagos->count() !== 1 || $pago->revertido || (string) $pago->importe !== (string) $venta->total) {
                    throw new ConflictHttpException('El pago existente requiere revisión.');
                }

                return ['id_pago' => (int) $pago->id, 'importe' => (string) $venta->total, 'repetida' => true];
            }

            $medio = DB::table('tbl_medios_pago')->where('codigo', 'EFECTIVO')->where('habilitado', true)->sharedLock()->first();
            if (! $medio) {
                throw new ConflictHttpException('El cobro en efectivo está deshabilitado.');
            }

            $id = DB::table('tbl_pagos')->insertGetId([
                'id_venta' => $venta->id,
                'medio' => $medio->id,
                'importe' => $venta->total,
            ]);
            DB::table('tbl_auditoria')->insert([
                'id_usuario' => $usuarioId,
                'entidad' => 'tbl_ventas',
                'id_entidad' => (string) $venta->id,
                'accion' => 'CONFIRMAR_COBRO_EFECTIVO',
                'detalle' => json_encode(['id_pago' => $id, 'importe' => (string) $venta->total], JSON_THROW_ON_ERROR),
            ]);

            return ['id_pago' => (int) $id, 'importe' => (string) $venta->total, 'repetida' => false];
        }, 3);
    }
}
