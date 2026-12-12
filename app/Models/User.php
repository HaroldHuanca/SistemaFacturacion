<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['nombre_usuario', 'correo', 'contrasena'])]
#[Hidden(['contrasena'])]
class User extends Authenticatable
{
    public const ADMINISTRADOR = 1;

    public const VENDEDOR = 2;

    protected $table = 'tbl_usuarios';

    public $timestamps = false;

    protected $attributes = [
        'rol' => self::VENDEDOR,
        'activo' => true,
    ];

    public function getAuthPasswordName(): string
    {
        return 'contrasena';
    }

    protected function casts(): array
    {
        return [
            'rol' => 'integer',
            'activo' => 'boolean',
            'bloqueado_hasta' => 'datetime',
            'contrasena' => 'hashed',
        ];
    }
}
