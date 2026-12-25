<?php

namespace App\Modules\Lectores\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VinculosLectores
{
    public static function resolver(Collection $candidatos): Collection
    {
        if ($candidatos->isEmpty()) {
            return collect();
        }
        $huellas = $candidatos->flatMap(fn ($candidato) => self::huellas($candidato))->unique();
        $vinculos = DB::table('tbl_lectores_linux as l')->join('tbl_dispositivos as d', 'd.id', '=', 'l.id_lector')
            ->where('d.tipo', 'LECTOR_USB')->whereIn('l.huella', $huellas)
            ->get(['l.huella', 'l.id_lector', 'd.identificador', 'd.activo'])->keyBy('huella');

        return $candidatos->mapWithKeys(function ($candidato) use ($vinculos) {
            $huella = $candidato['huella'];
            $anteriores = $vinculos->only($candidato['huellas_anteriores'] ?? []);
            $vinculo = $vinculos->get($huella)
                ?? $anteriores->first(fn ($anterior) => (bool) $anterior->activo)
                ?? $anteriores->first();

            return $vinculo ? [$huella => $vinculo] : [];
        });
    }

    public static function capturable(array $candidato): bool
    {
        return $candidato['permitido'] && ($candidato['accesible'] ?? true);
    }

    private static function huellas(array $candidato): array
    {
        return [$candidato['huella'], ...($candidato['huellas_anteriores'] ?? [])];
    }
}
