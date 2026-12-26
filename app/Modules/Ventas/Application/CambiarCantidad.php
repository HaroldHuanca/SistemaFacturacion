<?php

namespace App\Modules\Ventas\Application;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class CambiarCantidad
{
    public function ejecutar(int $id, int $usuario, string $anterior, string $cantidad): array
    {
        return DB::transaction(function () use ($id, $usuario, $anterior, $cantidad) {
            $almacen = DB::table('tbl_venta_individual')->where('id', $id)->value('id_almacen');
            abort_unless($almacen, 404);
            DB::table('tbl_almacenes')->lockForUpdate()->find($almacen);
            $fila = DB::table('tbl_venta_individual')->lockForUpdate()->find($id);
            abort_unless($fila && ! $fila->anulada && $fila->id_venta === null
                && str_starts_with($fila->fecha_hora, now('America/Lima')->toDateString().' ')
                && ! DB::table('tbl_cobro_lineas')->where('id_linea', $id)->lockForUpdate()->first(),
                409, 'Solo puedes modificar capturas pendientes de hoy.');
            $nueva = BigDecimal::of($cantidad);
            abort_unless($nueva->isPositive() && $nueva->isLessThanOrEqualTo('999999.999'), 422, 'Cantidad fuera de rango.');
            if ($nueva->isEqualTo($fila->cantidad)) {
                return ['importe' => $fila->importe, 'advertencia_stock' => false];
            }
            abort_unless(BigDecimal::of($fila->cantidad)->isEqualTo($anterior), 409, 'La cantidad cambió en otra caja. Actualiza la lista.');
            $unidad = DB::table('tbl_productos as p')->join('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
                ->where('p.id', $fila->id_producto)->sharedLock()->sole(['u.fraccionable']);
            $base = $nueva->multipliedBy($fila->factor_conversion);
            abort_unless($base->isEqualTo($base->toScale($unidad->fraccionable ? 3 : 0, RoundingMode::Down))
                && $base->isLessThanOrEqualTo('999999.999'), 422, 'La cantidad no es compatible con la unidad base.');
            $importe = $nueva->multipliedBy($fila->precio_venta)->toScale(2, RoundingMode::HalfUp)->minus($fila->descuento);
            abort_unless($importe->isPositive() && $importe->isLessThanOrEqualTo('99999999.99'), 422, 'El importe queda fuera del rango permitido.');

            $clave = ['id_producto' => $fila->id_producto, 'id_almacen' => $almacen];
            $saldo = DB::table('tbl_existencias')->where($clave)->lockForUpdate()->sole();
            $delta = BigDecimal::of($fila->cantidad_base)->minus($base);
            $posterior = $delta->plus($saldo->cantidad)->toScale(3);
            abort_if($posterior->abs()->isGreaterThan('999999.999'), 422, 'El saldo excede el rango de inventario.');
            $movimiento = DB::table('tbl_movimientos_inventario')->insertGetId($clave + [
                'id_usuario' => $usuario, 'tipo' => 4, 'cantidad' => (string) $delta,
                'stock_anterior' => $saldo->cantidad, 'stock_posterior' => (string) $posterior,
                'motivo' => "Cambio de cantidad en captura #$id",
            ]);
            DB::table('tbl_existencias')->where($clave)->update(['cantidad' => (string) $posterior]);
            DB::table('tbl_venta_individual')->where('id', $id)->update([
                'cantidad' => $cantidad, 'cantidad_base' => (string) $base, 'importe' => (string) $importe,
            ]);
            DB::table('tbl_auditoria')->insert([
                'id_usuario' => $usuario, 'entidad' => 'tbl_venta_individual', 'id_entidad' => (string) $id,
                'accion' => 'CAMBIAR_CANTIDAD', 'detalle' => json_encode([
                    'anterior' => $fila->cantidad, 'nueva' => $cantidad, 'id_movimiento' => $movimiento,
                ], JSON_THROW_ON_ERROR),
            ]);

            return ['importe' => (string) $importe, 'advertencia_stock' => $posterior->isNegative(), 'stock_posterior' => (string) $posterior];
        }, 3);
    }
}
