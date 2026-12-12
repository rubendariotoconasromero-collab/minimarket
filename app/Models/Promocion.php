<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Promocion extends Model
{
    protected $table = 'promociones';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'valor' => 'float',
            'activa' => 'boolean',
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
        ];
    }

    public function scopeVigentes(Builder $query): Builder
    {
        $hoy = now()->toDateString();

        return $query->where('activa', true)
            ->where(fn ($w) => $w->whereNull('fecha_inicio')->orWhereDate('fecha_inicio', '<=', $hoy))
            ->where(fn ($w) => $w->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $hoy))
            ->orderByDesc('id');
    }

    public function aplicaHoy(): bool
    {
        $hoy = now()->toDateString();

        return $this->activa
            && (! $this->fecha_inicio || $this->fecha_inicio->toDateString() <= $hoy)
            && (! $this->fecha_fin || $this->fecha_fin->toDateString() >= $hoy);
    }

    public function precioConPromocion(float $precio): float
    {
        if (! $this->aplicaHoy()) {
            return $precio;
        }

        $nuevo = $this->tipo === 'porcentaje'
            ? $precio * (1 - (float) $this->valor / 100)
            : max(0.0, $precio - (float) $this->valor);

        return round($nuevo, 2);
    }
}
