<?php

namespace App\Modules\Ventas\Http;

use App\Models\User;
use App\Modules\Facturacion\Application\BajaFiscalBeta;
use App\Modules\Facturacion\Application\ColaSunatBeta;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HistorialVentasController
{
    public function __invoke(Request $request): JsonResponse
    {
        $filtros = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d']]);
        $capturas = '(SELECT COUNT(*) FROM tbl_venta_individual i WHERE i.id_venta = v.id)';
        $lineas = Schema::hasTable('tbl_comprobante_detalles')
            ? "COALESCE((SELECT COUNT(*) FROM tbl_comprobante_ventas cv
                JOIN tbl_comprobante_detalles cd ON cd.id_comprobante = cv.id_comprobante
                WHERE cv.id_venta = v.id GROUP BY cv.id_comprobante), $capturas)"
            : $capturas;
        $ventas = DB::table('tbl_ventas as v')
            ->leftJoin('tbl_clientes as c', 'c.id', '=', 'v.id_cliente')
            ->join('tbl_estados_venta as e', 'e.id', '=', 'v.estado')
            ->join('tbl_estados_fiscales as ef', 'ef.id', '=', 'v.estado_fiscal')
            ->select('v.id', 'v.id_cierre', 'v.fecha_hora', 'v.total', 'c.nombre as cliente', 'e.descripcion as estado', 'ef.descripcion as estado_fiscal')
            ->selectRaw('CASE WHEN v.solicitud_directa_id IS NOT NULL AND v.estado = 1 THEN 1 ELSE 0 END AS directa_vigente')
            ->selectRaw("$lineas AS lineas")
            ->selectRaw(Schema::hasTable('tbl_comprobante_ventas')
                ? '(SELECT cv.id_comprobante FROM tbl_comprobante_ventas cv WHERE cv.id_venta = v.id) AS comprobante'
                : 'NULL AS comprobante')
            ->selectRaw('((SELECT COALESCE(SUM(p.importe), 0) FROM tbl_pagos p WHERE p.revertido = 0 AND p.id_venta = v.id)
                + (SELECT COALESCE(SUM(li.importe), 0) FROM tbl_venta_individual li
                    JOIN tbl_cobro_lineas cl ON cl.id_linea = li.id
                    WHERE li.id_venta = v.id AND EXISTS (
                        SELECT 1 FROM tbl_pagos p WHERE p.id_cobro = cl.id_cobro AND p.revertido = 0
                    ))) AS cobrado')
            ->selectRaw(Schema::hasTable('tbl_devoluciones')
                ? '(SELECT COALESCE(SUM(d.reembolso), 0) FROM tbl_devoluciones d
                    JOIN tbl_comprobante_ventas cv ON cv.id_comprobante = d.id_comprobante_original
                    WHERE cv.id_venta = v.id) AS reembolsado'
                : '0 AS reembolsado')
            ->selectRaw(Schema::hasTable('tbl_devoluciones')
                ? '(SELECT MIN(d.codigo_motivo) FROM tbl_devoluciones d
                    JOIN tbl_comprobante_ventas cv ON cv.id_comprobante = d.id_comprobante_original
                    WHERE cv.id_venta = v.id) AS motivo_nota'
                : 'NULL AS motivo_nota')
            ->selectRaw('CASE WHEN v.estado = 1 AND v.id_cierre IS NULL AND (v.solicitud_directa_id IS NOT NULL OR v.tipo_comprobante_solicitado = 3) THEN 1 ELSE 0 END AS enviable_beta')
            ->when(isset($filtros['fecha']), function ($query) use ($filtros) {
                $dia = Carbon::parse($filtros['fecha'], 'America/Lima')->startOfDay();
                $query->where('v.fecha_hora', '>=', $dia->toDateTimeString())
                    ->where('v.fecha_hora', '<', $dia->copy()->addDay()->toDateTimeString());
            })
            ->orderByDesc('v.id')->paginate(25);

        $comprobantes = $ventas->getCollection()->pluck('comprobante')->filter()->unique()->values();
        $folios = $comprobantes->isEmpty() ? collect() : DB::table('tbl_comprobantes as doc')
            ->join('tbl_series as s', 's.id', '=', 'doc.id_serie')
            ->whereIn('doc.id', $comprobantes)
            ->get(['doc.id', 's.serie', 'doc.correlativo'])
            ->mapWithKeys(fn ($doc) => [$doc->id => $doc->serie.'-'.$doc->correlativo]);
        $respuestasBeta = collect();
        if ($comprobantes->isNotEmpty() && Schema::hasTable('tbl_envios_sunat_beta')) {
            $ultimos = DB::table('tbl_envios_sunat_beta')->whereIn('id_comprobante', $comprobantes)
                ->selectRaw('MAX(id) AS id')->groupBy('id_comprobante');
            $respuestasBeta = DB::table('tbl_envios_sunat_beta as b')->joinSub($ultimos, 'u', 'u.id', '=', 'b.id')
                ->get(['b.id_comprobante', 'b.resultado', 'b.codigo', 'b.mensaje'])->keyBy('id_comprobante');
        }
        $beta = (int) $request->user()->rol === User::ADMINISTRADOR && EnviarComprobanteBeta::habilitado();
        $pruebas = $beta && $comprobantes->isNotEmpty()
            ? EnviarComprobanteBeta::comprobantesDePrueba($comprobantes->all()) : [];
        $porResumen = $beta ? ResumenDiarioBeta::resultados($comprobantes->all()) : collect();
        $bajas = $beta ? BajaFiscalBeta::estados($comprobantes->all()) : collect();
        $elegiblesBaja = $beta ? BajaFiscalBeta::elegibles($comprobantes->all()) : [];
        $produccion = app(\App\Modules\Facturacion\Application\ConfiguracionFiscal::class)->baseProduccion();
        $estados = $produccion && $comprobantes->isNotEmpty() ? ResumenDiarioBeta::consultaEmisiones()
            ->whereIn('rd.id_comprobante', $comprobantes)->orderBy('r.id')
            ->pluck('r.estado', 'rd.id_comprobante') : collect();
        $adminProduccion = $produccion && $request->user()->can('gestionar-configuracion-fiscal')
            && app(\App\Modules\Facturacion\Application\ConfiguracionFiscal::class)->activa();
        $individuales = $produccion && $comprobantes->isNotEmpty()
            ? DB::table(\App\Modules\Facturacion\Application\EnviarBoletaProduccion::TABLA)
                ->whereIn('id_comprobante', $comprobantes)->get(['id_comprobante', 'resultado', 'codigo', 'mensaje', 'hash_cdr'])
                ->keyBy('id_comprobante') : collect();
        $enCola = $beta ? ColaSunatBeta::ocupados($comprobantes->all()) : [];
        $ventas->through(function ($venta) use ($respuestasBeta, $porResumen, $pruebas, $beta, $folios, $bajas, $elegiblesBaja, $enCola, $produccion, $estados, $individuales, $adminProduccion) {
            if ($produccion && $venta->comprobante) {
                $venta->estado_fiscal = match ($estados->get($venta->comprobante)) {
                    'aceptado' => 'SUNAT aceptó el resumen',
                    'observado' => 'Aceptado con observaciones',
                    'rechazado' => 'Resumen rechazado',
                    'generado' => 'Resumen firmado, pendiente de envío',
                    'en_proceso' => 'Consultar ticket de SUNAT',
                    'incierto' => 'Envío por confirmar',
                    default => 'Boleta pendiente de envío',
                };
            }
            if ($produccion && $venta->comprobante) {
                $individual = $individuales->get($venta->comprobante);
                if ($individual) {
                    $venta->estado_fiscal = match ($individual->resultado) {
                        'aceptado' => 'Aceptada sin observaciones en el CDR',
                        'observado' => 'Aceptada con observaciones',
                        'rechazado' => 'Boleta rechazada',
                        default => 'Envío individual por confirmar',
                    };
                    if ($adminProduccion) {
                        $venta->individual = ['resultado' => $individual->resultado, 'codigo' => $individual->codigo,
                            'mensaje' => $individual->mensaje, 'cdr' => (bool) $individual->hash_cdr];
                    }
                }
                $venta->puede_enviar_individual = $adminProduccion && ! $individual
                    && ! $estados->has($venta->comprobante) && str_starts_with($folios->get($venta->comprobante) ?? '', 'B001-')
                    && substr($venta->fecha_hora, 0, 10) === now('America/Lima')->toDateString();
            }
            $resumen = $porResumen->get($venta->comprobante);
            $venta->baja_beta = $bajas->get($venta->comprobante);
            $venta->puede_baja_beta = in_array((int) $venta->comprobante, $elegiblesBaja, true);
            $bajaVigente = $venta->baja_beta && $venta->baja_beta->estado !== 'rechazado';
            $venta->folio = $folios->get($venta->comprobante);
            $venta->envio_por_cola = in_array((int) $venta->comprobante, $enCola, true);
            $venta->beta_producto_no_admitido = $beta && $venta->comprobante && $venta->enviable_beta
                && ! in_array((int) $venta->comprobante, $pruebas, true);
            if (! $beta || ! $venta->comprobante || $venta->beta_producto_no_admitido || $resumen || $bajaVigente || $venta->envio_por_cola) {
                $venta->enviable_beta = 0;
            }
            $respuesta = $resumen ?? $respuestasBeta->get($venta->comprobante);
            $venta->respuesta_beta = $respuesta ? [
                'resultado' => $respuesta->resultado,
                'fecha_resumen' => $resumen?->fecha_referencia,
                'codigo' => $respuesta->codigo,
                'mensaje' => $respuesta->mensaje,
            ] : null;

            return $venta;
        });

        return response()->json($ventas->toArray() + [
            'sunat_beta' => $beta,
        ]);
    }
}
