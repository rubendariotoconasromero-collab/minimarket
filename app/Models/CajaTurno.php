<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CajaTurno extends Model
{
    protected $table = 'caja_turnos';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fondo_inicial' => 'float',
            'efectivo_esperado' => 'float',
            'efectivo_real' => 'float',
            'diferencia' => 'float',
            'total_ventas' => 'float',
            'activa' => 'boolean',
        ];
    }
}
