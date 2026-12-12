<?php

namespace App\Modules\Terceros\Http;

use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Models\Proveedor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TercerosController
{
    public function index(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:255'], 'estado' => ['nullable', 'in:activos,inactivos,todos']]);
        $query = $this->modelo($request)->newQuery();

        $estado = $q['estado'] ?? 'activos';
        $q = $q['q'] ?? '';
        if ($request->route('catalogo') === 'clientes' && $request->user()->cannot('administrar-terceros')) {
            $query->where('activo', true)->select('id', 'nombre', 'tipo_documento', 'documento', 'activo');
        } elseif ($estado !== 'todos') {
            $query->where('activo', $estado === 'activos');
        }
        if ($q !== '') {
            $pattern = '%'.strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($query) => $query->whereRaw("nombre LIKE ? ESCAPE '!'", [$pattern])->orWhere('documento', $q));
        }

        $habitual = $request->route('catalogo') === 'clientes' ? 'clientehabitual' : 'proveedorhabitual';

        return response()->json($query->orderByRaw('CASE WHEN nombre = ? AND tipo_documento = 0 THEN 0 ELSE 1 END', [$habitual])->orderBy('nombre')->orderBy('id')->paginate(25));
    }

    public function documentos(): JsonResponse
    {
        return response()->json(DB::table('tbl_tipos_documento')->orderBy('id')->get(['id', 'descripcion']));
    }

    public function store(Request $request): JsonResponse
    {
        $registro = $this->modelo($request);
        $registro->activo = true;
        $this->guardar($request, $registro);

        return response()->json($registro, 201);
    }

    public function update(Request $request, int $tercero): JsonResponse
    {
        $registro = $this->modelo($request)->newQuery()->findOrFail($tercero);
        $this->guardar($request, $registro);

        return response()->json($registro);
    }

    private function guardar(Request $request, Model $registro): void
    {
        $tipo = $request->integer('tipo_documento');
        $unico = Rule::unique($registro->getTable(), 'documento')->where('tipo_documento', $tipo);
        if ($registro->exists) {
            $unico->ignore($registro->getKey());
        }

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'tipo_documento' => ['required', 'integer', Rule::exists('tbl_tipos_documento', 'id')],
            'documento' => [$tipo === 0 ? 'prohibited' : 'required', 'nullable', 'string', 'max:20', $unico],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'activo' => [$registro->exists ? 'sometimes' : 'prohibited', 'boolean'],
        ]) + ['documento' => null, 'telefono' => null, 'direccion' => null];

        try {
            $registro->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['documento' => 'Ese documento ya está registrado en este catálogo.']);
        }
    }

    private function modelo(Request $request): Model
    {
        return match ($request->route('catalogo')) {
            'clientes' => new Cliente,
            'proveedores' => new Proveedor,
        };
    }
}
