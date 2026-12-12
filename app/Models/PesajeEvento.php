<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PesajeEvento extends Model
{
    public $timestamps = false;

    protected $fillable = ['usuario_id', 'fecha', 'tipo', 'motivo'];

    protected $casts = ['fecha' => 'datetime'];
}
