<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    protected $table = 'clientes';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'limite_credito' => 'float',
            'saldo_actual' => 'float',
            'puntos' => 'int',
            'activo' => 'boolean',
        ];
    }
}
