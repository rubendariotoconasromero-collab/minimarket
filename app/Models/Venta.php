<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Model
{
    protected $table = 'ventas';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['hash_solicitud', 'client_uuid'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'float', 'descuento' => 'float', 'iva_monto' => 'float',
            'total' => 'float', 'pago_recibido' => 'float', 'cambio' => 'float',
            'pago_efectivo' => 'float', 'pago_qr' => 'float',
            'pago_tarjeta' => 'float', 'pago_credito' => 'float',
            'puntos_usados' => 'int', 'puntos_ganados' => 'int',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(VentaItem::class, 'venta_id');
    }

    public function cajaTurno(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CajaTurno::class, 'caja_turno_id');
    }
}
