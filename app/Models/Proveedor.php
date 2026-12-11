<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'disponible_global' => 'boolean',
            'activo' => 'boolean',
        ];
    }
}
