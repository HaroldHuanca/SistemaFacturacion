<?php

namespace App\Modules\Lectores\Http;

use App\Modules\Lectores\Application\VinculosLectores;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            'dispositivos.*' => ['required', 'array:huella,huellas_anteriores,nombre,ruta,clase,permitido,puerto_dedicado,accesible,puerto_usb,autorizado_linux'],
            'dispositivos.*.huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/', 'distinct'],
            'dispositivos.*.huellas_anteriores' => ['sometimes', 'array', 'list', 'max:16'],
            'dispositivos.*.huellas_anteriores.*' => ['string', 'regex:/\A[a-f0-9]{64}\z/'],
            'dispositivos.*.nombre' => ['required', 'string', 'max:120'],
            'dispositivos.*.ruta' => ['required', 'string', 'max:255', 'regex:~\A/dev/input/(?:by-id|by-path)/[^/]+-event-kbd\z~'],
            'dispositivos.*.clase' => ['required', 'in:escaner,teclado'],
            'dispositivos.*.permitido' => ['required', 'boolean'],
            'dispositivos.*.puerto_dedicado' => ['sometimes', 'boolean'],
            'dispositivos.*.autorizado_linux' => ['sometimes', 'boolean'],
            'resultados' => ['sometimes', 'array', 'max:64'],
            'resultados.*' => ['required', 'array:huella,token,estado'],
            'resultados.*.huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'resultados.*.token' => ['required', 'uuid'],
            'resultados.*.estado' => ['required', 'in:autorizado,cancelado,error,sin_asistente'],
            'dispositivos.*.accesible' => ['sometimes', 'boolean'],
            'dispositivos.*.puerto_usb' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $dispositivos = collect($datos['dispositivos']);
        $cache = Cache::store('file');
        $cache->put(self::CACHE_KEY, $dispositivos->all(), 15);
        foreach ($datos['resultados'] ?? [] as $resultado) {
            $clave = 'lector-autorizacion:'.$resultado['huella'];
            $solicitud = $cache->get($clave);
            if ($solicitud && $solicitud['token'] === $resultado['token']) {
                $cache->put($clave, $resultado, 30);
            }
        }

        $vinculos = VinculosLectores::resolver($dispositivos);
        $capturas = $dispositivos
            ->filter(fn ($item) => VinculosLectores::capturable($item) && ($vinculos[$item['huella']]->activo ?? false))
            ->mapWithKeys(fn ($item) => [$item['huella'] => [
                'huella' => $item['huella'], 'identificador' => $vinculos[$item['huella']]->identificador,
            ]]);
        $autorizaciones = [];
        foreach ($dispositivos as $candidato) {
            $solicitud = $cache->get('lector-autorizacion:'.$candidato['huella']);
            if (($solicitud['estado'] ?? null) === 'pendiente'
                && $cache->add('lector-autorizacion-atendida:'.$solicitud['token'], true, 120)) {
                $autorizaciones[] = ['huella' => $candidato['huella'], 'autorizacion' => $solicitud['token']];
            }
            if (! (($candidato['puerto_dedicado'] ?? false) || ($candidato['autorizado_linux'] ?? false)) || ! ($candidato['accesible'] ?? false)) {
                continue;
            }
            $prueba = Cache::store('file')->get('lector-prueba-huella:'.$candidato['huella']);
            if ($prueba && Cache::store('file')->has('lector-prueba:'.$prueba)) {
                $capturas->put($candidato['huella'], ['huella' => $candidato['huella'], 'identificador' => 'prueba-'.$prueba]);
            }
        }

        return response()->json($capturas->values()->concat($autorizaciones)->values());
    }

    public function detectar(): JsonResponse
    {
        $dispositivos = Cache::store('file')->get(self::CACHE_KEY);
        $asignados = VinculosLectores::resolver(collect($dispositivos));

        return response()->json([
            'agente_conectado' => $dispositivos !== null,
            'dispositivos' => collect($dispositivos ?? [])->map(fn ($item) => $item + [
                'id_lector' => $asignados[$item['huella']]->id_lector ?? null,
                'autorizacion' => Cache::store('file')->get('lector-autorizacion:'.$item['huella'])['estado'] ?? null,
                'lector_activo' => (bool) ($asignados[$item['huella']]->activo ?? false),
            ]),
        ]);
    }

    public function autorizar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'dedicado_confirmado' => ['required', 'accepted'],
        ]);
        $cache = Cache::store('file');
        $candidato = collect($cache->get(self::CACHE_KEY, []))->firstWhere('huella', $datos['huella']);
        abort_unless($candidato, 409, 'El dispositivo ya no está conectado.');
        $clave = 'lector-autorizacion:'.$datos['huella'];
        $token = (string) Str::uuid();
        abort_unless($cache->add($clave, ['token' => $token, 'estado' => 'pendiente'], 120),
            409, 'Ya hay una solicitud reciente para este dispositivo.');

        return response()->json(['estado' => 'pendiente'], 202);
    }

    public function probar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'dedicado_confirmado' => ['required', 'accepted'],
        ]);
        $cache = Cache::store('file');
        $candidato = collect($cache->get(self::CACHE_KEY, []))->firstWhere('huella', $datos['huella']);
        abort_unless((($candidato['puerto_dedicado'] ?? false) || ($candidato['autorizado_linux'] ?? false)) && ($candidato['accesible'] ?? false),
            409, 'Autoriza el dispositivo en Linux y comprueba que el adaptador puede abrirlo.');
        $vinculo = VinculosLectores::resolver(collect([$candidato]))->get($candidato['huella']);
        abort_if($vinculo?->activo, 409, 'Desactiva el lector antes de iniciar una prueba.');
        $token = (string) Str::uuid();
        $clave = 'lector-prueba-huella:'.$datos['huella'];
        abort_unless($cache->add($clave, $token, 45), 409, 'Ya hay una prueba en curso para este dispositivo.');
        $cache->put('lector-prueba:'.$token, ['huella' => $datos['huella'], 'usuario' => $request->user()->id], 45);

        return response()->json(['token' => $token], 201);
    }

    public function resultado(Request $request, string $token): JsonResponse
    {
        $cache = Cache::store('file');
        $prueba = $cache->get('lector-prueba:'.$token);
        abort_unless($prueba && $prueba['usuario'] === $request->user()->id, 404, 'La prueba terminó o ya venció.');

        return response()->json(['codigo' => $cache->get('lector-prueba-codigo:'.$token)]);
    }

    public function cancelarPrueba(Request $request, string $token): JsonResponse
    {
        $cache = Cache::store('file');
        $prueba = $cache->get('lector-prueba:'.$token);
        if ($prueba && $prueba['usuario'] === $request->user()->id) {
            $cache->forget('lector-prueba:'.$token);
            $cache->forget('lector-prueba-codigo:'.$token);
            $cache->forget('lector-prueba-huella:'.$prueba['huella']);
        }

        return response()->json(['cerrada' => true]);
    }

    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'huella' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'nombre' => ['required', 'string', 'max:100'],
            'prueba' => ['nullable', 'uuid'],
            'reemplaza' => ['nullable', 'integer', 'min:1'],
            'dedicado_confirmado' => ['required', 'accepted'],
        ]);
        $candidato = collect(Cache::store('file')->get(self::CACHE_KEY, []))->firstWhere('huella', $datos['huella']);
        abort_unless($candidato, 409, 'El candidato ya no está disponible.');

        $operador = $request->user()->id;
        $token = $datos['prueba'] ?? null;
        $cache = Cache::store('file');
        if (($candidato['puerto_dedicado'] ?? false) || ($candidato['autorizado_linux'] ?? false) || isset($datos['reemplaza'])) {
            $prueba = $token ? $cache->get('lector-prueba:'.$token) : null;
            abort_unless(($candidato['accesible'] ?? false) && $prueba && $prueba['usuario'] === $operador
                && $prueba['huella'] === $datos['huella'] && $cache->has('lector-prueba-codigo:'.$token),
                409, 'Completa primero una lectura de prueba del dispositivo.');
        }
        $id = DB::transaction(function () use ($datos, $candidato, $operador) {
            $almacen = DB::table('tbl_almacenes')->where(['activo' => true, 'nombre' => 'Tienda principal'])->lockForUpdate()->first();
            abort_unless($almacen, 409, 'Configura el almacén principal.');
            $vinculado = VinculosLectores::resolver(collect([$candidato]))->get($datos['huella'])?->id_lector;
            $idAlmacen = $almacen->id;
            if (isset($datos['reemplaza'])) {
                $anterior = DB::table('tbl_dispositivos')->where('tipo', 'LECTOR_USB')->lockForUpdate()->find($datos['reemplaza']);
                abort_unless($anterior && (int) $anterior->id !== (int) $vinculado, 409, 'Selecciona otro lector para reemplazar.');
                $idAlmacen = $anterior->id_almacen;
                $operador = $anterior->id_usuario ?? $operador;
                DB::table('tbl_dispositivos')->where('id', $anterior->id)->update(['activo' => false]);
                DB::table('tbl_lector_rutas')->where('id_lector', $anterior->id)->delete();
            }
            if ($vinculado) {
                abort_unless(($candidato['puerto_dedicado'] ?? false) || ($candidato['autorizado_linux'] ?? false), 409, 'Este dispositivo ya está vinculado.');
                $cambios = isset($datos['reemplaza'])
                    ? ['activo' => true, 'id_usuario' => $operador, 'id_almacen' => $idAlmacen]
                    : ['activo' => true];
                DB::table('tbl_dispositivos')->where('id', $vinculado)->update($cambios);

                return $vinculado;
            }
            $id = DB::table('tbl_dispositivos')->insertGetId([
                'identificador' => 'usb-'.$datos['huella'], 'nombre' => $datos['nombre'],
                'tipo' => 'LECTOR_USB', 'id_almacen' => $idAlmacen, 'activo' => $candidato['permitido'], 'id_usuario' => $operador,
            ]);
            DB::table('tbl_lectores_linux')->insert(['id_lector' => $id, 'huella' => $datos['huella']]);

            return $id;
        }, 3);

        if ($token) {
            $cache->forget('lector-prueba:'.$token);
            $cache->forget('lector-prueba-codigo:'.$token);
            $cache->forget('lector-prueba-huella:'.$datos['huella']);
        }

        return response()->json(['id' => $id], 201);
    }
}
