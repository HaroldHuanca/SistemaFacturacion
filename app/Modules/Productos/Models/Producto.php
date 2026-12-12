<?php

namespace App\Modules\Productos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $table = 'tbl_productos';

    public $timestamps = false;

    protected $fillable = ['codigo_interno', 'descripcion', 'id_categoria', 'id_unidad', 'afectacion', 'motivo_revision', 'activo'];

    protected $casts = ['activo' => 'boolean', 'precio_compra' => 'decimal:4'];

    public function presentaciones(): HasMany
    {
        return $this->hasMany(Presentacion::class, 'id_producto')->orderBy('id');
    }
}
