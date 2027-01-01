<?php

namespace App\Modules\Facturacion\Application;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GenerarComprobanteLocal
{
    public function __construct(private DatosComprobante $datos, private ArchivosComprobante $archivos, private ColaSunatBeta $cola) {}

    public function generar(int $ventaId, int $serieId, int $tipo, object $cliente, string $fecha, BigDecimal $total, bool $agrupar = false): int
    {
        app(ConfiguracionFiscal::class)->comprobarEmisionPermitida($tipo);
        $serie = DB::table('tbl_series as s')->join('tbl_empresa as e', 'e.id', '=', 's.id_empresa')
            ->where(['s.id' => $serieId, 's.tipo' => $tipo, 's.activo' => true, 'e.activo' => true])
            ->lockForUpdate()->first(['e.*', 's.id_empresa', 's.serie', 's.contador']);
        $patron = $tipo === 1 ? '/\AF[A-Z0-9]{3}\z/' : '/\AB[A-Z0-9]{3}\z/';
        abort_unless($serie && preg_match($patron, $serie->serie), 422, 'Selecciona una serie activa del tipo de comprobante.');
        abort_unless(preg_match('/\A[0-9]{11}\z/', $serie->ruc) && trim($serie->razon_social) !== '',
            422, 'Completa el RUC y la razón social del emisor en la configuración de la tienda.');

        if (app(ConfiguracionFiscal::class)->baseProduccion()) {
            abort_unless($serie->serie === 'B001' && substr($fecha, 0, 10) === now('America/Lima')->toDateString(),
                409, 'Solo se admite B001 con fecha de emisión de hoy.');
        }
        $receptor = $this->datos->receptor($cliente, $tipo, $total);
        $ultimo = DB::table('tbl_comprobantes')->where('id_serie', $serieId)->max('correlativo');
        $numero = max((int) $ultimo, (int) $serie->contador) + 1;
        abort_if($numero > 99999999, 409, 'La serie agotó sus correlativos de ocho dígitos.');

        $lineas = DB::table('tbl_venta_individual as i')->join('tbl_productos as p', 'p.id', '=', 'i.id_producto')
            ->join('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
            ->where('i.id_venta', $ventaId)->orderBy('i.id')->get(['i.*', 'u.codigo as unidad']);
        $detalles = $this->datos->detalles($lineas, $agrupar);
        $bases = array_fill_keys(['10', '20', '30'], BigDecimal::zero()->toScale(2));
        $igv = BigDecimal::zero()->toScale(2);
        foreach ($detalles as $fila) {
            $codigo = $fila['codigo_afectacion_sunat'];
            $bases[$codigo] = $bases[$codigo]->plus($fila['base_imponible']);
            $igv = $igv->plus($fila['igv']);
        }
        $base = $bases['10']->plus($bases['20'])->plus($bases['30']);
        abort_unless($detalles && $base->plus($igv)->isEqualTo($total), 409, 'Los importes de la venta requieren revisión.');
        $documento = [
            'tipo' => $tipo, 'serie' => $serie->serie, 'correlativo' => $numero,
            'fecha' => new DateTimeImmutable($fecha, new DateTimeZone('America/Lima')),
            'ruc' => $serie->ruc, 'emisor' => $serie->razon_social, 'direccion' => (string) $serie->direccion,
            'codigo_establecimiento' => $serie->codigo_establecimiento ?? '0000',
            'ubigeo' => $serie->ubigeo, 'departamento' => $serie->departamento,
            'provincia' => $serie->provincia, 'distrito' => $serie->distrito,
            'receptor' => $receptor, 'bases' => array_map('strval', $bases), 'igv' => (string) $igv,
            'base' => (string) $base, 'total' => (string) $total->toScale(2),
        ];
        $archivos = $this->archivos->generar($documento, $detalles);
        $id = DB::table('tbl_comprobantes')->insertGetId([
            'id_empresa' => $serie->id_empresa, 'id_serie' => $serieId, 'tipo' => $tipo, 'correlativo' => $numero,
            'id_cliente' => $cliente->id, 'receptor_documento' => $receptor['tipo'] === '0' ? null : $receptor['documento'],
            'receptor_nombre' => $receptor['nombre'], 'fecha_emision' => $fecha, 'total' => $documento['total'],
            'total_igv' => $documento['igv'],
        ] + $archivos);
        DB::table('tbl_comprobante_detalles')->insert(array_map(
            fn ($fila) => ['id_comprobante' => $id] + $fila, $detalles
        ));
        DB::table('tbl_comprobante_ventas')->insert(['id_venta' => $ventaId, 'id_comprobante' => $id]);
        DB::table('tbl_series')->where('id', $serieId)->update(['contador' => $numero]);

        $actor = (int) DB::table('tbl_ventas')->where('id', $ventaId)->value('id_usuario');
        $this->cola->encolar($id, $actor);

        return $id;
    }

    public function existente(int $venta): ?int
    {
        if (! Schema::hasTable('tbl_comprobante_ventas')) {
            return null;
        }

        $id = DB::table('tbl_comprobante_ventas')->where('id_venta', $venta)->value('id_comprobante');

        return $id === null ? null : (int) $id;
    }
}
