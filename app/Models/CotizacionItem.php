<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CotizacionItem extends Model
{
    protected $table = 'cotizacion_items';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'float',
            'precio_unitario' => 'float',
            'descuento' => 'float',
            'importe' => 'float',
        ];
    }
}
