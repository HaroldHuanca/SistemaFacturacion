<?php

namespace App\Modules\Facturacion\Application;

use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ResumenDiarioBeta
{
    public function __construct(
        private ArchivosComprobante $archivos,
        private XmlResumenDiario $xml,
        private ServicioSunatBeta $sunat,
        private XmlComunicacionBaja $xmlBaja,
    ) {}

    public function produccion(): bool
    {
        return $this->sunat instanceof \App\Modules\Facturacion\Infrastructure\ServicioSunatProduccion;
    }

    public static function habilitado(): bool
    {
        return EnviarComprobanteBeta::habilitado() && Schema::hasTable('tbl_resumenes_diarios');
    }

    public static function consultaVinculos(): Builder
    {
        return DB::table('tbl_resumen_detalles as rd')
            ->join('tbl_resumenes_diarios as r', 'r.id', '=', 'rd.id_resumen');
    }

    public static function consultaEmisiones(): Builder
    {
        return self::consultaVinculos()->whereNull('r.motivo_baja');
    }

    public static function reservado(int $id): bool
    {
        return Schema::hasTable('tbl_resumen_detalles') && self::consultaVinculos()
            ->where('rd.id_comprobante', $id)->where('r.estado', '<>', 'rechazado')->exists();
    }

    public static function aceptado(int $id): bool
    {
        return Schema::hasTable('tbl_resumen_detalles') && self::consultaEmisiones()
            ->where('rd.id_comprobante', $id)->whereIn('r.estado', ['aceptado', 'observado'])->exists();
    }

    public static function resultados(array $ids): Collection
    {
        if (! $ids || ! self::habilitado()) {
            return collect();
        }

        return self::consultaEmisiones()->whereIn('rd.id_comprobante', $ids)
            ->where('r.estado', '<>', 'rechazado')
            ->get(['rd.id_comprobante', 'r.id as resumen', 'r.estado as resultado', 'r.codigo', 'r.mensaje', 'r.hash_cdr', 'r.fecha_referencia'])
            ->keyBy('id_comprobante');
    }

    public function listar(string $fecha): LengthAwarePaginator
    {
        return DB::table('tbl_resumenes_diarios as r')->where('fecha_referencia', $fecha)->whereNull('motivo_baja')
            ->select('r.id', 'r.correlativo', 'r.fecha_referencia', 'r.fecha_generacion', 'r.estado', 'r.ticket', 'r.codigo', 'r.mensaje')
            ->selectRaw('(SELECT COUNT(*) FROM tbl_resumen_detalles rd WHERE rd.id_resumen = r.id) AS documentos')
            ->selectRaw('CASE WHEN hash_cdr IS NOT NULL THEN 1 ELSE 0 END AS cdr')
            ->latest('r.id')->paginate(25);
    }

    public function pendientes(string $fecha): int
    {
        return $this->documentos($fecha)->count();
    }

    public function generar(string $fecha, int $actor): int
    {
        $bloqueo = Cache::store('file')->lock('sunat-beta-documentos:'.DB::getDatabaseName(), 120);
        abort_unless($bloqueo->get(), 409, 'Ya hay un envío o una generación de resumen en curso.');

        try {
            return DB::transaction(function () use ($fecha, $actor) {
                $consulta = $this->documentos($fecha);
                $emisor = (clone $consulta)->orderBy('c.id_empresa')->value('c.id_empresa');
                abort_unless($emisor, 409, 'No hay boletas ni notas elegibles pendientes para esa fecha.');
                $empresa = DB::table('tbl_empresa')->where('activo', true)->lockForUpdate()->find($emisor);
                abort_unless($empresa && preg_match('/\A[0-9]{11}\z/', $empresa->ruc), 409, 'Revisa el emisor del resumen.');
                $documentos = $consulta->where('c.id_empresa', $emisor)->orderBy('c.id')->limit(500)
                    ->get(['c.*', 'so.serie as serie_original', 'original.correlativo as correlativo_original', 's.serie']);

                return $this->crearLote($empresa, $fecha, $actor, $documentos);
            });
        } finally {
            $bloqueo->release();
        }
    }

    public function generarBaja(int $comprobante, int $actor, string $motivo): int
    {
        $bloqueo = Cache::store('file')->lock('sunat-beta-documentos:'.DB::getDatabaseName(), 120);
        abort_unless($bloqueo->get(), 409, 'Hay otro lote o envío en curso.');

        try {
            return DB::transaction(function () use ($comprobante, $actor, $motivo) {
                $doc = BajaFiscalBeta::documentoParaBaja($comprobante);
                $empresa = DB::table('tbl_empresa')->where('activo', true)->lockForUpdate()->find($doc->id_empresa);
                abort_unless($empresa && preg_match('/\A[0-9]{11}\z/', $empresa->ruc), 409, 'El emisor requiere revisión.');

                return $this->crearLote($empresa, substr($doc->fecha_emision, 0, 10), $actor, collect([$doc]), $motivo);
            });
        } finally {
            $bloqueo->release();
        }
    }

    private function crearLote(object $empresa, string $fecha, int $actor, Collection $documentos, ?string $motivo = null): int
    {
        $primero = $documentos->first();
        $inicio = 0;
        if ($this->produccion()) {
            $config = app(ConfiguracionFiscal::class)->credenciales($empresa->ruc);
            $this->verificarFecha($fecha);
            abort_if($motivo !== null, 409, 'Las bajas de producción no están habilitadas.');
            if (substr($config->activado_en, 0, 10) === $fecha) {
                $inicio = (int) $config->ultimo_rc_corte;
            }
            foreach ($documentos as $doc) {
                $contenido = Storage::disk('comprobantes')->get($doc->ruta_xml);
                abort_unless($contenido && hash_equals($doc->hash_xml, hash('sha256', $contenido, true)),
                    409, 'Revisa la integridad de las boletas antes de generar el resumen.');
            }
        }
        $tipoOriginal = (int) ($primero->tipo_original ?? $primero->tipo);
        $tipo = $motivo !== null && $tipoOriginal === 1 ? 'RA' : 'RC';
        $generacion = now('America/Lima')->toDateString();
        $folio = $tipo === 'RA' ? $generacion : $fecha;
        $numero = 1 + (int) DB::table('tbl_resumenes_diarios')->where([
            'id_empresa' => $empresa->id, 'tipo' => $tipo, 'fecha_folio' => $folio,
        ])->max('correlativo');
        $numero = max($inicio + 1, $numero);
        abort_if($numero > 99999, 409, 'Se agotaron los correlativos de este día.');
        $xml = $tipo === 'RA'
            ? $this->xmlBaja->construir($empresa, $primero, $fecha, $generacion, $numero, $motivo)
            : $this->xml->construir($empresa, $fecha, $generacion, $numero, $documentos, baja: $motivo !== null);
        $xml = $this->produccion() ? $this->archivos->firmarProduccion($xml, $empresa->ruc)
            : $this->archivos->firmarLoteBeta($xml, $empresa->ruc);
        $lote = (object) ['ruc' => $empresa->ruc, 'tipo' => $tipo, 'fecha_folio' => $folio, 'correlativo' => $numero];
        $zip = $this->sunat->empaquetar($this->nombreResumen($lote).'.xml', $xml);
        $ruta = $this->ruta($lote);
        $this->archivos->guardar($ruta.'.xml', $xml, reemplazar: true);
        $this->archivos->guardar($ruta.'.zip', $zip, reemplazar: true);
        $id = DB::table('tbl_resumenes_diarios')->insertGetId([
            'id_empresa' => $empresa->id, 'id_usuario' => $actor, 'fecha_referencia' => $fecha,
            'fecha_generacion' => $generacion, 'tipo' => $tipo, 'fecha_folio' => $folio, 'motivo_baja' => $motivo,
            'correlativo' => $numero, 'estado' => 'generado', 'hash_xml' => hash('sha256', $xml), 'hash_zip' => hash('sha256', $zip),
        ]);
        DB::table('tbl_resumen_detalles')->insert($documentos->map(fn ($doc) => [
            'id_resumen' => $id, 'id_comprobante' => $doc->id,
        ])->all());

        return $id;
    }

    public function enviar(int $id): array
    {
        return $this->bloquear($id, function (object $resumen) {
            if ($resumen->ticket !== null || $resumen->estado === 'rechazado') {
                return ['estado' => $resumen->estado, 'ticket' => $resumen->ticket,
                    'codigo' => $resumen->codigo, 'mensaje' => $resumen->mensaje];
            }
            abort_unless($resumen->estado === 'generado', 409, 'El envío anterior requiere revisión. No se repetirá automáticamente.');
            $ids = self::consultaVinculos()->where('rd.id_resumen', $resumen->id)->pluck('rd.id_comprobante')->all();
            $origenes = DB::table('tbl_comprobantes')->whereIn('id', $ids)
                ->get(['id', 'id_comprobante_referencia'])->map(fn ($doc) => $doc->id_comprobante_referencia ?? $doc->id)
                ->map(fn ($origen) => (int) $origen)->unique()->values()->all();
            if ($this->produccion()) {
                $this->verificarFecha($resumen->fecha_referencia);
                app(ConfiguracionFiscal::class)->credenciales($resumen->ruc);
                abort_unless($ids && $resumen->tipo === 'RC' && $resumen->motivo_baja === null
                    && DB::table('tbl_comprobantes')->whereIn('id', $ids)->where('tipo', 3)->where('estado', 1)
                        ->where('id_empresa', $resumen->id_empresa)->where('ruta_xml', 'like', 'produccion/%')->count() === count($ids),
                    409, 'Revisa las boletas del resumen.');
                $this->leerArchivo($resumen, 'xml');
            } else {
                abort_unless($origenes && count(EnviarComprobanteBeta::comprobantesDePrueba($origenes)) === count($origenes), 409,
                    'El resumen contiene comprobantes fuera del catálogo ficticio.');
            }
            if ($resumen->motivo_baja !== null) {
                BajaFiscalBeta::verificarPlazo($resumen->fecha_referencia);
            }
            $zip = $this->leerArchivo($resumen, 'zip');
            // Se persiste antes de llamar a SUNAT para impedir repetir un envío tras una caída.
            abort_unless(DB::table('tbl_resumenes_diarios')->where('id', $resumen->id)->where('estado', 'generado')
                ->update(['estado' => 'incierto', 'enviado_en' => now('America/Lima')]) === 1, 409, 'El envío ya fue iniciado.');
            try {
                $datos = $this->sunat->enviarResumen($this->nombreResumen($resumen), $resumen->ruc, $zip);
            } catch (ConnectionException|RuntimeException $error) {
                $datos = ['estado' => 'incierto', 'mensaje' => $this->mensajeError($error)];
            }
            $this->actualizar($resumen->id, $datos);

            return $datos;
        });
    }

    public function consultar(int $id): array
    {
        return $this->bloquear($id, function (object $resumen) {
            abort_unless($resumen->ticket, 409, 'Este resumen aún no tiene ticket de SUNAT.');
            if ($resumen->estado !== 'en_proceso') {
                return ['estado' => $resumen->estado, 'codigo' => $resumen->codigo, 'mensaje' => $resumen->mensaje];
            }

            $datos = ['consultado_en' => now('America/Lima')];
            try {
                $resultado = $this->sunat->consultarResumen($this->nombreResumen($resumen), $resumen->ruc, $resumen->ticket);
                if (isset($resultado['cdr'])) {
                    $ruta = $this->ruta($resumen, cdr: true);
                    $this->archivos->guardar($ruta.'.zip', $resultado['cdr'], reemplazar: true);
                    $datos['hash_cdr'] = hash('sha256', $resultado['cdr']);
                }
                $datos += [
                    'estado' => $resultado['resultado'], 'codigo' => $resultado['codigo'],
                    'mensaje' => mb_substr($resultado['mensaje'], 0, 4000),
                ];
            } catch (ConnectionException|RuntimeException $error) {
                $datos += ['estado' => 'en_proceso', 'mensaje' => $this->mensajeError($error)];
            }
            DB::transaction(function () use ($resumen, $datos) {
                $this->actualizar($resumen->id, $datos);
                if (in_array($datos['estado'], ['aceptado', 'observado'], true)) {
                    if ($this->produccion()) {
                        DB::table('tbl_comprobantes')->whereIn('id', self::consultaVinculos()
                            ->where('rd.id_resumen', $resumen->id)->select('rd.id_comprobante'))
                            ->update(['estado' => $datos['estado'] === 'aceptado' ? 4 : 5]);

                        return;
                    }
                    $cola = app(ColaSunatBeta::class);
                    foreach (self::consultaVinculos()->where('rd.id_resumen', $resumen->id)->pluck('rd.id_comprobante') as $id) {
                        $cola->completado((int) $id);
                    }
                }
            });

            return array_intersect_key($datos, array_flip(['estado', 'codigo', 'mensaje']));
        });
    }

    public function descargar(int $id, string $formato): array
    {
        $resumen = $this->buscar($id);
        $nombre = $this->nombreResumen($resumen);

        return [
            'contenido' => $this->leerArchivo($resumen, $formato),
            'nombre' => $formato === 'cdr' ? 'R-'.$nombre.'.zip' : $nombre.'.'.$formato,
        ];
    }

    private function documentos(string $fecha): Builder
    {
        $manana = Carbon::parse($fecha, 'America/Lima')->addDay()->toDateString();

        return DB::table('tbl_comprobantes as c')->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->leftJoin('tbl_comprobantes as original', 'original.id', '=', 'c.id_comprobante_referencia')
            ->leftJoin('tbl_series as so', 'so.id', '=', 'original.id_serie')
            ->where('c.fecha_emision', '>=', $fecha.' 00:00:00')->where('c.fecha_emision', '<', $manana.' 00:00:00')
            ->where('e.activo', true)->where('c.estado', 1)->where('c.moneda', 'PEN')->whereNotNull('c.ruta_xml')
            ->when($this->produccion(),
                fn ($q) => $q->where('c.tipo', 3)->where('s.serie', 'B001')->where('c.ruta_xml', 'like', 'produccion/%'),
                fn ($q) => $q->whereIn(DB::raw('COALESCE(original.id, c.id)'), EnviarComprobanteBeta::consultaComprobantesDePrueba()))
            ->whereExists(function ($q) {
                $q->selectRaw('1')->from('tbl_comprobante_ventas as cv')->join('tbl_ventas as v', 'v.id', '=', 'cv.id_venta')
                    ->whereRaw('cv.id_comprobante = COALESCE(original.id, c.id)')
                    ->where('v.estado', 1)->when(! $this->produccion(), fn ($v) => $v->whereNull('v.id_cierre'));
            })
            ->where(function ($q) {
                $q->where('c.tipo', 3)->orWhere(function ($notas) {
                    $notas->where('c.tipo', 7)->where('original.tipo', 3)->whereColumn('original.id_empresa', 'c.id_empresa')
                        ->whereExists(fn ($d) => $d->selectRaw('1')->from('tbl_devoluciones')
                            ->whereColumn('id_nota', 'c.id')->whereColumn('id_comprobante_original', 'original.id'))
                        ->where(function ($estado) {
                            $estado->whereExists(fn ($b) => $b->selectRaw('1')->from('tbl_envios_sunat_beta')
                                ->whereColumn('id_comprobante', 'original.id')->whereIn('resultado', ['aceptado', 'observado']))
                                ->orWhereExists(self::consultaEmisiones()->selectRaw('1')
                                    ->whereColumn('rd.id_comprobante', 'original.id')->whereIn('r.estado', ['aceptado', 'observado']));
                        });
                });
            })
            ->whereNotExists(fn ($b) => $b->selectRaw('1')->from('tbl_envios_sunat_beta')
                ->whereColumn('id_comprobante', 'c.id')->whereIn('resultado', ['aceptado', 'observado', 'incierto', 'en_curso']))
            ->whereNotExists(self::consultaVinculos()->selectRaw('1')
                ->whereColumn('rd.id_comprobante', 'c.id')->where('r.estado', '<>', 'rechazado'))
            ->when(Schema::hasTable('tbl_cola_envios_beta'), fn ($q) => $q->whereNotExists(
                DB::table('tbl_cola_envios_beta')->selectRaw('1')->whereColumn('id_comprobante', 'c.id')
                    ->whereIn('estado', ['lista', 'procesando', 'revision'])
            ));
    }

    private function bloquear(int $id, callable $operacion): array
    {
        $bloqueo = Cache::store('file')->lock('sunat-beta-resumen:'.DB::getDatabaseName().':'.$id, 60);
        abort_unless($bloqueo->get(), 409, 'Ya se está procesando este resumen.');

        try {
            return $operacion($this->buscar($id));
        } finally {
            $bloqueo->release();
        }
    }

    private function buscar(int $id): object
    {
        $resumen = DB::table('tbl_resumenes_diarios as r')->join('tbl_empresa as e', 'e.id', '=', 'r.id_empresa')
            ->where('r.id', $id)->first(['r.*', 'e.ruc']);
        abort_unless($resumen && preg_match('/\A[0-9]{11}\z/', $resumen->ruc)
            && in_array($resumen->tipo, ['RA', 'RC'], true)
            && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $resumen->fecha_folio)
            && $resumen->correlativo >= 1 && $resumen->correlativo <= 99999, 404, 'Resumen diario no disponible.');

        return $resumen;
    }

    private function actualizar(int $id, array $datos): void
    {
        DB::table('tbl_resumenes_diarios')->where('id', $id)->update($datos);
    }

    private function leerArchivo(object $resumen, string $formato): string
    {
        $hash = $resumen->{'hash_'.$formato};
        abort_unless($hash, 404, 'Archivo del resumen no disponible.');
        $ruta = $this->ruta($resumen, cdr: $formato === 'cdr');
        $contenido = Storage::disk('comprobantes')->get($ruta.'.'.($formato === 'xml' ? 'xml' : 'zip'));
        abort_unless($contenido && hash_equals($hash, hash('sha256', $contenido)), 409, 'El archivo del resumen requiere revisión de integridad.');

        return $contenido;
    }

    private function nombreResumen(object $resumen): string
    {
        return $resumen->ruc.'-'.$resumen->tipo.'-'.str_replace('-', '', $resumen->fecha_folio).'-'.$resumen->correlativo;
    }

    private function ruta(object $resumen, bool $cdr = false): string
    {
        $fecha = $resumen->fecha_folio;
        $mes = substr($fecha, 0, 7);
        $carpeta = $resumen->tipo === 'RA' ? 'bajas' : 'resumenes';

        $entorno = $this->produccion() ? 'produccion' : 'beta';

        return "$entorno/{$resumen->ruc}/$mes/$carpeta/$fecha/".($cdr ? 'R-' : '').$this->nombreResumen($resumen);
    }

    private function verificarFecha(string $fecha): void
    {
        $hoy = now('America/Lima');
        abort_unless($fecha <= $hoy->toDateString() && $fecha >= $hoy->subDays(7)->toDateString(),
            409, 'La fecha requiere revisión del plazo de envío del resumen.');
    }

    private function mensajeError(Throwable $error): string
    {
        if ($this->produccion()) {
            return 'Sin confirmación de SUNAT. Si hay ticket, vuelve a consultarlo. Sin ticket, verifica el envío antes de repetirlo.';
        }
        if ($error instanceof ConnectionException) {
            return 'No se obtuvo respuesta de SUNAT Beta. Verifica la conexión y el estado antes de reenviar.';
        }

        return mb_substr($error->getMessage(), 0, 500);
    }
}
