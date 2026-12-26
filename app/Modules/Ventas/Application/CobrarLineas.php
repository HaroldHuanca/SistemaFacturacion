<?php

namespace App\Modules\Ventas\Application;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CobrarLineas
{
    public function __construct(private GenerarBoletaDeCobro $boletas) {}

    public function ejecutar(array $ids, string $uuid, int $actor, ?string $totalConfirmado = null): array
    {
        $ids = array_map('intval', $ids);
        sort($ids);
        $uuid = strtolower($uuid);

        return DB::transaction(function () use ($ids, $uuid, $actor, $totalConfirmado) {
            $almacen = DB::table('tbl_venta_individual')->where('id', $ids[0])->value('id_almacen');
            abort_unless($almacen, 409, 'La selección contiene una fila inexistente.');
            DB::table('tbl_almacenes')->lockForUpdate()->find($almacen);
            DB::table('tbl_cobros_agrupados')->upsert(
                ['solicitud_id' => $uuid, 'id_usuario' => $actor], ['solicitud_id'], ['solicitud_id']
            );
            $cobro = DB::table('tbl_cobros_agrupados')->where('solicitud_id', $uuid)->lockForUpdate()->sole();
            $vinculadas = DB::table('tbl_cobro_lineas')->where('id_cobro', $cobro->id)->orderBy('id_linea')
                ->lockForUpdate()->pluck('id_linea')->map(fn ($id) => (int) $id)->all();
            $pago = DB::table('tbl_pagos')->where('id_cobro', $cobro->id)->lockForUpdate()->first();
            if ((int) $cobro->id_usuario !== $actor || ($vinculadas && $vinculadas !== $ids)
                || DB::table('tbl_cobro_ventas')->where('id_cobro', $cobro->id)->lockForUpdate()->first()) {
                throw new ConflictHttpException('La solicitud se usó con otros datos.');
            }
            if ($vinculadas && $pago) {
                return ['id' => (int) $cobro->id, 'id_pago' => (int) $pago->id, 'total' => (string) $pago->importe, 'repetida' => true]
                    + $this->boletas->registrada((int) $cobro->id);
            }

            $lineas = DB::table('tbl_venta_individual')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $hoy = now('America/Lima')->toDateString();
            if ($lineas->count() !== count($ids) || $lineas->contains(fn ($linea) => $linea->anulada
                || $linea->id_venta !== null || $linea->id_almacen !== $almacen
                || ! str_starts_with($linea->fecha_hora, $hoy.' '))
                || DB::table('tbl_cobro_lineas')->whereIn('id_linea', $ids)->lockForUpdate()->first()) {
                throw new ConflictHttpException('Hay filas que ya se cobraron o no están pendientes en la caja de hoy.');
            }

            $medio = DB::table('tbl_medios_pago')->where(['codigo' => 'EFECTIVO', 'habilitado' => 1])->sharedLock()->value('id');
            abort_unless($medio, 409, 'El cobro en efectivo está deshabilitado.');
            $total = $lineas->reduce(fn (BigDecimal $total, $linea) => $total->plus($linea->importe), BigDecimal::zero());
            abort_if($totalConfirmado !== null && ! $total->isEqualTo($totalConfirmado), 409,
                'El importe cambió en otra caja. Revisa las cantidades y vuelve a confirmar el pago.');
            if ($total->isGreaterThan('99999999.99')) {
                throw new ConflictHttpException('El total supera el rango de un pago.');
            }

            DB::table('tbl_cobro_lineas')->insert(array_map(fn ($id) => ['id_linea' => $id, 'id_cobro' => $cobro->id], $ids));
            $idPago = DB::table('tbl_pagos')->insertGetId(['id_cobro' => $cobro->id, 'medio' => $medio, 'importe' => (string) $total]);
            DB::table('tbl_cobros_agrupados')->where('id', $cobro->id)->update(['total' => (string) $total]);
            DB::table('tbl_auditoria')->insert([
                'id_usuario' => $actor, 'entidad' => 'tbl_cobros_agrupados', 'id_entidad' => (string) $cobro->id,
                'accion' => 'CONFIRMAR_COBRO_EFECTIVO', 'detalle' => json_encode(['lineas' => $ids, 'id_pago' => $idPago], JSON_THROW_ON_ERROR),
            ]);

            return ['id' => (int) $cobro->id, 'id_pago' => $idPago, 'total' => (string) $total, 'repetida' => false]
                + $this->boletas->ejecutar($lineas, (int) $almacen, $actor);
        }, 3);
    }
}
