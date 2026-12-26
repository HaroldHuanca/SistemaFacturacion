<?php

namespace App\Modules\Ventas\Application;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CobrarSeleccion
{
    public function ejecutar(array $ids, string $uuid, int $actor, ConfirmarCobroIndividual $confirmar, CobrarLineas $cobrarLineas, ?string $totalConfirmado = null): array
    {
        $ids = array_map('intval', $ids);
        $uuid = strtolower($uuid);
        if (DB::table('tbl_venta_individual')->whereIn('id', $ids)->whereNull('id_venta')->exists()
            || DB::table('tbl_cobro_lineas')->whereIn('id_linea', $ids)->exists()) {
            return $cobrarLineas->ejecutar($ids, $uuid, $actor, $totalConfirmado);
        }

        return DB::transaction(function () use ($ids, $uuid, $actor, $confirmar) {
            DB::table('tbl_cobros_agrupados')->upsert(
                ['solicitud_id' => $uuid, 'id_usuario' => $actor],
                ['solicitud_id'],
                ['solicitud_id'],
            );
            $cobro = DB::table('tbl_cobros_agrupados')->where('solicitud_id', $uuid)->lockForUpdate()->sole();
            $lineas = DB::table('tbl_venta_individual')->whereIn('id', $ids)->get(['id', 'id_venta', 'fecha_hora']);
            $ventas = $lineas->pluck('id_venta')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $registradas = DB::table('tbl_cobro_ventas')->where('id_cobro', $cobro->id)->orderBy('id_venta')->pluck('id_venta')
                ->map(fn ($id) => (int) $id)->all();
            if ((int) $cobro->id_usuario !== $actor || $lineas->count() !== count($ids)
                || ($registradas !== [] && $registradas !== $ventas)) {
                throw new ConflictHttpException('La selección cambió o la solicitud ya se usó con otros datos.');
            }
            if ($registradas !== []) {
                return ['id' => (int) $cobro->id, 'total' => (string) $cobro->total, 'repetida' => true];
            }
            $fecha = now('America/Lima')->toDateString();
            if ($lineas->contains(fn ($linea) => ! str_starts_with($linea->fecha_hora, $fecha.' '))) {
                throw new ConflictHttpException('Selecciona únicamente ventas pendientes de hoy.');
            }

            $cabeceras = DB::table('tbl_ventas')->whereIn('id', $ventas)->orderBy('id')->lockForUpdate()->get(['id', 'id_almacen']);
            if ($cabeceras->count() !== count($ids) || $cabeceras->pluck('id_almacen')->unique()->count() !== 1
                || DB::table('tbl_cobro_ventas')->whereIn('id_venta', $ventas)->lockForUpdate()->first()) {
                throw new ConflictHttpException('Selecciona ventas pendientes de un solo almacén.');
            }

            $total = BigDecimal::zero();
            foreach ($lineas->sortBy('id_venta') as $linea) {
                $pago = $confirmar->ejecutar($linea->id, $actor);
                if ($pago['repetida']) {
                    throw new ConflictHttpException('Ya se cobró una fila. Actualiza el listado y vuelve a seleccionar.');
                }

                $total = $total->plus($pago['importe']);
            }
            if ($total->isGreaterThan('9999999999.99')) {
                throw new ConflictHttpException('El total de la selección excede el rango admitido.');
            }
            DB::table('tbl_cobro_ventas')->insert(array_map(fn ($venta) => ['id_venta' => $venta, 'id_cobro' => $cobro->id], $ventas));
            DB::table('tbl_cobros_agrupados')->where('id', $cobro->id)->update(['total' => (string) $total]);

            return ['id' => (int) $cobro->id, 'total' => (string) $total, 'repetida' => false];
        }, 3);
    }
}
