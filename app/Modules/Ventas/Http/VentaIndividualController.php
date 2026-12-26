<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Ventas\Application\AnularVentaIndividual;
use App\Modules\Ventas\Application\CambiarCantidad;
use App\Modules\Ventas\Application\CobrarLineas;
use App\Modules\Ventas\Application\CobrarSeleccion;
use App\Modules\Ventas\Application\ConfirmarCobroIndividual;
use App\Modules\Ventas\Application\RegistrarVentaIndividual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VentaIndividualController
{
    public function index(Request $request): JsonResponse
    {
        $fecha = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d']])['fecha'] ?? null;
        $hoy = ($fecha ? Carbon::parse($fecha, 'America/Lima') : now('America/Lima'))->startOfDay();
        $tieneComprobantes = Schema::hasTable('tbl_comprobante_ventas');
        $sinComprobante = $tieneComprobantes
            ? ' AND NOT EXISTS (SELECT 1 FROM tbl_comprobante_ventas cv WHERE cv.id_venta = v.id)'
            : '';
        $ventas = DB::table('tbl_venta_individual as i')
            ->leftJoin('tbl_ventas as v', 'i.id_venta', '=', 'v.id')
            ->leftJoin('tbl_cobro_lineas as cl_actual', 'cl_actual.id_linea', '=', 'i.id')
            ->leftJoin('tbl_pagos as pago_actual', 'pago_actual.id_cobro', '=', 'cl_actual.id_cobro')
            ->leftJoin('tbl_medios_pago as medio_actual', 'medio_actual.id', '=', 'pago_actual.medio')
            ->whereNull('v.solicitud_directa_id')
            ->where('i.fecha_hora', '>=', $hoy->toDateTimeString())
            ->where('i.fecha_hora', '<', $hoy->copy()->addDay()->toDateTimeString())
            ->orderByDesc('i.id')
            ->select('i.id', 'i.id_venta', 'i.descripcion_producto', 'i.nombre_presentacion', 'i.cantidad', 'i.importe', 'i.fecha_hora', 'i.anulada', 'i.afectacion', 'cl_actual.id_cobro')
            ->selectRaw($tieneComprobantes
                ? "(SELECT CONCAT(s.serie, '-', c.correlativo) FROM tbl_comprobante_ventas cv
                    JOIN tbl_comprobantes c ON c.id = cv.id_comprobante JOIN tbl_series s ON s.id = c.id_serie
                    WHERE cv.id_venta = i.id_venta) AS folio"
                : 'NULL AS folio')
            ->selectRaw('COALESCE(v.estado, IF(i.anulada, 2, 1)) AS estado')
            ->selectRaw('CASE WHEN EXISTS (SELECT 1 FROM tbl_cobro_lineas cl JOIN tbl_pagos cp ON cp.id_cobro=cl.id_cobro WHERE cl.id_linea=i.id AND cp.revertido=0) OR (v.total > 0 AND (SELECT COALESCE(SUM(p.importe), 0) FROM tbl_pagos p WHERE p.id_venta = v.id AND p.revertido = 0) >= v.total) THEN 1 ELSE 0 END AS cobrada')
            ->selectRaw('COALESCE(pago_actual.importe, i.importe) AS importe_anulacion')
            ->selectRaw('CASE WHEN cl_actual.id_cobro IS NULL THEN 1 ELSE
                (SELECT COUNT(*) FROM tbl_cobro_lineas l WHERE l.id_cobro = cl_actual.id_cobro) END AS lineas_anulacion')
            ->selectRaw("CASE WHEN i.id_venta IS NULL AND i.anulada = 0 AND (
                cl_actual.id_cobro IS NULL OR (
                    pago_actual.revertido = 0 AND medio_actual.codigo = 'EFECTIVO'
                    AND NOT EXISTS (
                        SELECT 1 FROM tbl_cobro_lineas l JOIN tbl_venta_individual fila ON fila.id = l.id_linea
                        WHERE l.id_cobro = cl_actual.id_cobro
                        AND (fila.id_venta IS NOT NULL OR fila.anulada = 1 OR fila.id_almacen <> i.id_almacen)
                    )
                    AND pago_actual.importe = (
                        SELECT SUM(fila.importe) FROM tbl_cobro_lineas l JOIN tbl_venta_individual fila ON fila.id = l.id_linea
                        WHERE l.id_cobro = cl_actual.id_cobro
                    )
                )
            ) THEN 1 WHEN v.estado = 1 AND v.id_cierre IS NULL AND i.anulada = 0 AND v.estado_fiscal <> 2"
                .$sinComprobante
                .' AND NOT EXISTS (SELECT 1 FROM tbl_cobro_ventas cv JOIN tbl_cobro_ventas otras ON cv.id_cobro = otras.id_cobro WHERE cv.id_venta = v.id AND otras.id_venta <> v.id)'
                .' AND (SELECT COUNT(*) FROM tbl_venta_individual l WHERE l.id_venta = v.id) = 1'
                .' AND (SELECT COUNT(*) FROM tbl_pagos p WHERE p.id_venta = v.id) = 1'
                .' AND EXISTS (SELECT 1 FROM tbl_pagos p JOIN tbl_medios_pago m ON m.id = p.medio'
                ." WHERE p.id_venta = v.id AND p.revertido = 0 AND p.importe = v.total AND m.codigo = 'EFECTIVO') THEN 1 ELSE 0 END AS anulable");

        if ($request->boolean('pendientes')) {
            abort_unless($hoy->isSameDay(now('America/Lima')), 422, 'Selecciona las ventas de hoy.');
            return response()->json($ventas->whereNull('i.id_venta')->whereNull('cl_actual.id_cobro')
                ->where('i.anulada', false)->select('i.id', 'i.importe')->get());
        }
        $ventas = $ventas->paginate(25);

        $esDiaActual = $hoy->toDateString() === now('America/Lima')->toDateString();
        $ventas->through(function ($venta) use ($esDiaActual) {
            $venta->estado = (int) $venta->estado;
            $venta->cobrada = (int) $venta->cobrada;
            $venta->anulada = (int) $venta->anulada;
            $venta->anulable = (int) $venta->anulable;
            $venta->seleccionable = $esDiaActual && $venta->estado === 1 && ! $venta->anulada && ! $venta->cobrada;

            return $venta;
        });

        // El adaptador conserva el sonido de respaldo si la caja local está cerrada.
        $local = in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);
        $cache = Cache::store('file');
        if ($esDiaActual && $local && $request->header('X-Caja-Visible') === '1') {
            $cache->put('ventas-individuales-audio-local', true, 3);
        }

        $aviso = $esDiaActual ? $cache->get('lectores-aviso-desconocido') : null;

        return response()->json($ventas->toArray() + [
            'hoy' => $esDiaActual,
            'aviso_usb' => $aviso['id'] ?? null,
            'audio_aviso_usb' => $local && ($aviso['audio_navegador'] ?? false),
        ]);
    }

    public function store(Request $request, RegistrarVentaIndividual $registrar): JsonResponse
    {
        $data = $request->validate([
            'presentacion' => ['required', 'integer', 'min:1', 'max:16777215'],
            'cantidad' => ['required', 'string', 'regex:/\A\d{1,6}(?:\.\d{1,3})?\z/', 'numeric', 'gt:0'],
            'solicitud_id' => ['required', 'uuid:4'],
            'solicita_comprobante' => ['nullable', 'boolean'],
            'lectura_usb' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($data['lectura_usb'])) {
            $lectura = DB::table('tbl_lecturas_usb')->whereNull('reserva')->find($data['lectura_usb']);
            $codigo = DB::table('tbl_presentaciones')->where('id', $data['presentacion'])->value('codigo_barras');
            abort_unless($lectura && $lectura->solicitud_id === strtolower($data['solicitud_id']) && $lectura->codigo === $codigo, 409, 'La lectura no corresponde a la presentación.');
        }

        $venta = $registrar->ejecutar($request->user(), $data);
        if (isset($data['lectura_usb'])) {
            DB::table('tbl_lecturas_usb')->where('id', $data['lectura_usb'])->whereNull('atendida_en')->update(['atendida_en' => now('America/Lima')]);
        }

        return response()->json($venta, $venta['repetida'] ? 200 : 201);
    }

    public function cantidad(Request $request, int $venta, CambiarCantidad $cambiar): JsonResponse
    {
        $reglas = ['required', 'string', 'regex:/\A\d{1,6}(?:\.\d{1,3})?\z/', 'numeric', 'gt:0'];
        $datos = $request->validate(['cantidad' => $reglas, 'anterior' => $reglas]);

        return response()->json($cambiar->ejecutar($venta, $request->user()->id, $datos['anterior'], $datos['cantidad']));
    }

    public function cobrarSeleccion(Request $request, CobrarSeleccion $cobrar, ConfirmarCobroIndividual $confirmar, CobrarLineas $cobrarLineas): JsonResponse
    {
        $datos = $request->validate([
            'total_confirmado' => ['sometimes', 'string', 'regex:/\A\d{1,8}\.\d{2}\z/'],
            'ventas' => ['required', 'array', 'min:1', 'max:100'],
            'ventas.*' => ['required', 'integer', 'min:1', 'max:4294967295', 'distinct'],
            'solicitud_id' => ['required', 'uuid:4'],
        ]);
        $resultado = $cobrar->ejecutar($datos['ventas'], $datos['solicitud_id'], $request->user()->id, $confirmar, $cobrarLineas, $datos['total_confirmado'] ?? null);

        return response()->json($resultado, $resultado['repetida'] ? 200 : 201);
    }

    public function cobrar(Request $request, int $venta, ConfirmarCobroIndividual $confirmar, CobrarLineas $cobrarLineas): JsonResponse
    {
        $request->validate(['efectivo_confirmado' => ['required', 'accepted']]);
        $linea = DB::table('tbl_venta_individual')->find($venta);
        abort_if(! $linea, 404);
        if ($linea->id_venta === null || DB::table('tbl_cobro_lineas')->where('id_linea', $venta)->exists()) {
            $resultado = $cobrarLineas->ejecutar([$venta], $linea->solicitud_id, $request->user()->id);
            $pago = ['importe' => $resultado['total']] + $resultado;
        } else {
            $pago = $confirmar->ejecutar($venta, $request->user()->id);
        }

        return response()->json($pago, $pago['repetida'] ? 200 : 201);
    }

    public function anular(Request $request, int $venta, AnularVentaIndividual $anular): JsonResponse
    {
        $datos = $request->validate([
            'reembolso_confirmado' => ['sometimes', 'accepted'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);
        $resultado = $anular->ejecutar($venta, $request->user()->id, $datos['motivo'], $request->boolean('reembolso_confirmado'));

        return response()->json($resultado);
    }
}
