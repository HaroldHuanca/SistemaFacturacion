<?php

namespace App\Console\Commands;

use App\Modules\Ventas\Audio\VocesCaja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class AnunciarVentasIndividuales extends Command
{
    protected $signature = 'ventas:anunciar';

    protected $description = 'Pronuncia en el servidor los importes de las nuevas ventas individuales';

    public function handle(VocesCaja $catalogo): int
    {
        $voces = $catalogo->disponibles();
        $activa = $catalogo->activa($voces);
        $buscador = new ExecutableFinder;
        $reproductor = $buscador->find('pw-play') ?? $buscador->find('aplay');
        if ($activa === null || ! is_executable(base_path('.venv/bin/python')) || ! $reproductor) {
            $this->error('La voz de caja necesita el entorno local de Piper, el modelo y pw-play o aplay.');

            return self::INVALID;
        }

        $ultimo = (int) DB::table('tbl_venta_individual')->max('id');
        $entrada = new InputStream;
        $audio = new Process([base_path('.venv/bin/python'), base_path('tools/audio/anunciar.py'), '--modelo', $voces[$activa]['modelo'],
            '--reproductor', $reproductor], base_path(), input: $entrada, timeout: null);
        $detener = false;
        $this->trap([SIGINT, SIGTERM], function () use (&$detener) {
            $detener = true;
        });

        try {
            $audio->start(fn ($tipo, $salida) => $this->output->write($salida));
            $this->info('Voz de caja en ejecución.');
            while (! $detener && $audio->isRunning()) {
                $ventas = DB::table('tbl_venta_individual as i')->where('i.id', '>', $ultimo)
                    ->leftJoin('tbl_ventas as v', 'i.id_venta', '=', 'v.id')
                    ->whereNull('v.solicitud_directa_id')
                    ->orderBy('i.id')->limit(32)->get(['i.id', 'i.cantidad', 'i.precio_venta', 'i.importe']);
                if ($ventas->isNotEmpty()) {
                    $voces = $catalogo->disponibles();
                    $activa = $catalogo->activa($voces);
                }
                foreach ($ventas as $venta) {
                    $ultimo = (int) $venta->id;
                    if ($activa !== null) {
                        $venta->voz = $voces[$activa];
                        $entrada->write(json_encode($venta, JSON_THROW_ON_ERROR)."\n");
                    }
                }
                usleep(180_000);
            }

            return $detener ? self::SUCCESS : self::FAILURE;
        } finally {
            $entrada->close();
            $audio->stop(2);
        }
    }
}
