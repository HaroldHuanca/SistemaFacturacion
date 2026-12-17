<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Ventas\Application\AnularVentaIndividual;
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
        $sinComprobante = Schema::hasTable('tbl_comprobante_ventas')
            ? ' AND NOT EXISTS (SELECT 1 FROM tbl_comprobante_ventas cv WHERE cv.id_venta = v.id)'
            : '';
        $ventas = DB::table('tbl_venta_individual as i')
            ->leftJoin('tbl_ventas as v', 'i.id_venta', '=', 'v.id')
            ->whereNull('v.solicitud_directa_id')
            ->where('i.fecha_hora', '>=', $hoy->toDateTimeString())
            ->where('i.fecha_hora', '<', $hoy->copy()->addDay()->toDateTimeString())
            ->orderByDesc('i.id')
            ->select('i.id', 'i.id_venta', 'i.descripcion_producto', 'i.nombre_presentacion', 'i.cantidad', 'i.importe', 'i.fecha_hora', 'i.anulada')
            ->selectRaw('COALESCE(v.estado, IF(i.anulada, 2, 1)) AS estado')
            ->selectRaw('CASE WHEN EXISTS (SELECT 1 FROM tbl_cobro_lineas cl JOIN tbl_pagos cp ON cp.id_cobro=cl.id_cobro WHERE cl.id_linea=i.id AND cp.revertido=0) OR (v.total > 0 AND (SELECT COALESCE(SUM(p.importe), 0) FROM tbl_pagos p WHERE p.id_venta = v.id AND p.revertido = 0) >= v.total) THEN 1 ELSE 0 END AS cobrada')
            ->selectRaw("CASE WHEN i.id_venta IS NULL AND i.anulada = 0 AND EXISTS (
                SELECT 1 FROM tbl_cobro_lineas c JOIN tbl_pagos p ON p.id_cobro=c.id_cobro
                JOIN tbl_medios_pago m ON m.id=p.medio
                WHERE c.id_linea=i.id AND p.revertido=0 AND p.importe=i.importe AND m.codigo='EFECTIVO'
                AND (SELECT COUNT(*) FROM tbl_cobro_lineas l WHERE l.id_cobro=c.id_cobro)=1
            ) THEN 1 WHEN v.estado = 1 AND i.anulada = 0 AND v.estado_fiscal <> 2"
                .$sinComprobante
                .' AND NOT EXISTS (SELECT 1 FROM tbl_cobro_ventas cv JOIN tbl_cobro_ventas otras ON cv.id_cobro = otras.id_cobro WHERE cv.id_venta = v.id AND otras.id_venta <> v.id)'
                .' AND (SELECT COUNT(*) FROM tbl_venta_individual l WHERE l.id_venta = v.id) = 1'
                .' AND (SELECT COUNT(*) FROM tbl_pagos p WHERE p.id_venta = v.id) = 1'
                .' AND EXISTS (SELECT 1 FROM tbl_pagos p JOIN tbl_medios_pago m ON m.id = p.medio'
                ." WHERE p.id_venta = v.id AND p.revertido = 0 AND p.importe = v.total AND m.codigo = 'EFECTIVO') THEN 1 ELSE 0 END AS anulable")
            ->paginate(25);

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
        if ($esDiaActual && $request->header('X-Caja-Visible') === '1'
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)) {
            Cache::store('file')->put('ventas-individuales-audio-local', true, 3);
        }

        return response()->json($ventas->toArray() + [
            'aviso_usb' => $esDiaActual ? Cache::store('file')->get('lectores-aviso-desconocido') : null,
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

    public function cobrarSeleccion(Request $request, CobrarSeleccion $cobrar, ConfirmarCobroIndividual $confirmar, CobrarLineas $cobrarLineas): JsonResponse
    {
        $datos = $request->validate([
            'ventas' => ['required', 'array', 'min:1', 'max:100'],
            'ventas.*' => ['required', 'integer', 'min:1', 'max:4294967295', 'distinct'],
            'solicitud_id' => ['required', 'uuid:4'],
        ]);
        $resultado = $cobrar->ejecutar($datos['ventas'], $datos['solicitud_id'], $request->user()->id, $confirmar, $cobrarLineas);

        return response()->json($resultado, $resultado['repetida'] ? 200 : 201);
    }

    public function cobrar(Request $request, int $venta, ConfirmarCobroIndividual $confirmar, CobrarLineas $cobrarLineas): JsonResponse
    {
        $request->validate(['efectivo_confirmado' => ['required', 'accepted']]);
        $linea = DB::table('tbl_venta_individual')->find($venta);
        abort_if(! $linea, 404);
        if ($linea->id_venta === null || DB::table('tbl_cobro_lineas')->where('id_linea', $venta)->exists()) {
            $resultado = $cobrarLineas->ejecutar([$venta], $linea->solicitud_id, $request->user()->id);
            $pago = ['id_pago' => $resultado['id_pago'], 'importe' => $resultado['total'], 'repetida' => $resultado['repetida']];
        } else {
            $pago = $confirmar->ejecutar($venta, $request->user()->id);
        }

        return response()->json($pago, $pago['repetida'] ? 200 : 201);
    }

    public function anular(Request $request, int $venta, AnularVentaIndividual $anular): JsonResponse
    {
        $datos = $request->validate([
            'reembolso_confirmado' => ['required', 'accepted'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);
        $resultado = $anular->ejecutar($venta, $request->user()->id, $datos['motivo']);

        return response()->json($resultado);
    }
}
