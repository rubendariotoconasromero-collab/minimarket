<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdenCompra extends Model
{
    protected $table = 'ordenes_compra';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['total' => 'float'];
    }
}
