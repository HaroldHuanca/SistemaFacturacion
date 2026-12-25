<?php

namespace App\Modules\Lectores\Http;

use App\Models\User;
use App\Modules\Lectores\Application\VinculosLectores;
use App\Modules\Ventas\Application\RegistrarVentaIndividual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LectorController
{
    public function index(Request $request): JsonResponse
    {
        $candidatos = collect(Cache::store('file')->get(DispositivosLinuxController::CACHE_KEY, []));
        $vinculos = VinculosLectores::resolver($candidatos);
        $disponibles = $candidatos->filter(fn ($item) => VinculosLectores::capturable($item) && isset($vinculos[$item['huella']]))
            ->map(fn ($item) => $vinculos[$item['huella']]->id_lector)->flip();
        $lectores = DB::table('tbl_dispositivos as d')->where('d.tipo', 'LECTOR_USB')
            ->when($request->user()->cannot('gestionar-lectores'), fn ($query) => $query->where('d.activo', 1))
            ->orderBy('d.nombre')->get(['d.id', 'd.nombre', 'd.identificador', 'd.activo', 'd.id_usuario'])
            ->map(fn ($lector) => [
                'id' => (int) $lector->id, 'nombre' => $lector->nombre, 'identificador' => $lector->identificador,
                'activo' => (bool) $lector->activo,
                'operador_asignado' => $lector->id_usuario !== null, 'disponible' => (bool) $lector->activo
                    && $disponibles->has($lector->id),
            ]);

        return response()->json($lectores);
    }

    public function guardar(Request $request, ?int $lector = null): JsonResponse
    {
        $data = $request->validate([
            'identificador' => ['required', 'alpha_dash:ascii', 'max:128', Rule::unique('tbl_dispositivos')->ignore($lector)],
            'nombre' => ['required', 'string', 'max:100'],
            'activo' => ['required', 'boolean'],
            'asignarme' => ['sometimes', 'boolean'],
        ]);

        $asignarme = $data['asignarme'] ?? false;
        unset($data['asignarme']);
        if ($asignarme) {
            $data['id_usuario'] = $request->user()->id;
        }

        $id = DB::transaction(function () use ($data, $lector) {
            if ($lector) {
                $existente = $this->lector($lector, false);
                if ($data['identificador'] !== $existente->identificador
                    && DB::table('tbl_lectores_linux')->where('id_lector', $lector)->exists()) {
                    abort(409, 'El identificador de un lector vinculado no puede cambiar.');
                }
                if ($data['activo'] && ! $existente->activo) {
                    $equipo = $this->equipoDetectado($lector);
                    abort_if(($equipo['puerto_dedicado'] ?? false) || ($equipo['autorizado_linux'] ?? false), 409, 'Activa el equipo mediante Probar lector.');
                }
                DB::table('tbl_dispositivos')->where('id', $lector)->update($data);
                if (! $data['activo']) {
                    DB::table('tbl_lector_rutas')->where('id_lector', $lector)->delete();
                }

                return $lector;
            }
            $almacen = DB::table('tbl_almacenes')->where(['activo' => 1, 'nombre' => 'Tienda principal'])->value('id');
            abort_unless($almacen, 409, 'Configura el almacén principal.');

            return DB::table('tbl_dispositivos')->insertGetId($data + ['tipo' => 'LECTOR_USB', 'id_almacen' => $almacen]);
        }, 3);

        return response()->json(['id' => $id], $lector ? 200 : 201);
    }

    public function reservar(Request $request, int $lector): JsonResponse
    {
        $data = $request->validate(['modulo' => ['required', 'in:VENTAS,PRODUCTOS,COMPRAS,INVENTARIO']]);
        if ($data['modulo'] === 'COMPRAS') {
            abort_unless($request->user()->can('gestionar-compras'), 403);
        }

        $token = DB::transaction(function () use ($request, $lector, $data) {
            $this->lector($lector);
            $huella = DB::table('tbl_lectores_linux')->where('id_lector', $lector)->value('huella');
            if ($huella) {
                $detectado = $this->equipoDetectado($lector);
                abort_unless($detectado && VinculosLectores::capturable($detectado), 409, 'El lector no está disponible para el adaptador.');
            }
            $ruta = DB::table('tbl_lector_rutas')->where('id_lector', $lector)->first();
            $ahora = now('America/Lima');
            abort_if($ruta && $ruta->vence_en > $ahora->format('Y-m-d H:i:s.u'), 409, 'El lector está reservado en otra pantalla.');
            $destino = DB::table('tbl_dispositivos')->where(['identificador' => 'web-caja-principal', 'activo' => 1])->value('id');
            abort_unless($destino, 409, 'Habilita la caja web principal.');
            $token = (string) Str::uuid();
            DB::table('tbl_lector_rutas')->updateOrInsert(['id_lector' => $lector], [
                'id_dispositivo_destino' => $destino, 'id_usuario' => $request->user()->id, 'modulo' => $data['modulo'],
                'token_reserva' => $token, 'vence_en' => $ahora->addSeconds(45)->format('Y-m-d H:i:s.u'),
            ]);

            return $token;
        }, 3);

        return response()->json(['token' => $token], 201);
    }

    public function liberar(Request $request, int $lector): JsonResponse
    {
        $datos = $request->validate(['token' => ['required', 'uuid']]);
        DB::transaction(function () use ($request, $lector, $datos) {
            $this->lector($lector, false);
            DB::table('tbl_lector_rutas')->where([
                'id_lector' => $lector, 'token_reserva' => $datos['token'], 'id_usuario' => $request->user()->id,
            ])->delete();
        }, 3);

        return response()->json(['liberado' => true]);
    }

    public function lecturas(Request $request, int $lector): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'atendida' => ['nullable', 'integer', 'min:1'],
        ]);
        $lectura = DB::transaction(function () use ($request, $lector, $data) {
            $this->lector($lector);
            $ruta = DB::table('tbl_lector_rutas')->where([
                'id_lector' => $lector, 'token_reserva' => $data['token'], 'id_usuario' => $request->user()->id,
            ]);
            $ahora = now('America/Lima');
            abort_unless($ruta->where('vence_en', '>', $ahora->format('Y-m-d H:i:s.u'))->update([
                'vence_en' => $ahora->copy()->addSeconds(45)->format('Y-m-d H:i:s.u'),
            ]), 409, 'La reserva ya venció.');
            $pendientes = DB::table('tbl_lecturas_usb')->where(['id_lector' => $lector, 'reserva' => $data['token']])->whereNull('atendida_en');
            if (isset($data['atendida'])) {
                (clone $pendientes)->where('id', $data['atendida'])->update(['atendida_en' => $ahora]);
            }

            return $pendientes->orderBy('id')->first(['id', 'codigo']);
        }, 3);

        return response()->json(['lectura' => $lectura]);
    }

    public function pendientes(): JsonResponse
    {
        $lecturas = DB::table('tbl_lecturas_usb as l')->join('tbl_dispositivos as d', 'd.id', '=', 'l.id_lector')
            ->whereNull('l.reserva')->whereNull('l.atendida_en')
            ->orderBy('l.id')->limit(25)
            ->get(['l.id', 'l.codigo', 'l.solicitud_id', 'd.nombre as lector']);

        return response()->json($lecturas);
    }

    public function capturar(Request $request, RegistrarVentaIndividual $registrar): JsonResponse
    {
        $token = config('lectores.token_local');
        abort_unless(in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && is_string($token) && strlen($token) >= 32 && hash_equals($token, (string) $request->bearerToken()), 403);

        $data = $request->validate([
            'lector' => ['required', 'alpha_dash:ascii', 'max:128'],
            'codigo' => ['required', 'string', 'max:64', 'regex:/\A[\x20-\x7E]+\z/'],
            'solicitud_id' => ['required', 'uuid:4'],
        ]);

        if (str_starts_with($data['lector'], 'prueba-')) {
            $prueba = substr($data['lector'], 7);
            $cache = Cache::store('file');
            abort_unless(Str::isUuid($prueba) && $cache->has('lector-prueba:'.$prueba), 404, 'La prueba del lector venció.');
            $cache->add('lector-prueba-codigo:'.$prueba, $data['codigo'], 45);

            return response()->json(['recibida' => true], 202);
        }

        [$lector, $lectura] = DB::transaction(function () use ($data) {
            $lector = DB::table('tbl_dispositivos')->where(['identificador' => $data['lector'], 'tipo' => 'LECTOR_USB', 'activo' => 1])
                ->lockForUpdate()->first();
            abort_unless($lector, 404, 'Lector sin alta o inactivo.');
            $ruta = DB::table('tbl_lector_rutas')->where('id_lector', $lector->id)
                ->where('vence_en', '>', now('America/Lima')->format('Y-m-d H:i:s.u'))->value('token_reserva');
            DB::table('tbl_lecturas_usb')->upsert([
                'solicitud_id' => strtolower($data['solicitud_id']), 'id_lector' => $lector->id, 'codigo' => $data['codigo'], 'reserva' => $ruta,
            ], ['solicitud_id'], ['solicitud_id']);
            $lectura = DB::table('tbl_lecturas_usb')->where('solicitud_id', strtolower($data['solicitud_id']))->first();
            abort_unless((int) $lectura->id_lector === (int) $lector->id && $lectura->codigo === $data['codigo'], 409,
                'El identificador de lectura ya se usó con otros datos.');

            return [$lector, $lectura];
        }, 3);

        if ($lectura->reserva !== null || $lectura->atendida_en !== null) {
            return response()->json(['recibida' => true], 202);
        }

        // El procedimiento de venta administra su propia transacción y usa el UUID de la lectura.
        $venta = DB::table('tbl_venta_individual as v')->join('tbl_dispositivos as d', 'd.id', '=', 'v.id_dispositivo')
            ->where('d.identificador', RegistrarVentaIndividual::TERMINAL)
            ->where('v.solicitud_id', $lectura->solicitud_id)->value('v.id');
        $presentacion = DB::table('tbl_presentaciones as p')->join('tbl_productos as producto', 'producto.id', '=', 'p.id_producto')
            ->where('p.codigo_barras', $lectura->codigo)->where('p.activo', 1)->where('producto.activo', 1)->value('p.id');

        if ($venta === null && $presentacion !== null) {
            $usuarios = User::query()->where('activo', true);
            if ($lector->id_usuario === null) {
                $candidatos = $usuarios->limit(2)->get();
                $operador = $candidatos->count() === 1 ? $candidatos->first() : null;
            } else {
                $operador = $usuarios->find($lector->id_usuario);
            }
            abort_unless($operador, 409, 'Asigna un operador activo al lector en Lectores USB.');
            $venta = $registrar->ejecutar($operador, [
                'presentacion' => $presentacion, 'cantidad' => '1', 'solicitud_id' => $lectura->solicitud_id,
            ])['id'];
        }

        DB::table('tbl_lecturas_usb')->where('id', $lectura->id)->whereNull('atendida_en')
            ->update(['atendida_en' => now('America/Lima')]);

        $audioLocal = false;
        if ($venta === null) {
            $cache = Cache::store('file');
            $audioLocal = $cache->has('ventas-individuales-audio-local');
            $cache->put('lectores-aviso-desconocido', [
                'id' => (int) $lectura->id, 'audio_navegador' => $audioLocal,
            ], 12);
        }

        return response()->json(['recibida' => true, 'venta_individual' => $venta, 'audio_navegador' => $audioLocal,
            'resultado' => $venta === null ? 'codigo_no_encontrado' : 'registrada'], 202);
    }

    private function equipoDetectado(int $id): ?array
    {
        $candidatos = collect(Cache::store('file')->get(DispositivosLinuxController::CACHE_KEY, []));
        $vinculos = VinculosLectores::resolver($candidatos);

        return $candidatos->first(fn ($item) => (int) ($vinculos[$item['huella']]->id_lector ?? 0) === $id);
    }

    private function lector(int $id, bool $activo = true): object
    {
        $lector = DB::table('tbl_dispositivos')->where('tipo', 'LECTOR_USB')
            ->when($activo, fn ($query) => $query->where('activo', 1))->lockForUpdate()->find($id);
        abort_unless($lector, 404, 'Lector no disponible.');

        return $lector;
    }
}
