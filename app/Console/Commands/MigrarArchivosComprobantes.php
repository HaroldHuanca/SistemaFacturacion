<?php

namespace App\Console\Commands;

use App\Modules\Facturacion\Application\ArchivosComprobante;
use App\Modules\Facturacion\Application\RutasComprobante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MigrarArchivosComprobantes extends Command
{
    protected $signature = 'comprobantes:migrar-archivos {--base= : Nombre exacto de la base conectada}';

    protected $description = 'Copia XML, PDF y CDR Beta a rutas legibles y actualiza sus referencias';

    public function handle(ArchivosComprobante $archivos): int
    {
        if (! $this->option('base') || DB::getDatabaseName() !== $this->option('base') || ! Schema::hasTable('tbl_comprobantes')) {
            $this->error('Confirma con --base el nombre exacto de la base conectada que contiene los comprobantes.');

            return self::FAILURE;
        }

        $tieneBeta = Schema::hasTable('tbl_envios_sunat_beta');
        $migrados = 0;
        $fallidos = 0;
        foreach (DB::table('tbl_comprobantes')->whereIn('tipo', [1, 3])->select('id')->lazyById(100) as $fila) {
            try {
                $migrados += DB::transaction(fn () => $this->migrar((int) $fila->id, $tieneBeta, $archivos));
            } catch (RuntimeException $error) {
                $this->error('Comprobante #'.$fila->id.' · '.$error->getMessage());
                $fallidos++;
            }
        }

        $this->info("$migrados rutas actualizadas. $fallidos comprobantes con incidencias.");

        return $fallidos ? self::FAILURE : self::SUCCESS;
    }

    private function migrar(int $id, bool $tieneBeta, ArchivosComprobante $archivos): int
    {
        $doc = DB::table('tbl_comprobantes as c')->join('tbl_empresa as e', 'e.id', '=', 'c.id_empresa')
            ->join('tbl_series as s', 's.id', '=', 'c.id_serie')->where('c.id', $id)->lockForUpdate()
            ->first(['c.*', 'e.ruc', 's.serie']);
        $envios = $tieneBeta ? DB::table('tbl_envios_sunat_beta')->where('id_comprobante', $id)->lockForUpdate()->get() : collect();
        if ($envios->contains('resultado', 'en_curso')) {
            throw new RuntimeException('Hay un envío Beta en curso.');
        }

        $entorno = $envios->isNotEmpty() || str_starts_with((string) $doc->ruta_xml, 'beta/') ? 'beta' : RutasComprobante::entorno();
        $carpeta = RutasComprobante::carpeta($entorno, $doc->fecha_emision, $doc->ruc, $doc->serie, (int) $doc->correlativo);
        $nombre = RutasComprobante::nombre($doc->ruc, (int) $doc->tipo, $doc->serie, (int) $doc->correlativo);
        $cambios = [];
        foreach (['xml', 'pdf'] as $formato) {
            $campo = 'ruta_'.$formato;
            $origen = $doc->$campo;
            if ($origen === null) {
                continue;
            }
            if (! RutasComprobante::archivoValido($origen, $formato)) {
                throw new RuntimeException('La ruta del '.$formato.' requiere revisión.');
            }
            $destino = "$carpeta/$nombre.$formato";
            $this->copiar($archivos, $origen, $destino, bin2hex($doc->{'hash_'.$formato}), (int) $doc->{'tamano_'.$formato});
            if ($origen !== $destino) {
                $cambios[$campo] = $destino;
            }
        }
        if ($cambios) {
            DB::table('tbl_comprobantes')->where('id', $id)->update($cambios);
        }

        $total = count($cambios);
        foreach ($envios->whereNotNull('ruta_cdr') as $envio) {
            $destino = "$carpeta/cdr/intento-$envio->id/R-$nombre.zip";
            $anterior = "sunat-beta/$doc->ruc/$id-$envio->id.zip";
            if ($envio->ruta_cdr !== $destino && $envio->ruta_cdr !== $anterior) {
                throw new RuntimeException('La ruta del CDR requiere revisión.');
            }
            $this->copiar($archivos, $envio->ruta_cdr, $destino, $envio->hash_cdr);
            if ($envio->ruta_cdr !== $destino) {
                DB::table('tbl_envios_sunat_beta')->where('id', $envio->id)->update(['ruta_cdr' => $destino]);
                $total++;
            }
        }

        return $total;
    }

    private function copiar(ArchivosComprobante $archivos, string $origen, string $destino, ?string $hash, ?int $tamano = null): void
    {
        $disco = Storage::disk('comprobantes');
        $contenido = $disco->get($origen);
        if (! is_string($contenido) || $hash === null || ! hash_equals($hash, hash('sha256', $contenido))
            || ($tamano !== null && strlen($contenido) !== $tamano)) {
            throw new RuntimeException('El archivo '.$origen.' falta o no coincide con su huella.');
        }
        if ($origen !== $destino) {
            $archivos->guardar($destino, $contenido);
            $copia = $disco->get($destino);
            if (! is_string($copia) || ! hash_equals($hash, hash('sha256', $copia))) {
                throw new RuntimeException('No se pudo verificar la copia.');
            }
        }
    }
}
