<?php

namespace App\Modules\Ventas\Application;

use App\Models\User;
use App\Modules\Facturacion\Application\DatosComprobante;
use App\Modules\Facturacion\Application\GenerarComprobanteLocal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RegistrarVentaDirecta
{
    public function __construct(
        private GenerarComprobanteLocal $comprobantes,
        private ConfirmarCobroIndividual $cobros,
    ) {}

    public function ejecutar(User $usuario, array $datos): array
    {
        $solicitud = strtolower($datos['solicitud_id']);
        $huella = hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($usuario, $datos, $solicitud, $huella) {
            $terminal = DB::table('tbl_dispositivos')->where([
                'identificador' => RegistrarVentaIndividual::TERMINAL, 'tipo' => 'PC', 'activo' => true,
            ])->where(fn ($q) => $q->whereNull('id_usuario')->orWhere('id_usuario', $usuario->id))->lockForUpdate()->first();
            abort_unless($terminal && DB::table('tbl_almacenes')->where('activo', true)->find($terminal->id_almacen),
                409, 'La caja web no está habilitada para esta cuenta.');

            $registrada = DB::table('tbl_ventas')->where('solicitud_directa_id', $solicitud)->first();
            if ($registrada) {
                abort_unless((int) $registrada->id_usuario === (int) $usuario->id && $registrada->huella_solicitud_directa === $huella,
                    409, 'La solicitud ya se usó para otra venta.');
                $negativo = DB::table('tbl_movimientos_inventario as m')
                    ->join('tbl_venta_individual as i', 'i.id', '=', 'm.id_venta_individual')
                    ->where('i.id_venta', $registrada->id)->where('m.stock_posterior', '<', 0)->exists();

                return ['id' => (int) $registrada->id, 'total' => (string) $registrada->total,
                    'repetida' => true, 'advertencia_stock' => $negativo,
                    'cobrada' => DB::table('tbl_pagos')->where(['id_venta' => $registrada->id, 'revertido' => false])
                        ->where('importe', $registrada->total)->exists(),
                    'comprobante' => $this->comprobantes->existente((int) $registrada->id)];
            }

            $cliente = DB::table('tbl_clientes')->where('activo', true);
            if ($datos['cliente'] !== null) {
                $cliente->where('id', $datos['cliente']);
            } else {
                $cliente->where(['nombre' => 'clientehabitual', 'tipo_documento' => 0]);
            }
            $receptor = $cliente->sharedLock()->first();
            abort_unless($receptor, 409, 'Selecciona un cliente activo.');
            abort_unless($datos['serie'] !== null && Schema::hasTable('tbl_comprobantes'), 422,
                'Selecciona una serie activa para generar el comprobante.');

            $presentaciones = DB::table('tbl_presentaciones as pr')
                ->join('tbl_productos as p', 'p.id', '=', 'pr.id_producto')
                ->join('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
                ->where(['pr.activo' => true, 'p.activo' => true])
                ->whereIn('pr.id', array_column($datos['lineas'], 'presentacion'))
                ->orderBy('p.id')->orderBy('pr.id')->lockForUpdate()
                ->get(['pr.id', 'pr.nombre', 'pr.factor_conversion', 'pr.precio_venta', 'p.id as producto', 'p.descripcion',
                    'p.precio_compra', 'p.afectacion', 'u.fraccionable'])->keyBy('id');

            $fecha = now('America/Lima')->format('Y-m-d H:i:s.u');
            $total = BigDecimal::zero();
            $lineas = [];
            foreach ($datos['lineas'] as $entrada) {
                $pr = $presentaciones->get($entrada['presentacion']);
                abort_unless($pr, 422, 'Una presentación ya no está activa.');
                abort_unless(isset(DatosComprobante::AFECTACIONES[(int) $pr->afectacion]), 422,
                    'El producto «'.$pr->descripcion.'» tiene una afectación pendiente. Consulta al contador.');
                $cantidad = BigDecimal::of($entrada['cantidad']);
                $base = $cantidad->multipliedBy($pr->factor_conversion);
                $baseIntegridad = $base->toScale($pr->fraccionable ? 3 : 0, RoundingMode::Down);
                abort_unless($base->isPositive() && $base->isEqualTo($baseIntegridad) && $base->isLessThanOrEqualTo('999999.999'),
                    422, 'La cantidad de '.$pr->nombre.' es incompatible con su unidad base.');
                abort_unless(BigDecimal::of($pr->precio_venta)->isEqualTo($entrada['precio']), 409,
                    'El precio de '.$pr->nombre.' cambió. Vuelve a añadir la presentación.');
                $importe = $cantidad->multipliedBy($pr->precio_venta)->toScale(2, RoundingMode::HalfUp);
                abort_unless($importe->isPositive() && $importe->isLessThanOrEqualTo('99999999.99'), 422, 'El importe de una línea está fuera de rango.');
                $total = $total->plus($importe);
                $lineas[] = [
                    'id_producto' => $pr->producto, 'id_presentacion' => $pr->id, 'id_usuario' => $usuario->id,
                    'id_dispositivo' => $terminal->id, 'solicitud_id' => (string) Str::uuid(), 'id_almacen' => $terminal->id_almacen,
                    'solicita_comprobante' => true, 'descripcion_producto' => $pr->descripcion, 'nombre_presentacion' => $pr->nombre,
                    'cantidad' => (string) $cantidad, 'factor_conversion' => $pr->factor_conversion, 'cantidad_base' => (string) $baseIntegridad,
                    'precio_venta' => $pr->precio_venta, 'importe' => (string) $importe, 'costo_unitario' => $pr->precio_compra,
                    'afectacion' => $pr->afectacion, 'fecha_hora' => $fecha,
                ];
            }
            abort_if($total->isGreaterThan('99999999.99'), 422, 'El total supera el rango de un pago.');
            $venta = DB::table('tbl_ventas')->insertGetId([
                'id_usuario' => $usuario->id, 'id_cliente' => $receptor->id, 'id_almacen' => $terminal->id_almacen,
                'fecha_hora' => $fecha, 'solicita_comprobante' => true, 'total' => (string) $total,
                'solicitud_directa_id' => $solicitud, 'huella_solicitud_directa' => $huella,
                'tipo_comprobante_solicitado' => $datos['tipo'], 'id_serie_solicitada' => $datos['serie'],
            ]);

            $negativo = false;
            foreach ($lineas as $linea) {
                $clave = ['id_producto' => $linea['id_producto'], 'id_almacen' => $linea['id_almacen']];
                DB::table('tbl_existencias')->upsert([$clave + ['cantidad' => '0.000']], array_keys($clave), ['id_producto']);
                $anterior = DB::table('tbl_existencias')->where($clave)->lockForUpdate()->value('cantidad');
                $salida = BigDecimal::of($linea['cantidad_base'])->negated();
                $posterior = BigDecimal::of($anterior)->plus($salida);
                abort_if($posterior->isLessThan('-999999.999'), 422, 'El saldo resultante excede el rango admitido.');
                $idLinea = DB::table('tbl_venta_individual')->insertGetId($linea + ['id_venta' => $venta]);
                DB::table('tbl_existencias')->where($clave)->update(['cantidad' => (string) $posterior]);
                DB::table('tbl_movimientos_inventario')->insert($clave + [
                    'id_usuario' => $usuario->id, 'tipo' => 1, 'cantidad' => (string) $salida,
                    'stock_anterior' => $anterior, 'stock_posterior' => (string) $posterior,
                    'id_venta_individual' => $idLinea, 'motivo' => 'Venta directa registrada', 'fecha_hora' => $fecha,
                ]);
                $negativo = $negativo || $posterior->isNegative();
            }

            $this->cobros->cobrarDirecta($venta, $usuario->id);
            $comprobante = $this->comprobantes->generar($venta, $datos['serie'], $datos['tipo'], $receptor, $fecha, $total);

            return ['id' => $venta, 'total' => (string) $total, 'repetida' => false,
                'advertencia_stock' => $negativo, 'comprobante' => $comprobante, 'cobrada' => true];
        }, 3);
    }
}
