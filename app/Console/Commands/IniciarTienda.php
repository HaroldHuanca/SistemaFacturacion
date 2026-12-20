<?php

namespace App\Console\Commands;

use App\Modules\Facturacion\Application\ColaSunatBeta;
use App\Modules\Lectores\Application\AdaptadorLocal;
use App\Modules\Ventas\Audio\VocesCaja;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class IniciarTienda extends Command
{
    protected $signature = 'tienda:iniciar {--host=127.0.0.1} {--port=8000} {--sin-lectores} {--sin-voz}';

    protected $description = 'Inicia Laravel y supervisa el adaptador USB en desarrollo';

    public function handle(AdaptadorLocal $adaptador, VocesCaja $voces): int
    {
        $puerto = filter_var($this->option('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($puerto === false) {
            $this->error('Indica un puerto entre 1 y 65535.');

            return self::INVALID;
        }

        $lector = null;
        if (! $this->option('sin-lectores')) {
            try {
                $lector = $adaptador->proceso($puerto);
            } catch (InvalidArgumentException $error) {
                $this->warn($error->getMessage().' Laravel se iniciará sin lectores.');
            }
        }

        $procesos = array_filter(['El adaptador USB' => $lector]);
        if (! $this->option('sin-voz')) {
            if (is_executable(base_path('.venv/bin/python')) && $voces->disponibles()) {
                $procesos['El anunciador de ventas'] = new Process(
                    [PHP_BINARY, base_path('artisan'), 'ventas:anunciar'], base_path(), timeout: null,
                );
            } else {
                $this->warn('Prepara la voz local de Piper según docs/INTERFAZ_CAJA.md.');
            }
        }

        if (config('comprobantes.beta_automatico') && app(ColaSunatBeta::class)->habilitada()) {
            $procesos['La cola de SUNAT Beta'] = new Process(
                [PHP_BINARY, base_path('artisan'), 'sunat:procesar-beta', '--continuo'], base_path(), timeout: null,
            );
        }

        $host = $this->option('host');
        $anuncio = null;
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! str_starts_with($host, '127.')) {
            $avahi = (new ExecutableFinder)->find('avahi-publish-service');
            if ($avahi) {
                $nombre = mb_strcut(trim((string) config('caja.nombre_lan')) ?: 'Caja principal', 0, 63, 'UTF-8');
                $anuncio = new Process([$avahi, '--', $nombre, '_tienda-caja._tcp', (string) $puerto,
                    'id='.config('caja.instalacion')], base_path(), timeout: null);
            } else {
                $this->warn('Instala Avahi para que Android pueda buscar el servidor de caja en la red.');
            }
        }

        $servidor = new Process([PHP_BINARY, base_path('artisan'), 'serve', '--host', $this->option('host'),
            '--port', (string) $puerto, '--tries=1', '--no-reload'], base_path(), timeout: null);
        $mostrar = fn ($tipo, $salida) => $this->output->write($salida);
        $detener = false;
        $this->trap([SIGINT, SIGTERM, SIGHUP], function () use (&$detener) {
            $detener = true;
        });

        try {
            $servidor->start($mostrar);
            $proximoIntento = [];
            $publicar = ! is_null($anuncio);
            while (! $detener && $servidor->isRunning()) {
                if ($publicar && $servidor->getOutput() !== '' && str_contains($servidor->getOutput(), 'Server running on')) {
                    $anuncio->start();
                    $publicar = false;
                }
                if (! $publicar && $anuncio && ! $anuncio->isRunning()) {
                    $this->warn('No se pudo anunciar la caja en la LAN. Comprueba que avahi-daemon esté activo.');
                    $anuncio = null;
                }
                foreach ($procesos as $nombre => $proceso) {
                    if (! $proceso->isRunning() && microtime(true) >= ($proximoIntento[$nombre] ?? 0)) {
                        if (isset($proximoIntento[$nombre])) {
                            $this->warn($nombre.' se detuvo. Reiniciándolo.');
                        }
                        $proceso->start($mostrar);
                        $proximoIntento[$nombre] = microtime(true) + 3;
                    }
                }
                usleep(250_000);
            }

            return $detener ? self::SUCCESS : ($servidor->getExitCode() ?? self::FAILURE);
        } finally {
            $anuncio?->stop(3);
            foreach ($procesos as $proceso) {
                $proceso->stop(3);
            }
            $servidor->stop(5);
        }
    }
}
