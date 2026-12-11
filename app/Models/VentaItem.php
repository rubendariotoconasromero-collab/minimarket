<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VentaItem extends Model
{
    protected $table = 'venta_items';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'float',
            'precio_unitario' => 'float',
            'costo_unitario' => 'float',
            'descuento' => 'float',
            'importe' => 'float',
        ];
    }
}
