<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Baja extends Model
{
    protected $table = 'bajas';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'float',
            'costo_unitario' => 'float',
            'monto_excedente_usado' => 'float',
        ];
    }
}
