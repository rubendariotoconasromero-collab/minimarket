<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cotizacion extends Model
{
    protected $table = 'cotizaciones';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'descuento_global' => 'float',
            'subtotal' => 'float',
            'total' => 'float',
            'vigencia_dias' => 'int',
            'vence_at' => 'date:Y-m-d',
        ];
    }
}
