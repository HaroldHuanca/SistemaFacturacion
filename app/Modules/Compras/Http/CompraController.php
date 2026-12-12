<?php

namespace App\Modules\Compras\Http;

use App\Modules\Compras\Application\GuardarBorrador;
use App\Modules\Compras\Application\RecibirCompra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompraController
{
    public function index(): JsonResponse
    {
        $compras = DB::table('tbl_compras as c')
            ->leftJoin('tbl_proveedores as p', 'p.id', '=', 'c.id_proveedor')
            ->select('c.id', 'c.fecha_hora', 'c.recibido_en', 'c.estado', 'c.total', 'p.nombre as proveedor')
            ->orderByDesc('c.id')->paginate(25);

        return response()->json($compras);
    }

    public function catalogos(): JsonResponse
    {
        return response()->json([
            'almacenes' => DB::table('tbl_almacenes')->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'proveedores' => DB::table('tbl_proveedores')->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'documento']),
            'sustentos' => DB::table('tbl_tipos_sustento')->orderBy('id')->get(['id', 'descripcion as nombre']),
            'documentos' => DB::table('tbl_tipos_documento')->orderBy('id')->get(['id', 'descripcion as nombre']),
        ]);
    }

    public function show(int $compra): JsonResponse
    {
        $cabecera = DB::table('tbl_compras')->find($compra);
        abort_if(! $cabecera, 404);
        $tablas = ['detalles' => 'tbl_compras_detalles', 'bonificaciones' => 'tbl_bonificaciones'];
        $detalle = [];
        foreach ($tablas as $clave => $tabla) {
            $detalle[$clave] = DB::table($tabla.' as l')->where('l.id_compra', $compra)
                ->join('tbl_productos as p', 'p.id', '=', 'l.id_producto')
                ->join('tbl_presentaciones as r', 'r.id', '=', 'l.id_presentacion')
                ->select('l.*', 'p.descripcion as producto', 'r.nombre as presentacion')
                ->orderBy('l.id')->get();
        }
        $auditoria = DB::table('tbl_auditoria')->where(['entidad' => 'tbl_compras', 'id_entidad' => (string) $compra, 'accion' => 'RECIBIR_COMPRA'])
            ->orderByDesc('id')->value('detalle');

        return response()->json((array) $cabecera + $detalle + ['costos_pendientes' => json_decode($auditoria ?? '{}', true)['costos_pendientes'] ?? []]);
    }

    public function store(Request $request, GuardarBorrador $guardar): JsonResponse
    {
        return response()->json(['id' => $guardar->ejecutar($this->validar($request), $request->user()->id)], 201);
    }

    public function update(Request $request, int $compra, GuardarBorrador $guardar): JsonResponse
    {
        return response()->json(['id' => $guardar->ejecutar($this->validar($request), $request->user()->id, $compra)]);
    }

    public function recibir(Request $request, int $compra, RecibirCompra $recibir): JsonResponse
    {
        $request->validate(['recepcion_confirmada' => ['required', 'accepted']]);

        return response()->json($recibir->ejecutar($compra, $request->user()->id));
    }

    private function validar(Request $request): array
    {
        $cantidad = ['required', 'string', 'regex:/\A\d{1,6}(?:\.\d{1,3})?\z/', 'numeric', 'gt:0'];

        return $request->validate([
            'id_almacen' => ['required', 'integer', Rule::exists('tbl_almacenes', 'id')->where('activo', 1)],
            'id_proveedor' => ['nullable', 'integer', Rule::exists('tbl_proveedores', 'id')->where('activo', 1)],
            'sustento' => ['required', 'integer', Rule::exists('tbl_tipos_sustento', 'id')],
            'numero_documento' => ['nullable', 'string', 'max:40'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'detalles' => ['required', 'array', 'min:1', 'max:100'],
            'detalles.*' => ['required', 'array:id_presentacion,cantidad,precio_compra,descuento'],
            'detalles.*.id_presentacion' => ['required', 'integer', 'min:1', 'max:16777215'],
            'detalles.*.cantidad' => $cantidad,
            'detalles.*.precio_compra' => ['required', 'string', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/', 'numeric', 'gt:0'],
            'detalles.*.descuento' => ['nullable', 'string', 'regex:/\A\d{1,8}(?:\.\d{1,2})?\z/'],
            'bonificaciones' => ['nullable', 'array', 'max:100'],
            'bonificaciones.*' => ['required', 'array:id_presentacion,cantidad'],
            'bonificaciones.*.id_presentacion' => ['required', 'integer', 'min:1', 'max:16777215'],
            'bonificaciones.*.cantidad' => $cantidad,
        ]);
    }
}
