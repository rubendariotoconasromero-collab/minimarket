<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $table = 'productos';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'precio_costo' => 'float',
            'precio_venta' => 'float',
            'precio_mayoreo' => 'float',
            'usa_inventario' => 'boolean',
            'usa_vencimiento' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function componentes(): HasMany
    {
        return $this->hasMany(ProductoComponente::class, 'paquete_id');
    }

    public function preciosExtra(): HasMany
    {
        return $this->hasMany(ProductoPrecioExtra::class, 'producto_id');
    }
}
