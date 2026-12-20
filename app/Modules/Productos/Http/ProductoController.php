<?php

namespace App\Modules\Productos\Http;

use App\Modules\Productos\Models\Producto;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductoController
{
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'codigo_barras' => ['nullable', 'string', 'max:64', 'regex:/\A[\x20-\x7E]+\z/']]);
        $search = $this->normalizarConsulta($filtros['q'] ?? '');
        $codigo = $filtros['codigo_barras'] ?? null;
        $esCodigoBarras = preg_match('/\A[\x20-\x7E]{1,64}\z/', $search) === 1;
        $products = Producto::query()
            ->when($esCodigoBarras, fn ($query) => $query->orderByRaw(
                'CASE WHEN EXISTS (SELECT 1 FROM tbl_presentaciones r WHERE r.id_producto = tbl_productos.id AND r.codigo_barras = ?) THEN 0 ELSE 1 END',
                [$search],
            ))
            ->when($search !== '', fn ($query) => $query->orderByRaw('CASE WHEN codigo_interno = ? THEN 0 ELSE 1 END', [$search]))
            ->select('id', 'descripcion', 'codigo_interno', 'id_categoria', 'activo')
            ->when($codigo !== null, fn ($query) => $query->whereHas('presentaciones', fn ($query) => $query->where('codigo_barras', $codigo)))
            ->when($search !== '', fn ($query) => $query->whereExists(fn (Builder $fila) => $this->filtrarConsulta(
                $fila->selectRaw('1')->from('tbl_productos as p')
                    ->leftJoin('tbl_presentaciones as pr', 'pr.id_producto', '=', 'p.id')
                    ->whereColumn('p.id', 'tbl_productos.id'),
                $search,
                $esCodigoBarras,
            )))
            ->orderBy('descripcion')->orderBy('id')->paginate(25);

        return response()->json($products);
    }

    public function sugerirPresentaciones(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['required_without:codigo_barras', 'string', 'max:200'],
            'codigo_barras' => ['required_without:q', 'string', 'max:64', 'regex:/\A[\x20-\x7E]+\z/'],
            'catalogo' => ['sometimes', 'boolean'],
        ]);
        $consulta = $this->normalizarConsulta($datos['q'] ?? '');
        $codigoExacto = $datos['codigo_barras'] ?? null;
        $esCodigoBarras = preg_match('/\A[\x20-\x7E]{1,64}\z/', $consulta) === 1;
        $sufijo = '%'.$this->escaparLike($consulta);
        $fragmento = $sufijo.'%';
        $catalogo = $request->boolean('catalogo');
        $presentaciones = DB::table('tbl_productos as p')
            ->leftJoin('tbl_presentaciones as pr', 'pr.id_producto', '=', 'p.id')
            ->join('tbl_unidades as u', 'u.id', '=', 'p.id_unidad')
            ->select('pr.id', 'p.id as id_producto', 'p.descripcion', 'pr.nombre', 'pr.precio_venta',
                'p.codigo_interno', 'pr.codigo_barras', 'u.nombre as unidad', 'u.fraccionable as unidad_fraccionable')
            ->when(! $catalogo, fn ($query) => $query->where(['p.activo' => true, 'pr.activo' => true]))
            ->when($codigoExacto !== null,
                fn ($query) => $query->where('pr.codigo_barras', $codigoExacto)->selectRaw('0 as prioridad'),
                function ($query) use ($consulta, $esCodigoBarras, $sufijo, $fragmento) {
                    $this->filtrarConsulta($query, $consulta, $esCodigoBarras);
                    $query->selectRaw(
                        "CASE WHEN pr.codigo_barras = ? THEN 0 WHEN p.codigo_interno = ? THEN 1
                        WHEN pr.codigo_barras LIKE ? ESCAPE '!' THEN 2
                        WHEN p.codigo_interno LIKE ? ESCAPE '!' THEN 3
                        WHEN pr.codigo_barras LIKE ? ESCAPE '!' THEN 4
                        WHEN p.codigo_interno LIKE ? ESCAPE '!' THEN 5 ELSE 6 END AS prioridad",
                        [$esCodigoBarras ? $consulta : null, $consulta, $esCodigoBarras ? $sufijo : null,
                            $sufijo, $esCodigoBarras ? $fragmento : null, $fragmento],
                    );
                })
            ->orderBy('prioridad')
            ->orderBy('p.descripcion')->orderBy('pr.factor_conversion')->orderBy('pr.id')
            ->limit(8)->get()
            ->map(function ($fila) {
                $fila->unidad_fraccionable = (bool) $fila->unidad_fraccionable;
                $fila->codigo = match ((int) $fila->prioridad) {
                    1, 3, 5 => $fila->codigo_interno,
                    default => $fila->codigo_barras ?? $fila->codigo_interno,
                };
                unset($fila->prioridad);

                return $fila;
            });

        return response()->json($presentaciones);
    }

    private function normalizarConsulta(string $consulta): string
    {
        $consulta = trim($consulta);

        return \Normalizer::normalize($consulta) ?: $consulta;
    }

    private function escaparLike(string $texto): string
    {
        return strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    private function filtrarConsulta(Builder $query, string $consulta, bool $esCodigoBarras): Builder
    {
        $fragmento = '%'.$this->escaparLike($consulta).'%';

        return $query->where(function (Builder $campo) use ($consulta, $esCodigoBarras, $fragmento) {
            $campo->whereRaw("p.codigo_interno LIKE ? ESCAPE '!'", [$fragmento]);
            if ($esCodigoBarras) {
                $campo->orWhereRaw("pr.codigo_barras LIKE ? ESCAPE '!'", [$fragmento]);
            }
            $campo->orWhere(function (Builder $texto) use ($consulta) {
                foreach (preg_split('/\s+/u', $consulta) as $palabra) {
                    $patron = '%'.$this->escaparLike($palabra).'%';
                    $texto->where(fn (Builder $campo) => $campo
                        ->whereRaw("p.descripcion LIKE ? ESCAPE '!'", [$patron])
                        ->orWhereRaw("pr.nombre LIKE ? ESCAPE '!'", [$patron]));
                }
            });
        });
    }

    public function catalogos(): JsonResponse
    {
        return response()->json([
            'categorias' => DB::table('tbl_categorias')->orderBy('nombre')->get(['id', 'nombre', 'activo']),
            'unidades' => DB::table('tbl_unidades')->orderBy('nombre')->get(['id', 'nombre', 'fraccionable']),
            'afectaciones' => DB::table('tbl_afectaciones')->orderBy('id')->get(['id', 'codigo', 'descripcion']),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $product = Producto::with('presentaciones')->findOrFail($id);
        $product->setAttribute('unidad_fraccionable', (bool) DB::table('tbl_unidades')->where('id', $product->id_unidad)->value('fraccionable'));
        if ($request->user()->cannot('gestionar-productos')) {
            $product->makeHidden(['precio_compra', 'fecha_ultimo_costo']);
        }

        return response()->json($product);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, $id);
    }

    private function save(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'descripcion' => ['required', 'string', 'max:200'],
            'codigo_interno' => ['nullable', 'string', 'max:50', Rule::unique('tbl_productos')->ignore($id)],
            'id_categoria' => ['required', 'integer', Rule::exists('tbl_categorias', 'id')],
            'id_unidad' => ['required', 'integer', Rule::exists('tbl_unidades', 'id')],
            'afectacion' => ['required', 'integer', Rule::exists('tbl_afectaciones', 'id')],
            'motivo_revision' => ['nullable', 'string', 'max:255'],
            'activo' => ['required', 'boolean'],
            'presentaciones' => ['required', 'array', 'min:1'],
            'presentaciones.*' => ['required', 'array:id,nombre,codigo_barras,factor_conversion,precio_venta,activo'],
            'presentaciones.*.id' => [$id ? 'nullable' : 'prohibited', 'integer', 'min:1', 'distinct'],
            'presentaciones.*.nombre' => ['required', 'string', 'max:100'],
            'presentaciones.*.codigo_barras' => ['nullable', 'string', 'max:64', 'regex:/\A[\x20-\x7E]+\z/'],
            'presentaciones.*.factor_conversion' => ['required', 'string', 'regex:/\A\d{1,6}(?:\.\d{1,3})?\z/', 'numeric', 'gt:0'],
            'presentaciones.*.precio_venta' => ['required', 'string', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/'],
            'presentaciones.*.activo' => ['required', 'boolean'],
        ]);
        $presentations = $data['presentaciones'];
        unset($data['presentaciones']);

        try {
            $product = DB::transaction(function () use ($id, $data, $presentations) {
                $product = $id ? Producto::lockForUpdate()->findOrFail($id) : new Producto;
                if ($id && (int) $product->id_unidad !== (int) $data['id_unidad']) {
                    throw ValidationException::withMessages(['id_unidad' => 'La unidad base se fija al crear el producto para conservar el significado de sus saldos y movimientos.']);
                }
                $category = DB::table('tbl_categorias')->where('id', $data['id_categoria'])->first();
                if (! $category?->activo && (int) $product->id_categoria !== (int) $data['id_categoria']) {
                    throw ValidationException::withMessages(['id_categoria' => 'Selecciona una categoría activa.']);
                }

                $product->fill($data)->save();
                foreach ($presentations as $index => $fields) {
                    $presentationId = $fields['id'] ?? null;
                    unset($fields['id']);
                    if (! $presentationId) {
                        $product->presentaciones()->create($fields);

                        continue;
                    }
                    $presentation = $product->presentaciones()->find($presentationId);
                    if (! $presentation) {
                        throw ValidationException::withMessages(["presentaciones.$index.id" => 'La presentación no pertenece a este producto.']);
                    }
                    $presentation->update($fields);
                }

                return $product->fresh('presentaciones');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'presentaciones' => 'El código interno, el código de barras o el nombre de presentación ya está en uso.',
            ]);
        }

        return response()->json($product, $id ? 200 : 201);
    }
}
