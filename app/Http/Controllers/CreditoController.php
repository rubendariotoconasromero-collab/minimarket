<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\CreditoAbono;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CreditoController extends Controller
{
    public function index(Request $request): Response
    {
        $filtro = (int) $request->query('cliente', 0);

        $query = DB::table('clientes as c')
            ->select(
                'c.*',
                DB::raw('(SELECT COALESCE(SUM(monto),0) FROM creditos_abonos a WHERE a.cliente_id = c.id) as total_pagado'),
                DB::raw('(SELECT folio FROM ventas v WHERE v.cliente_id = c.id AND v.pago_credito > 0 ORDER BY v.id DESC LIMIT 1) as ultimo_folio'),
                DB::raw('(SELECT MAX(created_at) FROM ventas v WHERE v.cliente_id = c.id AND v.pago_credito > 0) as ultima_fecha')
            )
            ->where('c.activo', true)
            ->orderByDesc('c.saldo_actual')
            ->orderBy('c.nombre');

        $todos = (clone $query)->get();

        if ($filtro > 0) {
            $query->where('c.id', $filtro);
        }
        $deudores = $query->get()->filter(fn ($c) => (float) $c->saldo_actual > 0 || $filtro > 0)->values();

        $abonosRecientes = DB::table('creditos_abonos as a')
            ->join('clientes as c', 'c.id', '=', 'a.cliente_id')
            ->select('a.*', 'c.nombre as cliente')
            ->orderByDesc('a.id')
            ->limit(15)
            ->get();

        return Inertia::render('Creditos/Index', [
            'deudores' => $deudores,
            'clientes' => Cliente::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'saldo_actual', 'limite_credito']),
            'filtroCliente' => $filtro,
            'totalCreditos' => round($todos->sum(fn ($c) => (float) $c->saldo_actual + (float) $c->total_pagado), 2),
            'totalPagado' => round($todos->sum(fn ($c) => (float) $c->total_pagado), 2),
            'pendiente' => round($todos->sum(fn ($c) => (float) $c->saldo_actual), 2),
            'activos' => $todos->filter(fn ($c) => (float) $c->saldo_actual > 0)->count(),
            'abonosRecientes' => $abonosRecientes,
        ]);
    }

    public function abonar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'cliente_id' => ['required', 'exists:clientes,id'],
            'monto' => ['required', 'numeric', 'gt:0'],
            'metodo_pago' => ['required', 'in:efectivo,tarjeta,transferencia,qr'],
            'referencia' => ['nullable', 'string', 'max:80'],
        ]);

        $cliente = Cliente::findOrFail($datos['cliente_id']);
        $monto = (float) $datos['monto'];

        if ($monto > (float) $cliente->saldo_actual + 0.009) {
            throw ValidationException::withMessages([
                'monto' => 'El abono supera el saldo del cliente (Bs ' . number_format((float) $cliente->saldo_actual, 2) . ')',
            ]);
        }

        DB::transaction(function () use ($cliente, $monto, $datos, $request) {
            CreditoAbono::create([
                'cliente_id' => $cliente->id,
                'monto' => $monto,
                'metodo_pago' => $datos['metodo_pago'],
                'referencia' => $datos['referencia'] ?? '',
                'usuario_id' => $request->user()->id,
            ]);
            $cliente->update(['saldo_actual' => round((float) $cliente->saldo_actual - $monto, 2)]);
        });

        $extra = $datos['metodo_pago'] === 'qr' ? ' (QR simulado local)' : '';

        return back()->with('success', 'Abono registrado: Bs ' . number_format($monto, 2) . $extra);
    }
}
