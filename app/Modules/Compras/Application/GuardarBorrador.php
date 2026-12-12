<?php

namespace App\Modules\Compras\Application;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class GuardarBorrador
{
    public function ejecutar(array $datos, int $actor, ?int $id = null): int
    {
        return DB::transaction(function () use ($datos, $actor, $id) {
            if ($id !== null) {
                $compra = DB::table('tbl_compras')->lockForUpdate()->find($id);
                abort_if(! $compra, 404);
                if ((int) $compra->estado !== 1) {
                    throw new ConflictHttpException('Solo se pueden editar compras en borrador.');
                }
            }

            $detalles = $this->lineas($datos['detalles'], false);
            $bonificaciones = $this->lineas($datos['bonificaciones'] ?? [], true);
            $total = BigDecimal::zero();
            foreach ($detalles as $linea) {
                $total = $total->plus($linea['importe']);
            }
            if ($total->isGreaterThan('9999999999.99')) {
                throw ValidationException::withMessages(['detalles' => 'El total de compra excede el rango permitido.']);
            }

            $cabecera = [
                'id_almacen' => $datos['id_almacen'],
                'id_proveedor' => $datos['id_proveedor'] ?? null,
                'sustento' => $datos['sustento'],
                'numero_documento' => $datos['numero_documento'] ?? null,
                'observaciones' => $datos['observaciones'] ?? null,
                'total' => (string) $total,
            ];

            if ($id === null) {
                $id = DB::table('tbl_compras')->insertGetId($cabecera + ['id_usuario' => $actor]);
            } else {
                DB::table('tbl_compras')->where('id', $id)->update($cabecera);
                DB::table('tbl_compras_detalles')->where('id_compra', $id)->delete();
                DB::table('tbl_bonificaciones')->where('id_compra', $id)->delete();
            }

            DB::table('tbl_compras_detalles')->insert(array_map(fn (array $linea) => $linea + ['id_compra' => $id], $detalles));
            if ($bonificaciones !== []) {
                DB::table('tbl_bonificaciones')->insert(array_map(fn (array $linea) => $linea + ['id_compra' => $id], $bonificaciones));
            }

            return $id;
        }, 3);
    }

    private function lineas(array $entradas, bool $bonificacion): array
    {
        $presentaciones = DB::table('tbl_presentaciones as r')
            ->join('tbl_productos as p', 'p.id', '=', 'r.id_producto')
            ->join('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
            ->where(['r.activo' => 1, 'p.activo' => 1])->whereIn('r.id', array_column($entradas, 'id_presentacion'))
            ->select('r.id', 'r.id_producto', 'r.factor_conversion', 'p.afectacion', 'u.fraccionable')->get()->keyBy('id');

        $lineas = [];
        $grupo = $bonificacion ? 'bonificaciones' : 'detalles';
        foreach ($entradas as $indice => $entrada) {
            $presentacion = $presentaciones->get($entrada['id_presentacion']);
            if (! $presentacion) {
                throw ValidationException::withMessages(["$grupo.$indice.id_presentacion" => 'Selecciona una presentación activa.']);
            }

            $cantidad = BigDecimal::of($entrada['cantidad']);
            $base = $cantidad->multipliedBy($presentacion->factor_conversion);
            if ($base->isGreaterThan('999999.999')
                || ! $base->isEqualTo($base->toScale($presentacion->fraccionable ? 3 : 0, RoundingMode::Down))) {
                throw ValidationException::withMessages(["$grupo.$indice.cantidad" => 'La cantidad no se puede representar en la unidad base.']);
            }

            $linea = [
                'id_presentacion' => $presentacion->id,
                'id_producto' => $presentacion->id_producto,
                'cantidad' => (string) $cantidad,
                'factor_conversion' => $presentacion->factor_conversion,
                'cantidad_base' => (string) $base->toScale(3),
            ];

            if (! $bonificacion) {
                $precio = BigDecimal::of($entrada['precio_compra']);
                $descuento = $entrada['descuento'] ?? '0.00';
                $importe = $cantidad->multipliedBy($precio)->toScale(2, RoundingMode::HalfUp)->minus($descuento);
                if ($importe->isNegative() || $importe->isGreaterThan('99999999.99')) {
                    throw ValidationException::withMessages(["$grupo.$indice.precio_compra" => 'El importe neto de la línea está fuera del rango permitido.']);
                }
                $linea += ['precio_compra' => (string) $precio, 'descuento' => $descuento, 'importe' => (string) $importe, 'afectacion' => $presentacion->afectacion];
            }

            $lineas[] = $linea;
        }

        return $lineas;
    }
}
