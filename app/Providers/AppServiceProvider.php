<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('gestionar-vendedores', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('anular-venta-individual', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('configurar-voz-caja', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('gestionar-lectores', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('gestionar-configuracion-fiscal', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('gestionar-impresoras', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('administrar-terceros', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('gestionar-compras', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('ajustar-inventario', fn (User $user) => $user->rol === User::ADMINISTRADOR);
        Gate::define('gestionar-productos', fn (User $user) => $user->rol === User::ADMINISTRADOR);
    }
}
