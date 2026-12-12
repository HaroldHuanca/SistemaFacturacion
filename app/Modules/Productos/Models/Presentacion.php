<?php

namespace App\Modules\Productos\Models;

use Illuminate\Database\Eloquent\Model;

class Presentacion extends Model
{
    protected $table = 'tbl_presentaciones';

    public $timestamps = false;

    protected $fillable = ['nombre', 'codigo_barras', 'factor_conversion', 'precio_venta', 'activo'];

    protected $casts = ['activo' => 'boolean', 'factor_conversion' => 'decimal:3', 'precio_venta' => 'decimal:4'];
}
