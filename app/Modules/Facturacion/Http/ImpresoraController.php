<?php

namespace App\Modules\Facturacion\Http;

use App\Modules\Facturacion\Application\PreferenciasImpresion;
use App\Modules\Facturacion\Infrastructure\ColasCups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImpresoraController
{
    public function index(ColasCups $cups, PreferenciasImpresion $preferencias): JsonResponse
    {
        return response()->json(['colas' => array_values($cups->listar()), 'seleccion' => $preferencias->actual()]);
    }

    public function guardar(Request $request, ColasCups $cups, PreferenciasImpresion $preferencias): JsonResponse
    {
        $datos = $request->validate([
            'cola' => ['required', 'string', 'regex:'.ColasCups::NOMBRE],
            'formato' => ['required', 'string', Rule::in(PreferenciasImpresion::FORMATOS)],
        ]);
        if (! isset($cups->listar()[$datos['cola']])) {
            throw ValidationException::withMessages(['cola' => 'Elige una impresora configurada en CUPS.']);
        }
        $preferencias->guardar($datos);

        return response()->json(['seleccion' => $datos]);
    }

    public function trabajo(Request $request, ColasCups $cups): JsonResponse
    {
        abort_unless((string) $request->user()->id === $request->query('operador'), 403);

        return response()->json($cups->estadoTrabajo($request->query('cola'), $request->query('trabajo')));
    }
}
