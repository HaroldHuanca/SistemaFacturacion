<?php

namespace App\Modules\Terceros\Models;

use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    protected $table = 'tbl_clientes';

    public $timestamps = false;

    protected $fillable = ['nombre', 'tipo_documento', 'documento', 'telefono', 'direccion', 'activo'];

    protected $casts = ['activo' => 'boolean', 'tipo_documento' => 'integer'];
}
