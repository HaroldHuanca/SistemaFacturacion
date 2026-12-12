<?php

namespace App\Modules\Inventario\Http;

use App\Modules\Inventario\Application\AjustarExistencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventarioController
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'almacen' => ['nullable', 'integer', 'min:1']]);
        $almacen = $this->almacen($data['almacen'] ?? null);
        $search = $data['q'] ?? '';
        $results = DB::table('tbl_productos as p')
            ->join('tbl_unidades as u', 'p.id_unidad', '=', 'u.id')
            ->leftJoin('tbl_existencias as e', fn ($join) => $join->on('e.id_producto', '=', 'p.id')->where('e.id_almacen', $almacen->id))
            ->select('p.id', 'p.descripcion', 'u.nombre as unidad', 'e.cantidad', 'e.stock_minimo')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $query->whereRaw("p.descripcion LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhere('p.codigo_interno', $search)
                        ->orWhereExists(fn ($query) => $query->selectRaw('1')->from('tbl_presentaciones as r')
                            ->whereColumn('r.id_producto', 'p.id')->where('r.codigo_barras', $search));
                });
            })
            ->orderBy('p.descripcion')->orderBy('p.id')->paginate(25);

        return response()->json(['almacen' => $almacen, 'existencias' => $results]);
    }

    public function show(Request $request, int $producto): JsonResponse
    {
        $data = $request->validate(['almacen' => ['nullable', 'integer', 'min:1']]);
        $almacen = $this->almacen($data['almacen'] ?? null);
        abort_unless(DB::table('tbl_productos')->where('id', $producto)->exists(), 404);

        $key = ['id_producto' => $producto, 'id_almacen' => $almacen->id];
        $latest = DB::table('tbl_movimientos_inventario')->where($key)->orderByDesc('id')->first();
        $saldo = DB::table('tbl_existencias')->where($key)->first();
        $history = DB::table('tbl_movimientos_inventario as m')
            ->join('tbl_tipos_movimiento as t', 'm.tipo', '=', 't.id')
            ->join('tbl_usuarios as u', 'm.id_usuario', '=', 'u.id')
            ->where(['m.id_producto' => $producto, 'm.id_almacen' => $almacen->id])
            ->orderByDesc('m.id')
            ->select('m.id', 'm.fecha_hora', 't.codigo as tipo', 'u.nombre_usuario', 'm.cantidad', 'm.stock_anterior', 'm.stock_posterior', 'm.motivo')
            ->paginate(25);

        return response()->json([
            'cantidad' => (string) ($saldo->cantidad ?? '0.000'),
            'ultimo_movimiento' => $latest->id ?? 0,
            'movimientos' => $history,
        ]);
    }

    public function store(Request $request, int $producto, AjustarExistencia $ajustar): JsonResponse
    {
        $data = $request->validate([
            'almacen' => ['required', 'integer', 'min:1'],
            'cantidad' => ['required', 'string', 'regex:/\A-?\d{1,6}(?:\.\d{1,3})?\z/'],
            'ultimo_movimiento' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        return response()->json($ajustar->ejecutar($producto, $data['almacen'], $request->user()->id, $data), 201);
    }

    private function almacen(?int $id): object
    {
        $query = DB::table('tbl_almacenes')->where('activo', true);
        $almacen = $id ? $query->find($id) : $query->orderBy('id')->first();
        abort_if(! $almacen, 404);

        return $almacen;
    }
}
