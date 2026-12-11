<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductoPrecioExtra extends Model
{
    protected $table = 'producto_precios_extra';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'multiplicador' => 'float',
            'precio' => 'float',
        ];
    }
}
