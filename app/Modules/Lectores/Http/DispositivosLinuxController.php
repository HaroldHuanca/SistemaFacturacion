<?php

namespace App\Modules\Lectores\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DispositivosLinuxController
{
    public const CACHE_KEY = 'lectores-linux-detectados';

    public function sincronizar(Request $request): JsonResponse
    {
        $token = config('lectores.token_local');
        abort_unless(in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && is_string($token) && strlen($token) >= 32 && hash_equals($token, (string) $request->bearerToken()), 403);
        $datos = $request->validate([
            'dispositivos' => ['present', 'array', 'max:64'],
            'dispositivos.*' => ['required', 'array:huella,nombre,ruta,clase,permitido'],
            'dispositivos.*.huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/', 'distinct'],
            'dispositivos.*.nombre' => ['required', 'string', 'max:120'],
            'dispositivos.*.ruta' => ['required', 'string', 'max:255', 'regex:~\A/dev/input/(?:by-id|by-path)/[^/]+-event-kbd\z~'],
            'dispositivos.*.clase' => ['required', 'in:escaner,teclado'],
            'dispositivos.*.permitido' => ['required', 'boolean'],
        ]);
        $dispositivos = collect($datos['dispositivos']);
        Cache::store('file')->put(self::CACHE_KEY, $dispositivos->all(), 15);

        $aprobados = DB::table('tbl_lectores_linux as l')->join('tbl_dispositivos as d', 'd.id', '=', 'l.id_lector')
            ->where(['d.activo' => 1, 'd.tipo' => 'LECTOR_USB'])
            ->whereIn('l.huella', $dispositivos->filter(fn ($item) => $item['permitido'])->pluck('huella'))
            ->get(['l.huella', 'd.identificador']);

        return response()->json($aprobados);
    }

    public function detectar(): JsonResponse
    {
        $dispositivos = Cache::store('file')->get(self::CACHE_KEY);
        $asignados = DB::table('tbl_lectores_linux')->pluck('id_lector', 'huella');

        return response()->json([
            'agente_conectado' => $dispositivos !== null,
            'dispositivos' => collect($dispositivos ?? [])->map(fn ($item) => $item + ['id_lector' => $asignados[$item['huella']] ?? null]),
        ]);
    }

    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'nombre' => ['required', 'string', 'max:100'],
            'dedicado_confirmado' => ['required', 'accepted'],
        ]);
        $candidato = collect(Cache::store('file')->get(self::CACHE_KEY, []))->firstWhere('huella', $datos['huella']);
        abort_unless($candidato, 409, 'El candidato ya no está disponible.');

        $operador = $request->user()->id;
        $id = DB::transaction(function () use ($datos, $candidato, $operador) {
            $almacen = DB::table('tbl_almacenes')->where(['activo' => $candidato['permitido'], 'id_usuario' => $operador, 'nombre' => 'Tienda principal'])->lockForUpdate()->first();
            abort_unless($almacen, 409, 'Configura el almacén principal.');
            $vinculado = DB::table('tbl_lectores_linux')->where('huella', $datos['huella'])->value('id_lector');
            abort_if($vinculado, 409, 'Este dispositivo ya está vinculado. Usa su ficha para activarlo.');
            $id = DB::table('tbl_dispositivos')->insertGetId([
                'identificador' => 'usb-'.$datos['huella'], 'nombre' => $datos['nombre'],
                'tipo' => 'LECTOR_USB', 'id_almacen' => $almacen->id, 'activo' => $candidato['permitido'], 'id_usuario' => $operador,
            ]);
            DB::table('tbl_lectores_linux')->insert(['id_lector' => $id, 'huella' => $datos['huella']]);

            return $id;
        }, 3);

        return response()->json(['id' => $id], 201);
    }
}
