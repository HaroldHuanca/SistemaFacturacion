<?php

namespace App\Modules\Ventas\Http;

use App\Modules\Facturacion\Application\EnviarComprobanteBeta;
use App\Modules\Facturacion\Application\ResumenDiarioBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotasCreditoController
{
    public function __invoke(Request $request): JsonResponse
    {
        $datos = $request->validate(['folio' => ['nullable', 'regex:/^[a-zA-Z0-9]{4}(-[0-9]{1,8})?$/']]);
        [$serie, $numero] = array_pad(explode('-', strtoupper($datos['folio'] ?? '')), 2, null);
        $ultimos = DB::table('tbl_envios_sunat_beta')->selectRaw('MAX(id) AS id, id_comprobante')->groupBy('id_comprobante');
        $notas = DB::table('tbl_devoluciones as d')
            ->join('tbl_comprobantes as n', 'n.id', '=', 'd.id_nota')
            ->join('tbl_series as sn', 'sn.id', '=', 'n.id_serie')
            ->join('tbl_comprobantes as o', 'o.id', '=', 'd.id_comprobante_original')
            ->join('tbl_series as so', 'so.id', '=', 'o.id_serie')
            ->leftJoinSub($ultimos, 'u', 'u.id_comprobante', '=', 'n.id')
            ->leftJoin('tbl_envios_sunat_beta as b', 'b.id', '=', 'u.id')
            ->select('n.id', 'o.id as original', 'o.tipo', 'sn.serie', 'n.correlativo', 'so.serie as serie_original',
                'o.correlativo as numero_original', 'd.fecha_hora', 'd.reembolso', 'd.codigo_motivo', 'd.motivo', 'b.resultado')
            ->selectRaw('CASE WHEN b.ruta_cdr IS NOT NULL THEN 1 ELSE 0 END AS cdr')
            ->when($serie !== '', function ($query) use ($serie, $numero) {
                $query->where(function ($grupo) use ($serie, $numero) {
                    foreach (['n', 'o'] as $alias) {
                        $grupo->orWhere(function ($doc) use ($alias, $serie, $numero) {
                            $doc->where("s$alias.serie", $serie);
                            if ($numero !== null) {
                                $doc->where("$alias.correlativo", (int) $numero);
                            }
                        });
                    }
                });
            })
            ->orderByDesc('n.id')->paginate(25);

        $resumenes = ResumenDiarioBeta::resultados($notas->getCollection()->pluck('id')->all());
        $notas->through(function ($nota) use ($resumenes) {
            if ($resumen = $resumenes->get($nota->id)) {
                $nota->resultado = $resumen->resultado;
                $nota->cdr = (int) (bool) $resumen->hash_cdr;
                $nota->resumen = $resumen->resumen;
            }

            return $nota;
        });

        return response()->json($notas->toArray() + ['beta' => EnviarComprobanteBeta::habilitado()]);
    }
}
