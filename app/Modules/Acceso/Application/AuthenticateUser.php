<?php

namespace App\Modules\Acceso\Application;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthenticateUser
{
    public function handle(string $username, string $password): ?User
    {
        return DB::transaction(function () use ($username, $password) {
            $user = User::where('nombre_usuario', $username)->lockForUpdate()->first();

            if (! $user?->activo || $user->bloqueado_hasta?->isFuture()) {
                return null;
            }

            if (! Hash::check($password, $user->getAuthPassword())) {
                $user->intentos = $user->bloqueado_hasta ? 1 : $user->intentos + 1;
                $user->bloqueado_hasta = $user->intentos >= config('access.max_attempts')
                    ? now()->addMinutes(config('access.lock_minutes'))
                    : null;
                $user->save();

                return null;
            }

            $user->intentos = 0;
            $user->bloqueado_hasta = null;

            if (Hash::needsRehash($user->getAuthPassword())) {
                $user->contrasena = Hash::make($password);
            }

            $user->save();

            return $user;
        }, 3);
    }
}
