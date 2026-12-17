<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Ventas\Application\ConfirmarCobroIndividual;
use App\Modules\Ventas\Application\RegistrarVentaDirecta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VentaDirectaController
{
    public function store(Request $request, RegistrarVentaDirecta $registrar): JsonResponse
    {
        $datos = $request->validate([
            'solicitud_id' => ['required', 'uuid:4'],
            'cliente' => ['nullable', 'integer', 'min:1', 'max:16777215'],
            'tipo' => ['required', 'integer', 'in:1,3'],
            'serie' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'lineas' => ['required', 'array', 'list', 'max:100'],
            'lineas.*' => ['required', 'array:presentacion,cantidad,precio'],
            'lineas.*.presentacion' => ['required', 'integer', 'distinct', 'min:1', 'max:16777215'],
            'lineas.*.cantidad' => ['required', 'string', 'regex:/\\A\d{1,6}(?:\.\d{1,3})?\\z/', 'numeric', 'gt:0'],
            'lineas.*.precio' => ['required', 'string', 'regex:/\\A\d{1,6}(?:\.\d{1,4})?\\z/'],
        ]);
        $venta = $registrar->ejecutar($request->user(), [
            'solicitud_id' => strtolower($datos['solicitud_id']),
            'cliente' => isset($datos['cliente']) ? (int) $datos['cliente'] : null,
            'tipo' => (int) $datos['tipo'],
            'serie' => isset($datos['serie']) ? (int) $datos['serie'] : null,
            'lineas' => array_map(fn (array $linea) => [
                'presentacion' => (int) $linea['presentacion'], 'cantidad' => $linea['cantidad'], 'precio' => $linea['precio'],
            ], $datos['lineas']),
        ]);

        return response()->json($venta, $venta['repetida'] ? 200 : 201);
    }

    public function cobrar(Request $request, int $venta, ConfirmarCobroIndividual $confirmar): JsonResponse
    {
        $request->validate(['efectivo_confirmado' => ['required', 'accepted']]);
        $pago = $confirmar->cobrarDirecta($venta, $request->user()->id);

        return response()->json($pago, $pago['repetida'] ? 200 : 201);
    }
}
