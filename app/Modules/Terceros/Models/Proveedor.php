<?php

namespace App\Modules\Terceros\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'tbl_proveedores';

    public $timestamps = false;

    protected $fillable = ['nombre', 'tipo_documento', 'documento', 'telefono', 'direccion', 'activo'];

    protected $casts = ['activo' => 'boolean', 'tipo_documento' => 'integer'];
}
