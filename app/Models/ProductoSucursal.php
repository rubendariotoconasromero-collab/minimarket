<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductoSucursal extends Model
{
    protected $table = 'producto_sucursal';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'stock' => 'float',
            'minimo' => 'float',
            'maximo' => 'float',
            'fecha_vencimiento' => 'date:Y-m-d',
        ];
    }
}
