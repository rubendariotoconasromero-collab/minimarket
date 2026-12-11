<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductoComponente extends Model
{
    protected $table = 'producto_componentes';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cantidad' => 'float'];
    }
}
