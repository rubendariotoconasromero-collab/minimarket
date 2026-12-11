<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class DetallesController extends Controller
{
    public function cotizacion(int $id): JsonResponse
    {
        $cot = DB::table('cotizaciones')->where('id', $id)->first();
        if (! $cot) {
            return response()->json(['error' => 'Cotización no encontrada'], 404);
        }
        $cot->items = DB::table('cotizacion_items')->where('cotizacion_id', $id)->get();

        return response()->json($cot);
    }

    public function cotizacionesPendientes(): JsonResponse
    {
        $rows = DB::table('cotizaciones')
            ->select('id', 'folio', 'cliente_nombre', 'total', 'vence_at', 'estado')
            ->where('estado', 'pendiente')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json($rows);
    }

    public function compra(int $id): JsonResponse
    {
        $c = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'p.id', '=', 'c.proveedor_id')
            ->select('c.*', 'p.nombre as proveedor')
            ->where('c.id', $id)
            ->first();
        if (! $c) {
            return response()->json(['error' => 'Compra no encontrada'], 404);
        }
        $c->items = DB::table('compra_items as ci')
            ->join('productos as pr', 'pr.id', '=', 'ci.producto_id')
            ->select('ci.*', 'pr.descripcion')
            ->where('ci.compra_id', $id)
            ->get();

        return response()->json($c);
    }

    public function orden(int $id): JsonResponse
    {
        $o = DB::table('ordenes_compra as o')
            ->join('proveedores as p', 'p.id', '=', 'o.proveedor_id')
            ->select('o.*', 'p.nombre as proveedor')
            ->where('o.id', $id)
            ->first();
        if (! $o) {
            return response()->json(['error' => 'Orden no encontrada'], 404);
        }
        $o->items = DB::table('orden_items as oi')
            ->join('productos as pr', 'pr.id', '=', 'oi.producto_id')
            ->select('oi.*', 'pr.descripcion')
            ->where('oi.orden_id', $id)
            ->get();

        return response()->json($o);
    }

    public function traslado(int $id): JsonResponse
    {
        $t = DB::table('traslados')->where('id', $id)->first();
        if (! $t) {
            return response()->json(['error' => 'Traslado no encontrado'], 404);
        }
        $t->items = DB::table('traslado_items as ti')
            ->join('productos as pr', 'pr.id', '=', 'ti.producto_id')
            ->select('ti.*', 'pr.descripcion')
            ->where('ti.traslado_id', $id)
            ->get();

        return response()->json($t);
    }
}
