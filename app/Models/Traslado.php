<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Traslado extends Model
{
    protected $table = 'traslados';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enviar_ahora' => 'boolean',
            'auto_recibir' => 'boolean',
        ];
    }
}
