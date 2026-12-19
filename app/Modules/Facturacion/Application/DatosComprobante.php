<?php

namespace App\Modules\Facturacion\Application;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class DatosComprobante
{
    public const AFECTACIONES = [1 => '10', 2 => '20', 3 => '30'];

    public function receptor(object $cliente, int $tipo, BigDecimal $total): array
    {
        $documento = (string) $cliente->documento;
        $codigo = match ((int) $cliente->tipo_documento) {
            0 => '0',
            1 => '1',
            2 => '6',
            3 => '4',
            default => null,
        };
        if ($tipo === 1) {
            abort_unless($codigo === '6' && preg_match('/\A[0-9]{11}\z/', $documento),
                422, 'Selecciona un cliente con RUC de 11 dígitos para la factura.');
        }
        if ($codigo === '0') {
            abort_if($total->isGreaterThan('700.00'), 422, 'Identifica al cliente para una boleta superior a S/ 700.');
        }
        abort_unless(match ($codigo) {
            '0' => true,
            '1' => (bool) preg_match('/\A[0-9]{8}\z/', $documento),
            '6' => (bool) preg_match('/\A[0-9]{11}\z/', $documento),
            '4' => (bool) preg_match('/\A[A-Za-z0-9]{1,12}\z/', $documento),
            default => false,
        }, 422, 'Revisa el documento del cliente seleccionado.');

        return [
            'tipo' => $codigo,
            'documento' => $codigo === '0' ? '-' : $documento,
            'nombre' => $codigo === '0' ? 'Cliente habitual' : $cliente->nombre,
        ];
    }

    public function detalles(iterable $lineas, bool $agrupar): array
    {
        $grupos = [];
        foreach ($lineas as $linea) {
            $clave = $agrupar ? json_encode([
                $linea->id_producto, $linea->id_presentacion, $linea->factor_conversion,
                $linea->precio_venta, $linea->afectacion, $linea->tipo_operacion,
                $linea->descuento, $linea->valor_referencial,
            ], JSON_THROW_ON_ERROR) : $linea->id;

            if (! isset($grupos[$clave])) {
                $grupos[$clave] = clone $linea;

                continue;
            }

            // Conservar el primer ID y sumar lo cobrado, incluido el redondeo de cada captura.
            $grupo = $grupos[$clave];
            $grupo->cantidad = (string) BigDecimal::of($grupo->cantidad)->plus($linea->cantidad);
            $grupo->importe = (string) BigDecimal::of($grupo->importe)->plus($linea->importe);
        }

        return array_map($this->detalle(...), array_values($grupos));
    }

    public function detalle(object $linea): array
    {
        $afectacion = self::AFECTACIONES[(int) $linea->afectacion] ?? null;
        abort_unless($afectacion, 422, 'El producto «'.$linea->descripcion_producto.'» tiene una afectación pendiente de revisión.');
        abort_unless(BigDecimal::of($linea->descuento)->isZero(), 422, 'El comprobante local requiere líneas sin descuento.');
        $importe = BigDecimal::of($linea->importe)->toScale(2);
        $cantidad = BigDecimal::of($linea->cantidad);
        $gravada = $afectacion === '10';
        $base = $gravada ? $importe->dividedBy('1.18', 2, RoundingMode::HalfUp) : $importe;
        $igv = $importe->minus($base);

        return [
            'id_venta_individual' => $linea->id,
            'descripcion' => mb_substr($linea->descripcion_producto.' · '.$linea->nombre_presentacion, 0, 255),
            'codigo_unidad' => BigDecimal::of($linea->factor_conversion)->isEqualTo(1) ? $linea->unidad : 'NIU',
            'cantidad' => (string) $cantidad,
            'valor_unitario' => (string) $base->dividedBy($cantidad, 6, RoundingMode::HalfUp),
            'precio_unitario' => $linea->precio_venta,
            'codigo_afectacion_sunat' => $afectacion,
            'base_imponible' => (string) $base,
            'igv' => (string) $igv,
            'importe' => (string) $importe,
        ];
    }
}
