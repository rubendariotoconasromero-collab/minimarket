<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditoAbono extends Model
{
    protected $table = 'creditos_abonos';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['monto' => 'float'];
    }
}
