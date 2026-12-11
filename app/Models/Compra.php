<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Compra extends Model
{
    protected $table = 'compras';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['total' => 'float'];
    }
}
