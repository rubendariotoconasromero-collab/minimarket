<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockLote extends Model
{
    protected $table = 'stock_lotes';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'float',
            'fecha_vencimiento' => 'date:Y-m-d',
        ];
    }
}
