<?php

namespace App\Modules\Facturacion\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BajaFiscalBeta
{
    public static function habilitado(): bool
    {
        return ResumenDiarioBeta::habilitado() && Schema::hasColumn('tbl_resumenes_diarios', 'motivo_baja');
    }

    public static function vigente(int $id): bool
    {
        return self::habilitado() && self::lotes()
            ->where('rd.id_comprobante', $id)->where('r.estado', '<>', 'rechazado')->exists();
    }

    public static function estados(array $ids): Collection
    {
        if (! $ids || ! self::habilitado()) {
            return collect();
        }
        $ultimos = self::lotes()->whereIn('rd.id_comprobante', $ids)
            ->selectRaw('rd.id_comprobante, MAX(r.id) as id')->groupBy('rd.id_comprobante');

        return self::lotes()->joinSub($ultimos, 'ult', fn ($j) => $j->on('ult.id', '=', 'r.id')
            ->on('ult.id_comprobante', '=', 'rd.id_comprobante'))
            ->get(['rd.id_comprobante', 'r.id', 'r.tipo', 'r.fecha_folio', 'r.correlativo', 'r.estado', 'r.motivo_baja',
                'r.ticket', 'r.codigo', 'r.mensaje', DB::raw('CASE WHEN r.hash_cdr IS NULL THEN 0 ELSE 1 END AS cdr')])
            ->keyBy('id_comprobante');
    }

    public static function elegibles(array $ids): array
    {
        return $ids && self::habilitado() ? self::candidatos()->whereIn('c.id', $ids)
            ->pluck('c.id')->map(fn ($id) => (int) $id)->all() : [];
    }

    public static function documentoParaBaja(int $id): object
    {
        // Se toma el mismo bloqueo de la cabecera que usa el registro de devoluciones.
        abort_unless(DB::table('tbl_comprobantes')->lockForUpdate()->find($id), 404, 'Comprobante no disponible.');
        $doc = self::candidatos()->where('c.id', $id)->first([
            'c.*', 's.serie', 'original.tipo as tipo_original', 'original.correlativo as correlativo_original', 'so.serie as serie_original',
        ]);
        abort_unless($doc && preg_match('/\A[BF][A-Z0-9]{3}\z/', $doc->serie), 409,
            'El documento no admite baja en el piloto. Revisa el plazo, su estado en Beta y si tiene una nota o baja en trámite.');

        return $doc;
    }

    public static function verificarPlazo(string $fecha): void
    {
        $hoy = now('America/Lima')->startOfDay();
        $dia = Carbon::parse($fecha, 'America/Lima')->startOfDay();
        abort_unless($dia <= $hoy && $hoy <= $dia->copy()->addDays(7), 409,
            'La fecha del documento está fuera del plazo de baja habilitado en el piloto.');
    }

    private static function lotes(): Builder
    {
        return ResumenDiarioBeta::consultaVinculos()->whereNotNull('r.motivo_baja');
    }

    private static function candidatos(): Builder
    {
        $hoy = now('America/Lima');

        return DB::table('tbl_comprobantes as c')->join('tbl_series as s', 's.id', '=', 'c.id_serie')
            ->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->leftJoin('tbl_comprobantes as original', 'original.id', '=', 'c.id_comprobante_referencia')
            ->leftJoin('tbl_series as so', 'so.id', '=', 'original.id_serie')
            ->where('e.activo', true)->where('c.estado', 1)->whereNotNull('c.ruta_xml')
            ->whereBetween('c.fecha_emision', [
                $hoy->copy()->subDays(7)->startOfDay()->toDateTimeString(),
                $hoy->copy()->endOfDay()->format('Y-m-d H:i:s.u'),
            ])
            ->whereIn(DB::raw('COALESCE(original.id, c.id)'), EnviarComprobanteBeta::consultaComprobantesDePrueba())
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('tbl_comprobante_ventas as cv')
                ->join('tbl_ventas as v', 'v.id', '=', 'cv.id_venta')
                ->whereRaw('cv.id_comprobante = COALESCE(original.id, c.id)')->where('v.estado', 1)->whereNull('v.id_cierre'))
            ->where(fn ($q) => $q->whereIn('c.tipo', [1, 3])->orWhere(fn ($n) => $n->where('c.tipo', 7)
                ->whereIn('original.tipo', [1, 3])->whereColumn('original.id_empresa', 'c.id_empresa')
                ->whereExists(fn ($d) => $d->selectRaw('1')->from('tbl_devoluciones')
                    ->whereColumn('id_nota', 'c.id')->whereColumn('id_comprobante_original', 'original.id'))))
            ->where(fn ($q) => $q->whereRaw('COALESCE(original.tipo, c.tipo) = 3')
                ->orWhereExists(fn ($b) => $b->selectRaw('1')->from('tbl_envios_sunat_beta')
                    ->whereColumn('id_comprobante', 'c.id')->whereIn('resultado', ['aceptado', 'observado'])))
            ->whereNotExists(fn ($d) => $d->selectRaw('1')->from('tbl_devoluciones')->whereColumn('id_comprobante_original', 'c.id'))
            ->whereNotExists(self::lotes()->selectRaw('1')->whereColumn('rd.id_comprobante', 'c.id')
                ->where('r.estado', '<>', 'rechazado'))
            ->whereNotExists(ResumenDiarioBeta::consultaEmisiones()->selectRaw('1')->whereColumn('rd.id_comprobante', 'c.id')
                ->whereIn('r.estado', ['generado', 'incierto', 'en_proceso']))
            ->whereNotExists(fn ($b) => $b->selectRaw('1')->from('tbl_envios_sunat_beta')->whereColumn('id_comprobante', 'c.id')
                ->whereIn('resultado', ['en_curso', 'incierto']));
    }
}
