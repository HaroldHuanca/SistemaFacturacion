<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdministrator extends Command
{
    protected $signature = 'acceso:crear-administrador';

    protected $description = 'Crea la primera cuenta administradora de forma interactiva';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Ejecuta el comando en modo interactivo.');

            return self::FAILURE;
        }

        if (User::where('rol', User::ADMINISTRADOR)->exists()) {
            $this->error('Ya existe una cuenta administradora.');

            return self::FAILURE;
        }

        $data = [
            'nombre_usuario' => $this->ask('Nombre de usuario'),
            'correo' => $this->ask('Correo (opcional)'),
            'password' => $this->secret('Contraseña (12–128 caracteres)', false),
            'password_confirmation' => $this->secret('Repite la contraseña', false),
        ];

        $validator = Validator::make($data, [
            'nombre_usuario' => ['required', 'alpha_dash:ascii', 'max:50', 'unique:tbl_usuarios'],
            'correo' => ['nullable', 'email', 'max:254', 'unique:tbl_usuarios'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($data) {
            DB::table('tbl_roles')->lockForUpdate()->find(User::ADMINISTRADOR);

            if (User::where('rol', User::ADMINISTRADOR)->exists()) {
                return false;
            }

            $admin = new User([
                'nombre_usuario' => $data['nombre_usuario'],
                'correo' => $data['correo'],
                'contrasena' => Hash::make($data['password']),
            ]);
            $admin->rol = User::ADMINISTRADOR;
            $admin->save();

            return true;
        }, 3);

        if (! $created) {
            $this->error('Ya existe una cuenta administradora.');

            return self::FAILURE;
        }

        $this->info('Cuenta administradora creada.');

        return self::SUCCESS;
    }
}
