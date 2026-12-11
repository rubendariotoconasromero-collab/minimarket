<?php

namespace App\Support;

use App\Models\Sucursal;
use Illuminate\Support\Facades\DB;

class FolioService
{
    /**
     * Siguiente folio correlativo por sucursal y tipo (BR-04).
     * Llamar dentro de la transacción del caso de uso para serializar con el lock.
     */
    public function siguiente(string $prefijo, string $tabla, ?int $sucursalId = null, string $columnaSucursal = 'sucursal_id'): string
    {
        if ($sucursalId !== null) {
            // Lock de fila: serializa la asignación de folios de esta sucursal.
            Sucursal::query()->whereKey($sucursalId)->lockForUpdate()->first();
        }

        $query = DB::table($tabla);
        if ($sucursalId !== null) {
            $query->where($columnaSucursal, $sucursalId);
        }

        $n = ((int) $query->count()) + 1;

        return $prefijo . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }
}
