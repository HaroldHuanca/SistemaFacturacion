<?php

namespace App\Modules\Facturacion\Application;

use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use DOMDocument;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ColaSunatBeta
{
    private const TABLA = 'tbl_cola_envios_beta';

    private const DETALLES = 'tbl_reenvio_beta_detalles';

    public function habilitada(): bool
    {
        return (bool) config('comprobantes.beta_automatico')
            && EnviarComprobanteBeta::habilitado()
            && Schema::hasTable(self::TABLA) && Schema::hasTable(self::DETALLES);
    }

    public function encolar(int $comprobante, int $actor): void
    {
        if ($this->habilitada() && $this->xmlFicticioFirmado($comprobante)) {
            DB::table(self::TABLA)->insertOrIgnore([
                'id_comprobante' => $comprobante, 'id_usuario' => $actor,
                'estado' => 'lista', 'actualizado_en' => now('America/Lima'),
            ]);
        }
    }

    public function recuperarPendientesDeHoy(): void
    {
        $hoy = now('America/Lima')->toDateString().' 00:00:00';
        DB::table('tbl_comprobantes as c')->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->where('c.fecha_emision', '>=', $hoy)->whereIn('c.tipo', [1, 3, 7])
            ->where('e.ruc', (string) config('comprobantes.beta_emisor_ficticio'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(self::TABLA)->whereColumn('id_comprobante', 'c.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tbl_envios_sunat_beta')->whereColumn('id_comprobante', 'c.id'))
            ->leftJoin('tbl_devoluciones as dev', 'dev.id_nota', '=', 'c.id')
            ->join('tbl_comprobante_ventas as cv', fn ($j) => $j->whereRaw('cv.id_comprobante = COALESCE(c.id_comprobante_referencia, c.id)'))
            ->join('tbl_ventas as v', 'v.id', '=', 'cv.id_venta')->where('v.estado', 1)->whereNull('v.id_cierre')
            ->selectRaw('c.id, COALESCE(dev.id_usuario, v.id_usuario) AS id_usuario')
            ->chunkById(100, function ($docs) {
                foreach ($docs as $doc) {
                    if ($this->xmlFicticioFirmado($doc->id) && ! ResumenDiarioBeta::reservado($doc->id)) {
                        DB::table(self::TABLA)->insertOrIgnore([
                            'id_comprobante' => $doc->id, 'estado' => 'pendiente',
                            'id_usuario' => $doc->id_usuario, 'actualizado_en' => now('America/Lima'),
                        ]);
                    }
                }
            }, 'c.id', 'id');
    }

    public function controla(int $id): bool
    {
        return $this->habilitada() && DB::table(self::TABLA)->where('id_comprobante', $id)
            ->where('estado', '<>', 'terminada')->exists();
    }

    public static function ocupados(array $ids): array
    {
        if (! $ids || ! app(self::class)->habilitada()) {
            return [];
        }

        return DB::table(self::TABLA)->whereIn('id_comprobante', $ids)->where('estado', '<>', 'terminada')
            ->pluck('id_comprobante')->map(fn ($id) => (int) $id)->all();
    }

    public function completado(int $comprobante): void
    {
        if (Schema::hasTable(self::TABLA)) {
            $this->finalizar($comprobante, 'terminada');
        }
    }

    private function xmlFicticioFirmado(int $id): bool
    {
        $doc = DB::table('tbl_comprobantes as c')->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->where('c.id', $id)->whereIn('c.tipo', [1, 3, 7])
            ->first(['c.tipo', 'c.ruta_xml', 'c.hash_xml', 'c.id_comprobante_referencia', 'c.receptor_documento', 'c.receptor_nombre', 'e.ruc']);
        if (! $doc || $doc->ruc !== (string) config('comprobantes.beta_emisor_ficticio')
            || ! $this->receptorFicticio($doc) || ! RutasComprobante::archivoValido($doc->ruta_xml, 'xml')
            || ! EnviarComprobanteBeta::comprobantesDePrueba([(int) ($doc->id_comprobante_referencia ?? $id)])) {
            return false;
        }

        $contenido = Storage::disk('comprobantes')->get($doc->ruta_xml);
        $xml = new DOMDocument;

        return is_string($contenido) && $contenido !== '' && hash_equals((string) $doc->hash_xml, hash('sha256', $contenido, true))
            && $xml->loadXML($contenido, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            && ! $xml->doctype
            && trim($xml->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'SignatureValue')->item(0)?->textContent ?? '') !== '';
    }

    private function receptorFicticio(object $doc): bool
    {
        if ($doc->receptor_documento === null) {
            return (int) $doc->tipo !== 1 && $doc->receptor_nombre === 'Cliente habitual';
        }

        $documentos = array_map('trim', explode(',', (string) config('comprobantes.beta_receptores_ficticios')));

        return in_array($doc->receptor_documento, $documentos, true)
            && str_contains(mb_strtolower((string) $doc->receptor_nombre), 'fictici');
    }

    public function estado(): array
    {
        if (! $this->habilitada()) {
            return ['habilitada' => false];
        }
        $hoy = now('America/Lima');
        $hora = (string) config('comprobantes.hora_alerta');
        if (! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $hora)) {
            $hora = '22:00';
        }
        $totales = DB::table(self::TABLA)->where('estado', '<>', 'terminada')
            ->selectRaw('estado, COUNT(*) AS cantidad')->groupBy('estado')->pluck('cantidad', 'estado');
        $pendientes = $this->pendientes()->count();
        $revision = (int) $totales->get('revision', 0);
        $enCola = (int) $totales->get('lista', 0) + (int) $totales->get('procesando', 0);
        $anteriores = DB::table(self::TABLA.' as q')->join('tbl_comprobantes as c', 'c.id', '=', 'q.id_comprobante')
            ->whereIn('q.estado', ['pendiente', 'revision'])->where('c.fecha_emision', '<', $hoy->toDateString().' 00:00:00')->count();

        $cierre = $hoy->format('H:i') >= $hora;

        return [
            'habilitada' => true, 'pendientes' => $pendientes, 'revision' => $revision, 'en_cola' => $enCola,
            'anteriores' => $anteriores, 'dia' => $hoy->toDateString(),
            'alerta_cierre' => $cierre,
            'mostrar_alerta' => $anteriores > 0 || ($cierre && ($pendientes + $revision + $enCola) > 0),
            'lote' => $this->ultimoReenvio(),
        ];
    }

    public function reencolarPendientes(int $actor): ?array
    {
        $bloqueo = Cache::store('file')->lock('reenvio-beta:'.DB::getDatabaseName(), 30);
        abort_unless($bloqueo->get(), 409, 'Ya se está preparando un reenvío.');

        try {
            return DB::transaction(function () use ($actor) {
                $anterior = $this->ultimoReenvio();
                if ($anterior && $anterior['procesados'] < $anterior['total']) {
                    return $anterior;
                }
                $ids = $this->pendientes()->orderBy('id_comprobante')
                    ->lockForUpdate()->pluck('id_comprobante');
                if ($ids->isEmpty()) {
                    return null;
                }

                $momento = now('America/Lima');
                $id = DB::table('tbl_reenvios_beta')->insertGetId(['id_usuario' => $actor, 'creado_en' => $momento]);
                foreach ($ids->chunk(500) as $grupo) {
                    DB::table(self::DETALLES)->insert($grupo->map(fn ($comprobante) => [
                        'id_reenvio' => $id, 'id_comprobante' => $comprobante,
                    ])->all());
                    DB::table(self::TABLA)->whereIn('id_comprobante', $grupo)
                        ->update(['estado' => 'lista', 'id_usuario' => $actor, 'actualizado_en' => $momento]);
                }

                return $this->ultimoReenvio();
            });
        } finally {
            $bloqueo->release();
        }
    }

    private function pendientes(): Builder
    {
        return DB::table(self::TABLA)->where('estado', 'pendiente')
            ->when(Schema::hasTable('tbl_resumen_detalles'), fn ($q) => $q->whereNotExists(
                ResumenDiarioBeta::consultaVinculos()->selectRaw('1')->whereColumn('rd.id_comprobante', self::TABLA.'.id_comprobante')
                    ->where('r.estado', '<>', 'rechazado')
            ));
    }

    private function ultimoReenvio(): ?array
    {
        $id = DB::table('tbl_reenvios_beta')->latest('id')->value('id');
        if (! $id) {
            return null;
        }
        $conteo = DB::table(self::DETALLES)->where('id_reenvio', $id)->selectRaw('resultado, COUNT(*) AS cantidad')
            ->groupBy('resultado')->pluck('cantidad', 'resultado');
        $total = (int) $conteo->sum();

        return [
            'id' => (int) $id, 'total' => $total, 'procesados' => $total - (int) $conteo->get('espera', 0),
            'aceptados' => (int) $conteo->get('terminada', 0),
        ];
    }

    public function procesarUno(EnviarComprobanteBeta $envio, ServicioSunatBeta $beta): bool
    {
        return Cache::store('file')->lock('cola-sunat-beta:'.DB::getDatabaseName(), 60)->get(function () use ($envio, $beta) {
            $ahora = now('America/Lima');
            $interrumpidos = DB::table(self::TABLA)->where('estado', 'procesando')
                ->where('actualizado_en', '<', $ahora->copy()->subMinutes(2))->pluck('id_comprobante');
            foreach ($interrumpidos as $id) {
                $this->finalizar((int) $id, 'revision', 'procesando');
            }

            $trabajo = DB::table(self::TABLA)->where('estado', 'lista')->orderBy('id_comprobante')->first();
            if (! $trabajo) {
                return false;
            }
            $id = (int) $trabajo->id_comprobante;
            $fila = DB::table(self::TABLA)->where('id_comprobante', $id);
            if (! (clone $fila)->where('estado', 'lista')->update(['estado' => 'procesando', 'actualizado_en' => $ahora])) {
                return false;
            }

            try {
                $resultado = $this->resultado($id, (int) $trabajo->id_usuario, $envio, $beta);
            } catch (EnvioBetaOcupado) {
                $fila->where('estado', 'procesando')->update(['estado' => 'lista']);

                return false;
            } catch (HttpExceptionInterface) {
                $resultado = 'incierto';
            }
            $estado = match ($resultado) {
                'aceptado', 'observado' => 'terminada',
                'sin_conexion' => 'pendiente',
                default => 'revision',
            };
            $this->finalizar($id, $estado, 'procesando');

            return true;
        }) === true;
    }

    private function resultado(int $id, int $actor, EnviarComprobanteBeta $envio, ServicioSunatBeta $beta): string
    {
        if (BajaFiscalBeta::vigente($id)) {
            return 'incierto';
        }
        if (EnviarComprobanteBeta::aceptado($id)) {
            return 'aceptado';
        }
        $ultimo = DB::table('tbl_envios_sunat_beta')->where('id_comprobante', $id)->latest('id')->value('resultado');
        if (($ultimo && $ultimo !== 'sin_conexion') || ! $this->xmlFicticioFirmado($id)) {
            return 'incierto';
        }

        return $envio->ejecutar($id, $actor, $beta)['resultado'];
    }

    private function finalizar(int $id, string $estado, ?string $desde = null): void
    {
        DB::transaction(function () use ($id, $estado, $desde) {
            $actualizado = DB::table(self::TABLA)->where('id_comprobante', $id)
                ->when($desde, fn ($q) => $q->where('estado', $desde))
                ->update(['estado' => $estado, 'actualizado_en' => now('America/Lima')]);
            if ($actualizado && Schema::hasTable(self::DETALLES)) {
                DB::table(self::DETALLES)->where(['id_comprobante' => $id, 'resultado' => 'espera'])
                    ->update(['resultado' => $estado]);
            }
        });
    }
}
