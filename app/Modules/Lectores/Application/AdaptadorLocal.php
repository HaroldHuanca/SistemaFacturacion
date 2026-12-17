<?php

namespace App\Modules\Lectores\Application;

use InvalidArgumentException;
use Symfony\Component\Process\Process;

class AdaptadorLocal
{
    public function proceso(int $puerto, ?array $rutas = null): Process
    {
        $token = config('lectores.token_local');
        if (! is_string($token) || strlen($token) < 32) {
            throw new InvalidArgumentException('Configura LECTORES_TOKEN_LOCAL con al menos 32 caracteres.');
        }

        $python = base_path('.venv/bin/python');
        if (! is_executable($python)) {
            throw new InvalidArgumentException('Prepara el entorno Python local .venv con las dependencias de tools/lectores.');
        }

        $comando = [$python, base_path('tools/lectores/capturar.py'), '--puerto', (string) $puerto];
        foreach ($rutas ?? config('lectores.teclados_permitidos', []) as $ruta) {
            if (! preg_match('~\\A/dev/input/(?:by-id|by-path)/[^/]+-event-kbd\\z~', $ruta)) {
                throw new InvalidArgumentException('Usa rutas estables de teclado USB en LECTORES_TECLADOS_PERMITIDOS.');
            }
            array_push($comando, '--permitir-teclado', $ruta);
        }

        foreach (config('lectores.puertos_usb', []) as $puertoUsb) {
            if (! preg_match('/\A[A-Za-z0-9_.:+-]+-usb-[A-Za-z0-9_.:+-]+\z/', $puertoUsb)) {
                throw new InvalidArgumentException('LECTORES_PUERTOS_USB contiene un ID_PATH de puerto inválido.');
            }
            array_push($comando, '--puerto-usb', $puertoUsb);
        }

        return new Process($comando, base_path(), ['LECTORES_TOKEN_LOCAL' => $token], timeout: null);
    }
}
