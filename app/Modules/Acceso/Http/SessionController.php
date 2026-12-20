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
            $sesion = $request->session();
            $ahora = now()->getTimestamp();
            $ventana = $ahora + (int) config('access.lock_minutes') * 60;
            $limite = (int) config('access.max_attempts');
            $nombre = mb_strtolower($data['nombre_usuario']);
            $previo = $sesion->get('intentos_acceso');
            if (($previo['nombre'] ?? null) !== $nombre || $previo['vence'] <= $ahora) {
                $previo = ['nombre' => $nombre, 'cantidad' => 0, 'vence' => $ventana];
            }
            if ($previo['cantidad'] < $limite) {
                $previo['cantidad']++;
                $previo['vence'] = $ventana;
            }
            $sesion->put('intentos_acceso', $previo);

            return response()->json([
                'message' => 'No se pudo iniciar sesión con esas credenciales.',
                'intentos_sesion' => $previo['cantidad'],
                'limite_intentos' => $limite,
                'reintentar_en' => $previo['cantidad'] === $limite ? $previo['vence'] - $ahora : 0,
            ], 401);
        }

        $guard = Auth::guard('web');
        $guard->login($user);
        $request->session()->regenerate(true);
        $request->session()->forget('intentos_acceso');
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
