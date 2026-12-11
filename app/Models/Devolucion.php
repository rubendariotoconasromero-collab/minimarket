<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Devolucion extends Model
{
    protected $table = 'devoluciones';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['cantidad' => 'float', 'monto' => 'float'];
    }
}
