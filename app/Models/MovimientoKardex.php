<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoKardex extends Model
{
    protected $table = 'movimientos_kardex';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'float',
            'stock_anterior' => 'float',
            'stock_nuevo' => 'float',
            'fecha_vencimiento' => 'date:Y-m-d',
        ];
    }
}
