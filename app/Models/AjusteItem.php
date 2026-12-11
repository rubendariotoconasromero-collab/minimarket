<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AjusteItem extends Model
{
    protected $table = 'ajuste_items';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'stock_anterior' => 'float',
            'stock_nuevo' => 'float',
            'diferencia' => 'float',
        ];
    }
}
