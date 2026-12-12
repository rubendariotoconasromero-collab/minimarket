<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Pesaje extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['client_uuid'];

    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
            'precio_kg' => 'decimal:2',
            'importe' => 'decimal:2',
        ];
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(PesajeEvento::class)->orderBy('id');
    }

    public function scopeConTicket(Builder $query): Builder
    {
        return $query->addSelect([
            'ticket_folio' => DB::table('venta_items as vi')->join('ventas as v', 'v.id', '=', 'vi.venta_id')
                ->whereColumn('vi.id', 'pesajes.venta_item_id')->select('v.folio'),
            'venta_estado' => DB::table('venta_items as vi')->join('ventas as v', 'v.id', '=', 'vi.venta_id')
                ->whereColumn('vi.id', 'pesajes.venta_item_id')->select('v.estado'),
            'devuelto' => DB::table('devoluciones')->whereColumn('venta_item_id', 'pesajes.venta_item_id')
                ->selectRaw('SUM(cantidad)'),
        ]);
    }
}
