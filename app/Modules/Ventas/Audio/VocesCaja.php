<?php

namespace App\Modules\Ventas\Audio;

use Illuminate\Support\Facades\File;

class VocesCaja
{
    private const VOCES = [
        'daniela' => ['nombre' => 'Daniela · Argentina', 'modelo' => 'es_AR-daniela-high', 'locutora' => 0],
        'sharvard' => ['nombre' => 'Sharvard · España', 'modelo' => 'es_ES-sharvard-medium', 'locutora' => 1],
        'mls' => ['nombre' => 'MLS 10246 · España', 'modelo' => 'es_ES-mls_10246-low', 'locutora' => 0],
    ];

    public function disponibles(): array
    {
        $voces = [];
        foreach (self::VOCES + $this->personalizadas() as $id => $voz) {
            $modelo = base_path('.venv/voz/piper/'.$voz['modelo'].'.onnx');
            if (is_readable($modelo) && is_readable($modelo.'.json')) {
                $voces[$id] = ['nombre' => $voz['nombre'], 'modelo' => $modelo, 'locutora' => $voz['locutora']];
            }
        }

        return $voces;
    }

    private function personalizadas(): array
    {
        $archivo = base_path('.venv/voz/piper/voces.json');
        $datos = is_readable($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
        $voces = [];
        foreach (is_array($datos) ? $datos : [] as $id => $voz) {
            if (! preg_match('/\A[a-z][a-z0-9_-]{0,39}\z/', (string) $id) || ! is_array($voz)
                || ! is_string($voz['nombre'] ?? null) || trim($voz['nombre']) === '' || mb_strlen($voz['nombre']) > 100
                || ! is_string($voz['modelo'] ?? null) || ! preg_match('/\A[a-zA-Z0-9_-]+\z/', $voz['modelo'])
                || ! is_int($voz['locutora'] ?? null) || $voz['locutora'] < 0) {
                continue;
            }

            $modelo = base_path('.venv/voz/piper/'.$voz['modelo'].'.onnx.json');
            $config = is_readable($modelo) ? json_decode((string) file_get_contents($modelo), true) : null;
            if (is_array($config) && $voz['locutora'] < (int) ($config['num_speakers'] ?? 1)) {
                $voces[$id] = $voz;
            }
        }

        return $voces;
    }

    public function activa(array $voces): ?string
    {
        $id = is_file($this->archivo()) ? trim((string) file_get_contents($this->archivo())) : '';

        return isset($voces[$id]) ? $id : array_key_first($voces);
    }

    public function guardar(string $id): void
    {
        File::replace($this->archivo(), $id."\n");
    }

    public function muestra(string $id): string
    {
        return base_path('.venv/voz/piper/'.$id.'.wav');
    }

    private function archivo(): string
    {
        return storage_path('app/voz-caja.txt');
    }
}
