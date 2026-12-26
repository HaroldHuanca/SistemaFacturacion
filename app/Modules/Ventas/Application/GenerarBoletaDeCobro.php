<?php

namespace App\Modules\Ventas\Application;

use App\Modules\Facturacion\Application\DatosComprobante;
use App\Modules\Facturacion\Application\GenerarComprobanteLocal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GenerarBoletaDeCobro
{
    public function __construct(private GenerarComprobanteLocal $comprobantes) {}

    public function ejecutar(Collection $lineas, int $almacen, int $actor): array
    {
        $elegibles = $lineas->filter(fn ($linea) => isset(DatosComprobante::AFECTACIONES[(int) $linea->afectacion]));
        $revisar = $lineas->count() - $elegibles->count();
        $total = $elegibles->reduce(fn (BigDecimal $suma, $linea) => $suma->plus($linea->importe), BigDecimal::zero());
        $totalCobro = $lineas->reduce(fn (BigDecimal $suma, $linea) => $suma->plus($linea->importe), BigDecimal::zero());

        if ($totalCobro->isGreaterThan('700.00')) {
            return ['comprobante' => null, 'boleta_estado' => 'identificar_receptor', 'lineas_por_revisar' => $revisar];
        }
        if ($total->isZero()) {
            return ['comprobante' => null, 'boleta_estado' => $revisar ? 'revision' : 'sin_importe', 'lineas_por_revisar' => $revisar];
        }

        abort_unless(Schema::hasTable('tbl_comprobantes'), 409, 'Aplica las migraciones de comprobantes antes de confirmar este cobro.');
        $seleccion = strtoupper(trim((string) config('comprobantes.serie_caja')));
        $series = DB::table('tbl_series as s')->join('tbl_empresa as e', 'e.id', '=', 's.id_empresa')
            ->where(['s.tipo' => 3, 's.activo' => true, 'e.activo' => true])
            ->when($seleccion !== '', fn ($query) => $query->where(
                ctype_digit($seleccion) ? 's.id' : 's.serie', $seleccion
            ))
            ->limit(2)->pluck('s.id');
        abort_unless($series->count() === 1, 409, 'No se encontró una única serie de boleta activa. Revisa COMPROBANTES_SERIE_CAJA o indica el ID de la serie.');
        $cliente = DB::table('tbl_clientes')->where([
            'nombre' => 'clientehabitual', 'tipo_documento' => 0, 'activo' => true,
        ])->sharedLock()->first();
        abort_unless($cliente, 409, 'Activa el cliente habitual antes de confirmar este cobro.');

        $fecha = now('America/Lima')->format('Y-m-d H:i:s.u');
        $serie = (int) $series->first();
        $venta = DB::table('tbl_ventas')->insertGetId([
            'id_usuario' => $actor, 'id_cliente' => $cliente->id, 'id_almacen' => $almacen,
            'fecha_hora' => $fecha, 'solicita_comprobante' => true, 'total' => (string) $total,
            'tipo_comprobante_solicitado' => 3, 'id_serie_solicitada' => $serie,
        ]);
        DB::table('tbl_venta_individual')->whereIn('id', $elegibles->pluck('id'))->update(['id_venta' => $venta]);
        $comprobante = $this->comprobantes->generar($venta, $serie, 3, $cliente, $fecha, $total, agrupar: true);

        return ['comprobante' => $comprobante, 'boleta_estado' => 'generada', 'lineas_por_revisar' => $revisar];
    }

    public function registrada(int $cobro): array
    {
        $lineas = DB::table('tbl_cobro_lineas as cl')->join('tbl_venta_individual as i', 'i.id', '=', 'cl.id_linea')
            ->where('cl.id_cobro', $cobro)->get(['i.afectacion', 'i.id_venta', 'i.importe']);
        $revisar = $lineas->filter(fn ($linea) => ! isset(DatosComprobante::AFECTACIONES[(int) $linea->afectacion]))->count();
        $ventas = $lineas->pluck('id_venta')->filter();
        $comprobante = $ventas->isNotEmpty() && Schema::hasTable('tbl_comprobante_ventas')
            ? DB::table('tbl_comprobante_ventas')->whereIn('id_venta', $ventas)->value('id_comprobante')
            : null;
        if ($comprobante) {
            return ['comprobante' => (int) $comprobante, 'boleta_estado' => 'generada', 'lineas_por_revisar' => $revisar];
        }
        $total = $lineas->reduce(fn (BigDecimal $suma, $linea) => $suma->plus($linea->importe), BigDecimal::zero());
        if ($total->isGreaterThan('700.00')) {
            return ['comprobante' => null, 'boleta_estado' => 'identificar_receptor', 'lineas_por_revisar' => $revisar];
        }

        $estado = $revisar ? 'revision' : ($total->isZero() ? 'sin_importe' : 'pendiente_diaria');

        return ['comprobante' => null, 'boleta_estado' => $estado, 'lineas_por_revisar' => $revisar];
    }
}
