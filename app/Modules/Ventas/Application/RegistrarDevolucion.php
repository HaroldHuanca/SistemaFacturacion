<?php

namespace App\Modules\Ventas\Application;

use App\Modules\Facturacion\Application\ArchivosComprobante;
use App\Modules\Facturacion\Application\BajaFiscalBeta;
use App\Modules\Facturacion\Application\ColaSunatBeta;
use App\Modules\Facturacion\Application\ConfiguracionFiscal;
use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Application\ImprimirComprobanteLocal;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use App\Modules\Facturacion\Application\RutasComprobante;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class RegistrarDevolucion
{
    public function __construct(private ImprimirComprobanteLocal $lectura, private ArchivosComprobante $archivos) {}

    public function consultar(int $id): array
    {
        $original = $this->original($id);
        $lineas = $this->lineas($id);
        $notas = DB::table('tbl_devoluciones as d')->join('tbl_comprobantes as c', 'c.id', '=', 'd.id_nota')
            ->join('tbl_series as s', 's.id', '=', 'c.id_serie')->where('d.id_comprobante_original', $id)
            ->orderByDesc('d.id')->get(['d.id_nota', 'd.reembolso', 'd.fecha_hora', 'd.codigo_motivo', 's.serie', 'c.correlativo']);

        $beta = EnviarComprobanteBeta::habilitado();
        $enviable = $beta && EnviarComprobanteBeta::comprobantesDePrueba([$id])
            && EnviarComprobanteBeta::aceptado($id);
        if ($beta && $notas->isNotEmpty()) {
            $ultimos = DB::table('tbl_envios_sunat_beta')->whereIn('id_comprobante', $notas->pluck('id_nota'))
                ->selectRaw('MAX(id) as id')->groupBy('id_comprobante');
            $respuestas = DB::table('tbl_envios_sunat_beta')->whereIn('id', $ultimos)
                ->get(['id_comprobante', 'resultado', 'codigo', 'mensaje', 'ruta_cdr'])->keyBy('id_comprobante');
            $porResumen = ResumenDiarioBeta::resultados($notas->pluck('id_nota')->all());
            foreach ($notas as $nota) {
                $resumen = $porResumen->get($nota->id_nota);
                $respuesta = $resumen ?? $respuestas->get($nota->id_nota);
                $nota->beta = $respuesta ? [
                    'resultado' => $respuesta->resultado, 'codigo' => $respuesta->codigo,
                    'mensaje' => $respuesta->mensaje, 'cdr' => $resumen ? (bool) $resumen->hash_cdr : (bool) $respuesta->ruta_cdr,
                    'resumen' => $resumen?->resumen,
                ] : null;
            }
        }

        $bajas = $beta ? BajaFiscalBeta::estados($notas->pluck('id_nota')->all()) : collect();
        $elegiblesBaja = $beta ? BajaFiscalBeta::elegibles($notas->pluck('id_nota')->all()) : [];
        $enCola = $beta ? ColaSunatBeta::ocupados($notas->pluck('id_nota')->all()) : [];
        foreach ($notas as $nota) {
            $nota->envio_por_cola = in_array((int) $nota->id_nota, $enCola, true);
            $nota->baja_beta = $bajas->get($nota->id_nota);
            $nota->puede_baja_beta = in_array((int) $nota->id_nota, $elegiblesBaja, true);
        }

        return [
            'enviable_beta' => $enviable,
            'original' => $original->serie.'-'.$original->correlativo,
            'aceptado' => $this->aceptado($original) && ! BajaFiscalBeta::vigente($id),
            'lineas' => $lineas->map(fn ($fila) => [
                'id' => $fila->id, 'descripcion' => $fila->descripcion, 'cantidad' => $fila->cantidad,
                'disponible' => (string) BigDecimal::of($fila->cantidad)->minus($fila->devuelta),
                'importe_disponible' => (string) BigDecimal::of($fila->importe)->minus($fila->reembolsado),
                'unidad' => $fila->codigo_unidad,
                'factor' => $fila->factor_conversion, 'fraccionable' => (bool) $fila->fraccionable,
                'importe_original' => $fila->importe,
            ])->values(),
            'notas' => $notas,
        ];
    }

    public function ejecutar(int $id, int $actor, array $datos): array
    {
        $huella = hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($id, $actor, $datos, $huella) {
            $original = $this->original($id, true);
            $previa = DB::table('tbl_devoluciones')->where('solicitud_id', $datos['solicitud_id'])->first();
            if ($previa) {
                abort_unless((int) $previa->id_usuario === $actor && (int) $previa->id_comprobante_original === $id
                    && $previa->huella === $huella, 409, 'La solicitud ya se usó con otros datos.');

                return ['nota' => (int) $previa->id_nota, 'reembolso' => $previa->reembolso, 'repetida' => true];
            }
            abort_if(BajaFiscalBeta::vigente($id), 409, 'El comprobante tiene una baja fiscal registrada.');
            abort_unless($this->aceptado($original), 409, 'La boleta o factura necesita una aceptación fiscal confirmada.');
            $pago = $this->pago($original);
            $lineas = $this->lineas($id);
            $solicitadas = collect($datos['lineas'])->keyBy('id');
            $disponibles = $lineas->filter(fn ($fila) => BigDecimal::of($fila->cantidad)->isGreaterThan($fila->devuelta));
            abort_unless($solicitadas->isNotEmpty() && $solicitadas->keys()->diff($disponibles->keys())->isEmpty(), 422,
                'Selecciona líneas con cantidad disponible.');

            $detalles = [];
            $total = BigDecimal::of('0.00');
            $igv = BigDecimal::of('0.00');
            $bases = array_fill_keys(['10', '20', '30'], BigDecimal::of('0.00'));
            $completa = $solicitadas->count() === $lineas->count();
            foreach ($solicitadas->sortKeys() as $lineaId => $pedido) {
                $fila = $disponibles->get($lineaId);
                $cantidad = BigDecimal::of($pedido['cantidad']);
                abort_if($fila->factor_conversion === null || $fila->fraccionable === null, 409, 'Revisa la unidad y presentación originales.');
                $base = $cantidad->multipliedBy($fila->factor_conversion);
                $escala = $fila->fraccionable ? 3 : 0;
                abort_unless($base->isPositive() && $base->isEqualTo($base->toScale($escala, RoundingMode::Down)),
                    422, 'La cantidad devuelta es incompatible con la unidad base de '.$fila->descripcion.'.');
                $originalCantidad = BigDecimal::of($fila->cantidad);
                $acumulado = $cantidad->plus($fila->devuelta);
                abort_if($acumulado->isGreaterThan($originalCantidad), 422, 'La cantidad supera el saldo de '.$fila->descripcion.'.');
                $completa = $completa && $cantidad->isEqualTo($originalCantidad);
                $importeOriginal = BigDecimal::of($fila->importe);
                $importeAcumulado = $importeOriginal->multipliedBy($acumulado)
                    ->dividedBy($originalCantidad, 2, RoundingMode::HalfUp);
                $igvAcumulado = $importeOriginal->isZero() ? BigDecimal::of('0.00')
                    : BigDecimal::of($fila->igv)->multipliedBy($importeAcumulado)
                        ->dividedBy($importeOriginal, 2, RoundingMode::HalfUp);
                $importe = $importeAcumulado->minus($fila->reembolsado);
                $igvLinea = $igvAcumulado->minus($fila->igv_devuelto);
                $baseLinea = $importe->minus($igvLinea);
                $total = $total->plus($importe);
                $igv = $igv->plus($igvLinea);
                $bases[$fila->codigo_afectacion_sunat] = $bases[$fila->codigo_afectacion_sunat]->plus($baseLinea);
                $detalles[$lineaId] = [
                    'id_venta_individual' => $fila->id_venta_individual, 'descripcion' => $fila->descripcion,
                    'codigo_unidad' => $fila->codigo_unidad, 'cantidad' => (string) $cantidad,
                    'valor_unitario' => (string) $baseLinea->dividedBy($cantidad, 6, RoundingMode::HalfUp),
                    'precio_unitario' => $fila->precio_unitario, 'codigo_afectacion_sunat' => $fila->codigo_afectacion_sunat,
                    'base_imponible' => (string) $baseLinea, 'igv' => (string) $igvLinea, 'importe' => (string) $importe,
                ];
            }
            abort_if($datos['total'] && ! $completa, 422, 'La devolución total debe incluir todas las cantidades originales.');
            abort_unless($total->isPositive() && $total->isEqualTo($datos['importe_confirmado']), 422,
                'Confirma el importe exacto del reembolso (S/ '.$total.').');
            $pagadoDevuelto = DB::table('tbl_devoluciones')->where('id_pago', $pago->id)->sum('reembolso');
            abort_if($total->plus($pagadoDevuelto)->isGreaterThan($pago->importe), 409, 'El importe supera el saldo del pago original.');

            app(ConfiguracionFiscal::class)->comprobarEmisionPermitida();
            $fecha = now('America/Lima');
            $anular = $datos['anulacion'] ?? false;
            abort_if($anular && (! $datos['total'] || ! $completa), 422, 'La anulación exige la operación íntegra.');
            $codigo = $anular ? '01' : ($completa ? '06' : '07');
            $nota = $this->guardarNota($original, $fecha, $codigo, $datos['motivo'], $total, $igv, $bases, $detalles);
            $devolucion = DB::table('tbl_devoluciones')->insertGetId([
                'solicitud_id' => $datos['solicitud_id'], 'huella' => $huella, 'id_comprobante_original' => $id,
                'id_nota' => $nota, 'id_pago' => $pago->id, 'id_usuario' => $actor, 'reembolso' => (string) $total,
                'codigo_motivo' => $codigo, 'motivo' => $datos['motivo'], 'fecha_hora' => $fecha,
            ]);
            foreach ($detalles as $lineaId => $detalle) {
                $movimiento = $solicitadas[$lineaId]['reponer']
                    ? $this->reponer($lineas[$lineaId], $detalle['cantidad'], $actor, $devolucion)
                    : null;
                DB::table('tbl_devolucion_detalles')->insert([
                    'id_devolucion' => $devolucion, 'id_detalle_original' => $lineaId, 'id_movimiento' => $movimiento,
                    'cantidad' => $detalle['cantidad'], 'base_imponible' => $detalle['base_imponible'],
                    'igv' => $detalle['igv'], 'importe' => $detalle['importe'],
                ]);
            }

            app(ColaSunatBeta::class)->encolar($nota, $actor);

            return ['nota' => $nota, 'reembolso' => (string) $total, 'repetida' => false];
        }, 3);
    }

    private function original(int $id, bool $bloquear = false): object
    {
        abort_unless(Schema::hasTable('tbl_devoluciones'), 409, 'Aplica la migración de devoluciones.');
        $doc = DB::table('tbl_comprobantes as c')->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->join('tbl_comprobante_ventas as cv', 'cv.id_comprobante', '=', 'c.id')
            ->join('tbl_ventas as v', 'v.id', '=', 'cv.id_venta')
            ->where('c.id', $id)->whereIn('c.tipo', [1, 3])->where('v.estado', 1)
            ->when($bloquear, fn ($query) => $query->lockForUpdate())
            ->first(['c.*', 's.serie', 'v.id as id_venta']);
        abort_unless($doc, 404, 'Boleta o factura de venta vigente no disponible.');

        return $doc;
    }

    private function aceptado(object $doc): bool
    {
        return in_array((int) $doc->estado, [4, 5], true)
            || (EnviarComprobanteBeta::habilitado() && EnviarComprobanteBeta::aceptado((int) $doc->id));
    }

    private function lineas(int $id): Collection
    {
        $devueltas = DB::table('tbl_devolucion_detalles')->groupBy('id_detalle_original')
            ->selectRaw('id_detalle_original, SUM(cantidad) cantidad, SUM(igv) igv, SUM(importe) importe');

        return DB::table('tbl_comprobante_detalles as d')->leftJoinSub($devueltas, 'r', 'r.id_detalle_original', '=', 'd.id')
            ->leftJoin('tbl_venta_individual as i', 'i.id', '=', 'd.id_venta_individual')
            ->leftJoin('tbl_productos as p', 'p.id', '=', 'i.id_producto')
            ->leftJoin('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
            ->where('d.id_comprobante', $id)->orderBy('d.id')->select('d.*', 'i.factor_conversion', 'u.fraccionable')
            ->selectRaw('COALESCE(r.cantidad,0) devuelta, COALESCE(r.igv,0) igv_devuelto, COALESCE(r.importe,0) reembolsado')
            ->get()->keyBy('id');
    }

    private function pago(object $doc): object
    {
        $grupos = DB::table('tbl_cobro_lineas as cl')->join('tbl_venta_individual as i', 'i.id', '=', 'cl.id_linea')
            ->where('i.id_venta', $doc->id_venta)->select('cl.id_cobro');
        $pagos = DB::table('tbl_pagos as p')->join('tbl_medios_pago as m', 'm.id', '=', 'p.medio')
            ->where('p.revertido', false)->where(fn ($q) => $q->where('p.id_venta', $doc->id_venta)->orWhereIn('p.id_cobro', $grupos))
            ->lockForUpdate()->get(['p.*', 'm.codigo']);
        $pago = $pagos->first();
        abort_unless($pagos->count() === 1 && $pago->codigo === 'EFECTIVO'
            && BigDecimal::of($pago->importe)->isGreaterThanOrEqualTo($doc->total), 409, 'El cobro en efectivo original requiere revisión.');

        return $pago;
    }

    private function guardarNota(object $original, DateTimeInterface $fecha, string $codigo, string $motivo, BigDecimal $total, BigDecimal $igv, array $bases, array $detalles): int
    {
        $ruta = $original->ruta_xml;
        abort_unless(RutasComprobante::archivoValido($ruta, 'xml'), 409, 'El comprobante original no tiene XML local.');
        $xml = Storage::disk('comprobantes')->get($ruta);
        abort_unless(is_string($xml) && hash_equals($original->hash_xml, hash('sha256', $xml, true)), 409,
            'Revisa la integridad del XML original.');
        [$referencia] = $this->lectura->leer($xml);

        $prefijo = (int) $original->tipo === 1 ? 'F' : 'B';
        $serie = DB::table('tbl_series')->where('id_empresa', $original->id_empresa)->where('tipo', 7)
            ->where('activo', true)->where('serie', 'like', $prefijo.'%')->orderBy('id')->lockForUpdate()->get();
        abort_unless($serie->count() === 1 && preg_match('/\A[BF][A-Z0-9]{3}\z/', $serie->first()->serie), 409,
            'Configura una única serie activa de nota de crédito para este tipo de documento y emisor.');
        $serie = $serie->first();
        $numero = max((int) $serie->contador, (int) DB::table('tbl_comprobantes')->where('id_serie', $serie->id)->max('correlativo')) + 1;
        abort_if($numero > 99999999, 409, 'La serie de notas agotó sus correlativos.');
        $documento = array_replace($referencia, [
            'tipo' => 7, 'serie' => $serie->serie, 'correlativo' => $numero, 'fecha' => $fecha,
            'tipo_original' => sprintf('%02d', $original->tipo), 'folio_original' => $original->serie.'-'.$original->correlativo,
            'codigo_motivo' => $codigo, 'motivo' => $motivo, 'bases' => array_map('strval', $bases),
            'base' => (string) $total->minus($igv), 'igv' => (string) $igv, 'total' => (string) $total,
        ]);
        $archivos = $this->archivos->generar($documento, array_values($detalles));
        $nota = DB::table('tbl_comprobantes')->insertGetId([
            'id_empresa' => $original->id_empresa, 'id_serie' => $serie->id, 'tipo' => 7,
            'correlativo' => $numero, 'id_cliente' => $original->id_cliente,
            'receptor_documento' => $original->receptor_documento, 'receptor_nombre' => $original->receptor_nombre,
            'fecha_emision' => $fecha, 'total' => (string) $total, 'total_igv' => (string) $igv,
            'id_comprobante_referencia' => $original->id,
        ] + $archivos);
        DB::table('tbl_comprobante_detalles')->insert(array_map(fn ($detalle) => ['id_comprobante' => $nota] + $detalle, array_values($detalles)));
        DB::table('tbl_series')->where('id', $serie->id)->update(['contador' => $numero]);

        return $nota;
    }

    private function reponer(object $detalle, string $cantidad, int $actor, int $devolucion): int
    {
        $linea = DB::table('tbl_venta_individual')->find($detalle->id_venta_individual);
        abort_unless($linea && ! $linea->anulada, 409, 'La línea de inventario original requiere revisión.');
        $clave = ['id_producto' => $linea->id_producto, 'id_almacen' => $linea->id_almacen];
        $saldo = DB::table('tbl_existencias')->where($clave)->lockForUpdate()->first();
        abort_unless($saldo, 409, 'No se encontró el saldo original del producto.');
        $base = BigDecimal::of($cantidad)->multipliedBy($linea->factor_conversion);
        abort_unless($base->isEqualTo($base->toScale(3, RoundingMode::Down)), 422, 'La cantidad devuelta excede la precisión de inventario.');
        $posterior = $base->plus($saldo->cantidad);
        abort_if($posterior->isGreaterThan('999999.999'), 409, 'La reposición excede el rango de inventario.');
        $ajuste = DB::table('tbl_tipos_movimiento')->where('codigo', 'AJUSTE')->sole()->id;
        $id = DB::table('tbl_movimientos_inventario')->insertGetId($clave + [
            'id_usuario' => $actor, 'tipo' => $ajuste, 'cantidad' => (string) $base,
            'stock_anterior' => $saldo->cantidad, 'stock_posterior' => (string) $posterior,
            'motivo' => 'Reposición por devolución #'.$devolucion,
        ]);
        DB::table('tbl_existencias')->where($clave)->update(['cantidad' => (string) $posterior]);

        return $id;
    }
}
