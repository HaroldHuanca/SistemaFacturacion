<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Ventas\Application\RegistrarDevolucion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DevolucionController
{
    public function show(int $comprobante, RegistrarDevolucion $devoluciones): JsonResponse
    {
        return response()->json($devoluciones->consultar($comprobante));
    }

    public function store(Request $request, int $comprobante, RegistrarDevolucion $devoluciones): JsonResponse
    {
        $datos = $request->validate([
            'solicitud_id' => ['required', 'uuid:4'],
            'total' => ['required', 'boolean'],
            'anulacion' => ['sometimes', 'boolean'],
            'motivo' => ['required', 'string', 'max:255'],
            'reembolso_confirmado' => ['required', 'accepted'],
            'importe_confirmado' => ['required', 'string', 'regex:/\A\d{1,10}\.\d{2}\z/', 'numeric', 'gt:0'],
            'lineas' => ['required', 'array', 'list', 'max:100'],
            'lineas.*' => ['required', 'array:id,cantidad,reponer'],
            'lineas.*.id' => ['required', 'integer', 'distinct', 'min:1', 'max:4294967295'],
            'lineas.*.cantidad' => ['required', 'string', 'regex:/\A\d{1,9}(?:\.\d{1,3})?\z/', 'numeric', 'gt:0'],
            'lineas.*.reponer' => ['required', 'boolean'],
        ]);
        $resultado = $devoluciones->ejecutar($comprobante, (int) $request->user()->id, $datos);

        return response()->json($resultado, $resultado['repetida'] ? 200 : 201);
    }
}
