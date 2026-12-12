<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Ventas\Audio\VocesCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VozCajaController
{
    public function index(VocesCaja $catalogo): JsonResponse
    {
        $voces = $catalogo->disponibles();
        $opciones = [];
        foreach ($voces as $id => $voz) {
            $opciones[] = ['id' => $id, 'nombre' => $voz['nombre'], 'muestra' => is_readable($catalogo->muestra($id))];
        }

        return response()->json(['activa' => $catalogo->activa($voces), 'voces' => $opciones]);
    }

    public function guardar(Request $request, VocesCaja $catalogo): JsonResponse
    {
        $datos = $request->validate(['voz' => ['required', 'string', Rule::in(array_keys($catalogo->disponibles()))]]);
        $catalogo->guardar($datos['voz']);

        return response()->json(['activa' => $datos['voz']]);
    }

    public function muestra(string $voz, VocesCaja $catalogo): BinaryFileResponse
    {
        abort_unless(isset($catalogo->disponibles()[$voz]) && is_readable($catalogo->muestra($voz)), 404);

        return response()->file($catalogo->muestra($voz), ['Content-Type' => 'audio/wav']);
    }
}
