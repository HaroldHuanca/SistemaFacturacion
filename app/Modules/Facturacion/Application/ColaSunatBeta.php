<?php

namespace App\Modules\Facturacion\Application;

use App\Modules\Facturacion\Infrastructure\ServicioSunatBeta;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ColaSunatBeta
{
    private const TABLA = 'tbl_cola_envios_beta';

    public function habilitada(): bool
    {
        return (bool) config('comprobantes.beta_automatico')
            && EnviarComprobanteBeta::habilitado()
            && Schema::hasTable(self::TABLA);
    }

    public function encolar(int $comprobante, int $venta, int $actor): void
    {
        if ($this->habilitada() && $this->esPrueba($comprobante, $venta)) {
            DB::table(self::TABLA)->insertOrIgnore([
                'id_comprobante' => $comprobante, 'id_usuario' => $actor,
                'estado' => 'lista', 'actualizado_en' => now('America/Lima'),
            ]);
        }
    }

    public function completado(int $comprobante): void
    {
        if (Schema::hasTable(self::TABLA)) {
            DB::table(self::TABLA)->where('id_comprobante', $comprobante)
                ->update(['estado' => 'terminada', 'actualizado_en' => now('America/Lima')]);
        }
    }

    private function esPrueba(int $comprobante, int $venta): bool
    {
        $boleta = DB::table('tbl_comprobantes')->where('id', $comprobante)->where('tipo', 3)
            ->whereNull('receptor_documento')->where('receptor_nombre', 'Cliente habitual')->exists();
        $lineas = DB::table('tbl_venta_individual as i')->join('tbl_productos as p', 'p.id', '=', 'i.id_producto')
            ->where('i.id_venta', $venta);
        if (! $boleta || ! (clone $lineas)->exists()) {
            return false;
        }

        return ! $lineas->where(fn ($q) => $q->whereNull('p.codigo_interno')->orWhere('p.codigo_interno', 'not like', 'PILOTO-%'))->exists();
    }

    public function estado(): array
    {
        $hoy = now('America/Lima');
        $hora = (string) config('comprobantes.hora_alerta');
        if (! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $hora)) {
            $hora = '22:05';
        }
        $habilitada = $this->habilitada();
        $totales = $habilitada ? DB::table(self::TABLA)
            ->selectRaw('estado, COUNT(*) AS cantidad')->groupBy('estado')->pluck('cantidad', 'estado') : collect();
        $pendientes = (int) $totales->get('pendiente', 0);
        $revision = (int) $totales->get('revision', 0);
        $enCola = (int) $totales->get('lista', 0) + (int) $totales->get('procesando', 0);

        return [
            'habilitada' => $habilitada, 'pendientes' => $pendientes, 'revision' => $revision, 'en_cola' => $enCola,
            'dia' => $hoy->toDateString(), 'mostrar_alerta' => $hoy->format('H:i') >= $hora && ($pendientes + $revision + $enCola) > 0,
        ];
    }

    public function reencolarPendientes(int $actor): int
    {
        return DB::table(self::TABLA)->where('estado', 'pendiente')
            ->update(['estado' => 'lista', 'id_usuario' => $actor, 'actualizado_en' => now('America/Lima')]);
    }

    public function procesarUno(EnviarComprobanteBeta $envio, ServicioSunatBeta $beta): bool
    {
        // Un solo envío a la vez, incluso si se iniciaron dos procesos de caja.
        return Cache::store('file')->lock('cola-sunat-beta:'.DB::getDatabaseName(), 60)->get(function () use ($envio, $beta) {
            $ahora = now('America/Lima');
            DB::table(self::TABLA)->where('estado', 'procesando')->where('actualizado_en', '<', $ahora->copy()->subMinutes(2))
                ->update(['estado' => 'revision', 'actualizado_en' => $ahora]);
            $trabajo = DB::table(self::TABLA)->where('estado', 'lista')->orderBy('id_comprobante')->first();
            if (! $trabajo) {
                return false;
            }
            $id = (int) $trabajo->id_comprobante;
            $fila = DB::table(self::TABLA)->where('id_comprobante', $id);
            $fila->update(['estado' => 'procesando', 'actualizado_en' => $ahora]);

            try {
                $venta = DB::table('tbl_comprobante_ventas')->where('id_comprobante', $id)->value('id_venta');
                $resultado = $venta && $this->esPrueba($id, (int) $venta)
                    ? $envio->ejecutar($id, (int) $trabajo->id_usuario, $beta)['resultado'] : 'incierto';
                $estado = match ($resultado) {
                    'aceptado', 'observado' => 'terminada',
                    'incierto' => 'revision',
                    default => 'pendiente',
                };
            } catch (HttpExceptionInterface) {
                $estado = 'revision';
            }
            $fila->where('estado', 'procesando')->update(['estado' => $estado, 'actualizado_en' => now('America/Lima')]);

            return true;
        }) === true;
    }
}
