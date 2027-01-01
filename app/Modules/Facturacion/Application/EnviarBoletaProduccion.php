<?php

namespace App\Modules\Facturacion\Application;

use App\Modules\Facturacion\Infrastructure\ServicioSunatProduccion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class EnviarBoletaProduccion
{
    public const TABLA = 'tbl_envios_boletas_produccion';

    public function __construct(
        private ConfiguracionFiscal $fiscal,
        private ServicioSunatProduccion $sunat,
        private ArchivosComprobante $archivos,
    ) {}

    public function enviar(int $id, string $folio, int $actor): array
    {
        abort_unless($this->fiscal->activa(), 409, 'Activa primero las boletas en producción.');
        // Es el mismo bloqueo que usa la generación del resumen diario.
        $lock = Cache::store('file')->lock('sunat-beta-documentos:'.DB::getDatabaseName(), 120);
        abort_unless($lock->get(), 409, 'Ya hay una reserva de comprobantes en curso.');
        try {
            [$nombre, $ruc, $xml, $ruta] = DB::transaction(function () use ($id, $folio, $actor) {
                $doc = DB::table('tbl_comprobantes as c')
                    ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
                    ->join('tbl_series as s', 's.id', '=', 'c.id_serie')
                    ->join('tbl_comprobante_ventas as cv', 'cv.id_comprobante', '=', 'c.id')
                    ->join('tbl_ventas as v', 'v.id', '=', 'cv.id_venta')
                    ->where(['c.id' => $id, 'c.tipo' => 3, 'c.estado' => 1, 'v.estado' => 1,
                        'e.activo' => true, 's.serie' => 'B001', 's.activo' => true])
                    ->lockForUpdate()->first(['c.*', 'e.ruc', 's.serie']);
                abort_unless($doc && $folio === 'B001-'.$doc->correlativo, 409, 'Verifica el folio y el estado de la boleta.');
                abort_if(ResumenDiarioBeta::reservado($id) || DB::table(self::TABLA)->where('id_comprobante', $id)->exists(),
                    409, 'Esta boleta ya tiene un envío o pertenece a un resumen.');
                abort_unless(substr($doc->fecha_emision, 0, 10) === now('America/Lima')->toDateString(),
                    409, 'Esta opción individual se limita a las boletas de hoy.');
                $this->fiscal->credenciales($doc->ruc);
                $nombre = RutasComprobante::nombre($doc->ruc, 3, 'B001', $doc->correlativo);
                $carpeta = RutasComprobante::carpeta('produccion', $doc->fecha_emision, $doc->ruc, 'B001', $doc->correlativo);
                abort_unless($doc->ruta_xml === "$carpeta/$nombre.xml", 409, 'Revisa el origen del XML.');
                $xml = Storage::disk('comprobantes')->get($doc->ruta_xml);
                abort_unless($xml && strlen($xml) === (int) $doc->tamano_xml
                    && hash_equals($doc->hash_xml, hash('sha256', $xml, true)) && str_contains($xml, 'SignatureValue'),
                    409, 'Revisa la integridad y la firma de la boleta.');
                DB::table(self::TABLA)->insert(['id_comprobante' => $id, 'id_usuario' => $actor,
                    'enviado_en' => now('America/Lima'), 'resultado' => 'incierto',
                    'mensaje' => 'Envío iniciado. Verifica la recepción antes de cualquier nueva acción.']);
                DB::table('tbl_comprobantes')->where('id', $id)->update(['estado' => 3]);

                return [$nombre, $doc->ruc, $xml, "$carpeta/cdr/R-$nombre.zip"];
            }, 3);
        } finally {
            $lock->release();
        }

        try {
            $respuesta = $this->sunat->enviar($nombre, $ruc, $xml);
            if (isset($respuesta['cdr'])) {
                $this->archivos->guardar($ruta, $respuesta['cdr']);
                $datos = ['resultado' => $respuesta['resultado'], 'codigo' => $respuesta['codigo'],
                    'mensaje' => mb_substr($respuesta['mensaje'], 0, 12000), 'ruta_cdr' => $ruta,
                    'hash_cdr' => hash('sha256', $respuesta['cdr'])];
            } else {
                $codigo = preg_match('/\A[\w.:\-]{1,60}\z/', $respuesta['codigo']) ? $respuesta['codigo'] : null;
                $datos = ['resultado' => 'error_soap', 'codigo' => $codigo,
                    'mensaje' => 'SUNAT devolvió un error SOAP sin CDR. Verifica el código y el estado antes de reenviar.'];
            }
        } catch (Throwable) {
            $datos = ['resultado' => 'incierto', 'mensaje' => 'No se pudo confirmar el CDR. Consulta la recepción en SUNAT sin repetir la venta.'];
        }
        DB::transaction(function () use ($id, $datos) {
            DB::table(self::TABLA)->where('id_comprobante', $id)->update($datos);
            DB::table('tbl_comprobantes')->where('id', $id)->update(['estado' => match ($datos['resultado']) {
                'aceptado' => 4, 'observado' => 5, 'rechazado' => 6, default => 3,
            }]);
        });

        return array_intersect_key($datos, array_flip(['resultado', 'codigo', 'mensaje']));
    }

    public function descargar(int $id): array
    {
        abort_unless($this->fiscal->baseProduccion(), 404);
        $registro = DB::table(self::TABLA)->where('id_comprobante', $id)->first();
        abort_unless($registro?->ruta_cdr && preg_match('~\Aproduccion/\d{11}/\d{4}/\d{2}/B001-\d+/cdr/R-\d{11}-03-B001-\d+\.zip\z~', $registro->ruta_cdr), 404);
        $cdr = Storage::disk('comprobantes')->get($registro->ruta_cdr);
        abort_unless($cdr && hash_equals($registro->hash_cdr, hash('sha256', $cdr)), 409, 'Revisa la integridad del CDR.');

        return [$cdr, basename($registro->ruta_cdr)];
    }
}
