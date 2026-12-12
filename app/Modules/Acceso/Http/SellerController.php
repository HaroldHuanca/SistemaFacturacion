<?php

namespace App\Modules\Acceso\Http;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SellerController
{
    public function index(): JsonResponse
    {
        return response()->json(
            User::where('rol', User::VENDEDOR)->orderBy('nombre_usuario')
                ->get(['id', 'nombre_usuario', 'correo', 'activo'])
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre_usuario' => ['required', 'alpha_dash:ascii', 'max:50', 'unique:tbl_usuarios'],
            'correo' => ['nullable', 'email', 'max:254', 'unique:tbl_usuarios'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
        ]);

        try {
            $seller = User::create([
                'nombre_usuario' => $data['nombre_usuario'],
                'correo' => $data['correo'] ?? null,
                'contrasena' => Hash::make($data['password']),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'nombre_usuario' => 'El nombre de usuario o el correo ya está en uso.',
            ]);
        }

        return response()->json($seller->only('id', 'nombre_usuario', 'correo', 'activo'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['activo' => ['required', 'boolean']]);

        return DB::transaction(function () use ($id, $data) {
            $seller = User::where('rol', User::VENDEDOR)->lockForUpdate()->findOrFail($id);
            $seller->activo = $data['activo'];

            $seller->save();

            return response()->json($seller->only('id', 'nombre_usuario', 'correo', 'activo'));
        });
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
        ]);

        DB::transaction(function () use ($id, $data) {
            $seller = User::where('rol', User::VENDEDOR)->lockForUpdate()->findOrFail($id);
            $seller->contrasena = Hash::make($data['password']);
            $seller->intentos = 0;
            $seller->bloqueado_hasta = null;
            $seller->save();
        });

        return response()->json(null, 204);
    }
}
