<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QrPago extends Model
{
    protected $table = 'qr_pagos';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['monto' => 'float'];
    }
}
