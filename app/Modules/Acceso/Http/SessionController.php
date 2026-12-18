<?php

namespace App\Modules\Acceso\Http;

use App\Modules\Acceso\Application\AuthenticateUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionController
{
    public function token(Request $request): JsonResponse
    {
        return response()->json(['csrf_token' => $request->session()->token()]);
    }

    public function store(Request $request, AuthenticateUser $authenticate): JsonResponse
    {
        $data = $request->validate([
            'nombre_usuario' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = $authenticate->handle($data['nombre_usuario'], $data['password']);

        if (! $user) {
            return response()->json(['message' => 'No se pudo iniciar sesión con esas credenciales.'], 401);
        }

        $guard = Auth::guard('web');
        $guard->login($user);
        $request->session()->regenerate(true);
        $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));

        return response()->json([
            'usuario' => $user->only('id', 'nombre_usuario', 'rol'),
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['usuario' => $request->user()->only('id', 'nombre_usuario', 'rol')]);
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['csrf_token' => $request->session()->token()]);
    }
}
