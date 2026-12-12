<?php

namespace App\Modules\Inventario\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AjustarExistencia
{
    public function ejecutar(int $producto, int $almacen, int $usuario, array $datos): array
    {
        return DB::transaction(function () use ($producto, $almacen, $usuario, $datos) {
            $ubicacion = DB::table('tbl_almacenes')->where('activo', true)->lockForUpdate()->find($almacen);
            abort_if(! $ubicacion, 404);

            $unidad = DB::table('tbl_productos as p')->join('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
                ->where('p.id', $producto)->select('u.fraccionable')->first();
            abort_if(! $unidad, 404);

            $clave = ['id_producto' => $producto, 'id_almacen' => $almacen];
            $saldo = DB::table('tbl_existencias')->where($clave)->lockForUpdate()->first();
            $ultimo = DB::table('tbl_movimientos_inventario')->where($clave)->orderByDesc('id')->lockForUpdate()->first();
            $cantidad = self::milesimas($datos['cantidad']);
            $anterior = self::milesimas((string) ($saldo->cantidad ?? '0'));
            $diferencia = $cantidad - $anterior;

            if ((int) ($ultimo->id ?? 0) !== (int) $datos['ultimo_movimiento']) {
                throw new ConflictHttpException('El saldo cambió. Recarga la ficha antes de guardar.');
            }
            if (! $unidad->fraccionable && $cantidad % 1000 !== 0) {
                throw ValidationException::withMessages(['cantidad' => 'La unidad base requiere una cantidad entera.']);
            }
            if ($diferencia === 0) {
                throw ValidationException::withMessages(['cantidad' => 'Ingresa una cantidad distinta al saldo actual.']);
            }
            if (abs($diferencia) > 999999999) {
                throw ValidationException::withMessages(['cantidad' => 'La diferencia excede el rango de un movimiento de inventario.']);
            }

            if (! $saldo) {
                DB::table('tbl_existencias')->insert($clave + ['cantidad' => self::decimal($cantidad)]);
            } else {
                DB::table('tbl_existencias')->where($clave)->update(['cantidad' => self::decimal($cantidad)]);
            }

            $tipo = DB::table('tbl_tipos_movimiento')->where('codigo', $ultimo || $anterior !== 0 ? 'AJUSTE' : 'INICIAL')->sole()->id;
            $id = DB::table('tbl_movimientos_inventario')->insertGetId($clave + [
                'id_usuario' => $usuario,
                'tipo' => $tipo,
                'cantidad' => self::decimal($diferencia),
                'stock_anterior' => self::decimal($anterior),
                'stock_posterior' => self::decimal($cantidad),
                'motivo' => $datos['motivo'],
            ]);

            return ['movimiento' => $id, 'cantidad' => self::decimal($cantidad), 'stock_negativo' => $cantidad < 0];
        }, 3);
    }

    private static function milesimas(string $decimal): int
    {
        [$entero, $fraccion] = array_pad(explode('.', ltrim($decimal, '-'), 2), 2, '');
        $valor = (int) $entero * 1000 + (int) str_pad($fraccion, 3, '0');

        return str_starts_with($decimal, '-') ? -$valor : $valor;
    }

    private static function decimal(int $valor): string
    {
        return ($valor < 0 ? '-' : '').intdiv(abs($valor), 1000).'.'.str_pad((string) (abs($valor) % 1000), 3, '0', STR_PAD_LEFT);
    }
}
