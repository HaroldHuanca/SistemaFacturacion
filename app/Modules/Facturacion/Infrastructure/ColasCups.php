<?php

namespace App\Modules\Facturacion\Infrastructure;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

class ColasCups
{
    public const NOMBRE = '/\A[A-Za-z0-9_][A-Za-z0-9_.-]{0,126}\z/';

    private const DESCONECTADA = 'La impresora no responde. Comprueba que esté encendida y conectada.';

    public function listar(): array
    {
        $resultado = $this->ejecutar(['/usr/bin/lpstat', '-h', 'localhost', '-l', '-p', '-a']);
        $salida = $resultado?->output() ?? '';
        $error = $resultado?->errorOutput() ?? '';
        $sinColas = $salida === '' && str_contains($error, 'No destinations added');
        abort_unless($resultado?->successful() || $sinColas, 503,
            'El servicio CUPS del servidor no responde. Comprueba que esté instalado y activo.');

        preg_match_all('/^([^\s]+) accepting requests\b/m', $salida, $aceptadas);
        preg_match_all('/^printer ([^\s]+) ([^\r\n]+)(\R(?:[ \t]+[^\r\n]*\R?)*)?/m', $salida, $impresoras, PREG_SET_ORDER);
        $colas = [];
        foreach ($impresoras as $impresora) {
            [, $cola, $estado] = $impresora;
            if (! preg_match(self::NOMBRE, $cola)) {
                continue;
            }
            $problema = $this->problema($impresora[3] ?? '') ?? match (true) {
                ! in_array($cola, $aceptadas[1], true) => 'La cola de impresión no acepta trabajos.',
                str_starts_with($estado, 'disabled') => 'La cola de impresión está pausada.',
                default => null,
            };
            $colas[$cola] = ['cola' => $cola, 'problema' => $problema];
        }

        return $colas;
    }

    public function enviar(int $comprobante, string $cola, string $formato, string $datos): ?string
    {
        $destino = $this->listar()[$cola] ?? null;
        abort_unless($destino, 503, 'La impresora configurada ya no aparece en CUPS.');
        abort_if($destino['problema'], 503, $destino['problema'] ?? '');

        $opciones = match ($formato) {
            'escpos-58' => ['-o', 'raw'],
            'pdf-a4' => ['-o', 'media=A4'],
            default => [],
        };
        $bloqueo = Cache::store('file')->lock("ticket:$cola:$comprobante", 8);
        abort_unless($bloqueo->get(), 409, 'Se acaba de solicitar este ticket. Revisa la cola antes de repetir.');

        $resultado = $this->ejecutar([
            '/usr/bin/lp', '-h', 'localhost', '-d', $cola, ...$opciones, '-n', '1', '-t', 'Comprobante de caja', '-',
        ], $datos);
        abort_if($resultado === null, 504, 'No se pudo confirmar el envío. Revisa la cola de CUPS antes de repetir.');

        if ($resultado->failed()) {
            $bloqueo->release();
            abort(503, 'CUPS no aceptó el comprobante. Revisa la impresora y el formato configurado.');
        }

        return preg_match('/^request id is ('.preg_quote($cola, '/').'-[0-9]+)\b/m', $resultado->output(), $trabajo)
            ? $trabajo[1] : null;
    }

    public function estadoTrabajo(string $cola, string $trabajo): array
    {
        $resultado = $this->ejecutar(['/usr/bin/lpstat', '-h', 'localhost', '-W', 'not-completed', '-l', '-o', $cola]);
        abort_unless($resultado?->successful(), 503, 'No se pudo consultar el trabajo en CUPS.');
        if (! preg_match('/^'.preg_quote($trabajo, '/').'\s+[^\r\n]+(\R(?:[ \t]+[^\r\n]*\R?)*)?/m',
            $resultado->output(), $linea)) {
            return ['pendiente' => false, 'problema' => null];
        }

        $destino = $this->listar()[$cola] ?? null;
        $problema = $this->problema($linea[1] ?? '') ?? ($destino
            ? $destino['problema']
            : 'La impresora ya no aparece en CUPS.');

        return ['pendiente' => true, 'problema' => $problema];
    }

    private function problema(string $estado): ?string
    {
        // Algunos controladores solo publican el problema en el mensaje del trabajo.
        $estado = strtolower(preg_replace('/^[ \t]+(?:Description|Location|Title):[^\r\n]*/m', '', $estado));

        return match (true) {
            (bool) preg_match('/offline|not connected|disconnected|unreachable|timed-out|(?:unable|failed) to (?:locate|connect)|waiting for (?:printer|device)/', $estado) => self::DESCONECTADA,
            (bool) preg_match('/media-empty|media-needed|out of paper|paper out/', $estado) => 'La impresora necesita papel.',
            (bool) preg_match('/media-jam|paper jam/', $estado) => 'La impresora tiene un atasco de papel.',
            (bool) preg_match('/cover-open|door-open/', $estado) => 'La tapa de la impresora está abierta.',
            (bool) preg_match('/marker-supply-empty|toner-empty/', $estado) => 'La impresora necesita tinta o tóner.',
            (bool) preg_match('/(?:^|[\s,])(?:paused|printer-stopped|stopped-partly)(?:[\s,]|$)/m', $estado) => 'La cola de impresión está pausada.',
            default => null,
        };
    }

    private function ejecutar(array $comando, ?string $datos = null): ?ProcessResult
    {
        try {
            return Process::env(['LC_ALL' => 'C', 'LANG' => 'C'])->timeout(5)->input($datos)->run($comando);
        } catch (ProcessTimedOutException) {
            return null;
        }
    }
}
