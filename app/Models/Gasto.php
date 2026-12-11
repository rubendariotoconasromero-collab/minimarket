<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gasto extends Model
{
    protected $table = 'gastos';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['monto' => 'float', 'afecta_caja' => 'boolean'];
    }
}
