<?php

namespace App\Modules\Facturacion\Application;

use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EnviarComprobanteBeta
{
    public static function habilitado(): bool
    {
        $base = DB::getDatabaseName();

        return (string) config('comprobantes.beta_base') === $base
            && preg_match('/(?:^|_)(piloto|pruebas?)(?:_|$)/i', $base)
            && Schema::hasTable('tbl_envios_sunat_beta');
    }

    /** Solo comprobantes cuyas líneas pertenecen íntegramente al catálogo ficticio. */
    public static function comprobantesDePrueba(array $ids): array
    {
        return self::consultaComprobantesDePrueba()->whereIn('cv.id_comprobante', $ids)
            ->pluck('cv.id_comprobante')->map(fn ($id) => (int) $id)->all();
    }

    public static function consultaComprobantesDePrueba(): Builder
    {
        return DB::table('tbl_comprobante_ventas as cv')
            ->leftJoin('tbl_venta_individual as i', 'i.id_venta', '=', 'cv.id_venta')
            ->leftJoin('tbl_productos as p', 'p.id', '=', 'i.id_producto')
            ->select('cv.id_comprobante')->groupBy('cv.id_comprobante')
            ->havingRaw('COUNT(*) = SUM(CASE WHEN p.codigo_interno LIKE ? THEN 1 ELSE 0 END)', ['PILOTO-%']);
    }

    public static function aceptado(int $id): bool
    {
        return DB::table('tbl_envios_sunat_beta')->where('id_comprobante', $id)
            ->whereIn('resultado', ['aceptado', 'observado'])->exists()
            || ResumenDiarioBeta::aceptado($id);
    }

    public function ejecutar(int $comprobante, int $actor, ServicioSunatBeta $beta): array
    {
        abort_unless(self::habilitado(), 409, 'SUNAT Beta está deshabilitado para esta base.');
        $bloqueo = Cache::store('file')->lock('sunat-beta-documentos:'.DB::getDatabaseName(), 60);
        if (! $bloqueo->get()) {
            throw new EnvioBetaOcupado;
        }

        try {
            $resultado = $this->enviar($comprobante, $actor, $beta);
            if (in_array($resultado['resultado'], ['aceptado', 'observado'], true)) {
                app(ColaSunatBeta::class)->completado($comprobante);
            }

            return $resultado;
        } finally {
            $bloqueo->release();
        }
    }

    private function enviar(int $id, int $actor, ServicioSunatBeta $beta): array
    {
        $documento = DB::table('tbl_comprobantes')->find($id);
        abort_unless($documento, 404, 'Comprobante no disponible.');
        $origen = $id;
        if ((int) $documento->tipo === 7) {
            $origen = (int) $documento->id_comprobante_referencia;
            $vinculada = DB::table('tbl_devoluciones as d')
                ->join('tbl_comprobantes as o', 'o.id', '=', 'd.id_comprobante_original')
                ->where(['d.id_nota' => $id, 'o.id' => $origen, 'o.id_empresa' => $documento->id_empresa])
                ->whereIn('o.tipo', [1, 3])->exists();
            abort_unless($vinculada && self::aceptado($origen), 409,
                'La nota requiere un comprobante original aceptado en Beta.');
        }
        $registro = DB::table('tbl_comprobantes as c')
            ->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->join('tbl_comprobante_ventas as cv', fn ($join) => $join->where('cv.id_comprobante', $origen))
            ->join('tbl_ventas as v', 'v.id', '=', 'cv.id_venta')
            ->where('c.id', $id)->whereNull('v.id_cierre')
            ->where(fn ($query) => $query->whereNotNull('v.solicitud_directa_id')->orWhere('v.tipo_comprobante_solicitado', 3))
            ->where('v.estado', 1)->where('c.estado', 1)->whereIn('c.tipo', [1, 3, 7])
            ->first(['c.tipo', 'c.correlativo', 'c.fecha_emision', 'c.ruta_xml', 'c.hash_xml', 'c.tamano_xml', 's.serie', 'e.ruc']);
        abort_unless($registro && preg_match('/\A[0-9]{11}\z/', $registro->ruc)
            && preg_match('/\A[BF][A-Z0-9]{3}\z/', $registro->serie), 404, 'Comprobante local no disponible.');
        abort_unless(self::comprobantesDePrueba([$origen]), 409,
            'SUNAT Beta solo admite pruebas con productos ficticios PILOTO-.');
        abort_if(ResumenDiarioBeta::reservado($id), 409, 'El comprobante pertenece a un resumen diario de Beta.');
        $ultimo = DB::table('tbl_envios_sunat_beta')->where('id_comprobante', $id)->latest('id')->first();
        if ($ultimo && in_array($ultimo->resultado, ['aceptado', 'observado'], true)) {
            return [
                'resultado' => $ultimo->resultado, 'codigo' => $ultimo->codigo, 'mensaje' => $ultimo->mensaje, 'repetido' => true,
            ];
        }
        abort_if($ultimo?->resultado === 'incierto', 409,
            'Confirma la respuesta anterior antes de volver a enviar el comprobante.');
        abort_if($ultimo?->resultado === 'en_curso', 409, 'El intento anterior quedó pendiente de revisión en la bitácora.');
        abort_unless(RutasComprobante::archivoValido($registro->ruta_xml, 'xml'), 409,
            'El comprobante no tiene un XML local.');
        $disco = Storage::disk('comprobantes');
        $xml = $disco->get($registro->ruta_xml);
        abort_unless(is_string($xml) && strlen($xml) === (int) $registro->tamano_xml
            && hash_equals($registro->hash_xml, hash('sha256', $xml, true)), 409, 'El XML requiere revisión de integridad.');

        $intento = DB::table('tbl_envios_sunat_beta')->insertGetId([
            'id_comprobante' => $id, 'id_usuario' => $actor,
            'resultado' => 'en_curso', 'enviado_en' => now('America/Lima'),
        ]);
        $nombre = implode('-', [$registro->ruc, sprintf('%02d', $registro->tipo), $registro->serie, $registro->correlativo]);
        $archivo = [];
        try {
            $resultado = $beta->enviar($nombre, $registro->ruc, $xml);
            if (isset($resultado['cdr'])) {
                $carpeta = RutasComprobante::carpeta('beta', $registro->fecha_emision, $registro->ruc, $registro->serie, (int) $registro->correlativo);
                $ruta = "$carpeta/cdr/intento-$intento/R-$nombre.zip";
                app(ArchivosComprobante::class)->guardar($ruta, $resultado['cdr']);
                $archivo = ['ruta_cdr' => $ruta, 'hash_cdr' => hash('sha256', $resultado['cdr'])];
            }
        } catch (Throwable $error) {
            $causa = $error instanceof ConnectionException ? $error->getPrevious() : null;
            $sinConexion = $causa instanceof ConnectException && in_array($causa->getHandlerContext()['errno'] ?? null, [6, 7], true);
            $resultado = [
                'resultado' => $sinConexion ? 'sin_conexion' : 'incierto', 'codigo' => null,
                'mensaje' => $sinConexion ? 'No se pudo conectar con SUNAT Beta.' : ($error instanceof RuntimeException && get_class($error) === RuntimeException::class
                    ? $error->getMessage() : 'No se pudo confirmar la respuesta de SUNAT Beta.'),
            ];
        }
        $datos = [
            'resultado' => $resultado['resultado'], 'codigo' => $resultado['codigo'] !== null ? mb_substr($resultado['codigo'], 0, 40) : null,
            'mensaje' => mb_substr($resultado['mensaje'], 0, 4000),
        ];
        DB::table('tbl_envios_sunat_beta')->where('id', $intento)->update($datos + $archivo + ['finalizado_en' => now('America/Lima')]);

        return $datos + ['intento' => $intento];
    }
}
