<?php

namespace App\Modules\Compras\Application;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RecibirCompra
{
    public function ejecutar(int $id, int $actor): array
    {
        return DB::transaction(function () use ($id, $actor) {
            $compra = DB::table('tbl_compras')->lockForUpdate()->find($id);
            abort_if(! $compra, 404);

            if ((int) $compra->estado === 2) {
                $auditoria = DB::table('tbl_auditoria')->where(['entidad' => 'tbl_compras', 'id_entidad' => (string) $id, 'accion' => 'RECIBIR_COMPRA'])
                    ->orderByDesc('id')->value('detalle');

                return ['repetida' => true, 'costos_pendientes' => json_decode($auditoria ?? '{}', true)['costos_pendientes'] ?? []];
            }
            if ((int) $compra->estado !== 1) {
                throw new ConflictHttpException('Solo se puede recibir una compra en borrador.');
            }
            if (! DB::table('tbl_almacenes')->where('activo', true)->lockForUpdate()->find($compra->id_almacen)) {
                throw new ConflictHttpException('El almacén de la compra está inactivo.');
            }

            $detalles = DB::table('tbl_compras_detalles')->where('id_compra', $id)->orderBy('id')->get()->groupBy('id_producto');
            $bonificaciones = DB::table('tbl_bonificaciones')->where('id_compra', $id)->orderBy('id')->get()->groupBy('id_producto');
            if ($detalles->isEmpty()) {
                throw new ConflictHttpException('Agrega los productos pagados antes de recibir la compra.');
            }

            $ids = $detalles->keys()->merge($bonificaciones->keys())->unique()->sort()->values();
            $productos = DB::table('tbl_productos')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $fecha = now('America/Lima')->format('Y-m-d H:i:s.u');
            $pendientes = [];
            foreach ($ids as $producto) {
                $clave = ['id_producto' => $producto, 'id_almacen' => $compra->id_almacen];
                $saldo = DB::table('tbl_existencias')->where($clave)->lockForUpdate()->first();
                if (! $saldo) {
                    DB::table('tbl_existencias')->insert($clave);
                }
                $actual = BigDecimal::of($saldo->cantidad ?? '0.000');
                $pagadas = $detalles->get($producto, collect());
                $gratis = $bonificaciones->get($producto, collect());
                foreach ($pagadas as $linea) {
                    $actual = $this->movimiento($clave, $actor, $actual, $linea, 2);
                }
                foreach ($gratis as $linea) {
                    $actual = $this->movimiento($clave, $actor, $actual, $linea, 3);
                }
                DB::table('tbl_existencias')->where($clave)->update(['cantidad' => (string) $actual]);

                if ($pagadas->isEmpty()) {
                    $pendientes[] = (int) $producto;

                    continue;
                }
                $usarImporteNeto = $gratis->isNotEmpty() || $pagadas->contains(fn ($linea) => ! BigDecimal::of($linea->descuento)->isZero());
                $cantidad = BigDecimal::zero();
                $costo = BigDecimal::zero();
                foreach ($pagadas as $linea) {
                    $cantidad = $cantidad->plus($linea->cantidad_base);
                    $importe = $usarImporteNeto
                        ? BigDecimal::of($linea->importe)
                        : BigDecimal::of($linea->cantidad)->multipliedBy($linea->precio_compra);
                    $costo = $costo->plus($importe);
                }
                $unitario = $costo->dividedBy($cantidad, 4, RoundingMode::HalfUp);
                if ($unitario->isGreaterThan('999999.9999')) {
                    throw new ConflictHttpException('El costo por unidad base excede el rango para el producto #'.$producto.'.');
                }
                if (! $productos[$producto]->fecha_ultimo_costo || $productos[$producto]->fecha_ultimo_costo <= $fecha) {
                    DB::table('tbl_productos')->where('id', $producto)->update([
                        'precio_compra' => (string) $unitario, 'fecha_ultimo_costo' => $fecha,
                    ]);
                }
            }

            DB::table('tbl_compras')->where('id', $id)->update(['estado' => 2, 'recibido_en' => $fecha]);
            DB::table('tbl_auditoria')->insert([
                'id_usuario' => $actor, 'entidad' => 'tbl_compras', 'id_entidad' => (string) $id, 'accion' => 'RECIBIR_COMPRA',
                'detalle' => json_encode(['costos_pendientes' => $pendientes], JSON_THROW_ON_ERROR),
            ]);

            return ['repetida' => false, 'costos_pendientes' => $pendientes];
        }, 3);
    }

    private function movimiento(array $clave, int $actor, BigDecimal $anterior, object $linea, int $tipo): BigDecimal
    {
        $posterior = $anterior->plus($linea->cantidad_base);
        if ($posterior->isGreaterThan('999999.999')) {
            throw new ConflictHttpException('La recepción supera el saldo admitido para el producto #'.$clave['id_producto'].'.');
        }
        DB::table('tbl_movimientos_inventario')->insert($clave + [
            'id_usuario' => $actor, 'tipo' => $tipo, 'cantidad' => $linea->cantidad_base,
            'stock_anterior' => (string) $anterior, 'stock_posterior' => (string) $posterior,
            $tipo === 2 ? 'id_compra_detalle' : 'id_bonificacion' => $linea->id,
            'motivo' => $tipo === 2 ? 'Recepción de compra' : 'Recepción de bonificación',
        ]);

        return $posterior;
    }
}
