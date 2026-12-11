<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    deudores: { type: Array, required: true },
    clientes: { type: Array, default: () => [] },
    filtroCliente: { type: Number, default: 0 },
    totalCreditos: { type: Number, default: 0 },
    totalPagado: { type: Number, default: 0 },
    pendiente: { type: Number, default: 0 },
    activos: { type: Number, default: 0 },
    abonosRecientes: { type: Array, default: () => [] },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

const filtro = ref(props.filtroCliente ?? 0);
const mostrandoAbono = ref(false);
const abonoClienteNombre = ref('');
const form = useForm({ cliente_id: '', monto: '', metodo_pago: 'efectivo', referencia: '' });

function filtrar() {
    router.get('/creditos', { cliente: filtro.value }, { preserveState: true });
}
function abrirAbono(c) {
    form.cliente_id = c.id;
    form.monto = c.saldo_actual;
    form.metodo_pago = 'efectivo';
    form.referencia = '';
    form.clearErrors();
    abonoClienteNombre.value = c.nombre;
    mostrandoAbono.value = true;
}
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Créditos</h1>
            <p class="text-sm text-blue-100">Cuentas por cobrar y abonos de clientes</p>
        </div>

        <div class="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-700 bg-white/15 p-4"><div class="text-xs font-bold uppercase text-blue-100">Total Créditos</div><div class="mt-1 text-2xl font-bold">{{ money(props.totalCreditos) }}</div></div>
            <div class="rounded-2xl border border-slate-700 bg-white/15 p-4"><div class="text-xs font-bold uppercase text-blue-100">Total Pagado</div><div class="mt-1 text-2xl font-bold text-emerald-400">{{ money(props.totalPagado) }}</div></div>
            <div class="rounded-2xl border border-slate-700 bg-white/15 p-4"><div class="text-xs font-bold uppercase text-blue-100">Pendiente</div><div class="mt-1 text-2xl font-bold text-red-400">{{ money(props.pendiente) }}</div></div>
            <div class="rounded-2xl border border-slate-700 bg-white/15 p-4"><div class="text-xs font-bold uppercase text-slate-400">Créditos Activos</div><div class="mt-1 text-2xl font-bold">{{ props.activos }}</div><div class="text-xs text-slate-400">clientes con saldo</div></div>
        </div>

        <div class="mb-4 flex items-center gap-2">
            <select v-model="filtro" class="w-auto max-w-xs rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100" @change="filtrar">
                <option :value="0">Todos los clientes</option>
                <option v-for="c in props.clientes" :key="c.id" :value="c.id">{{ c.nombre }}{{ Number(c.saldo_actual) > 0 ? ' — ' + money(c.saldo_actual) : '' }}</option>
            </select>
            <button type="button" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white" @click="filtrar">Filtrar</button>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Ticket</th><th class="px-3 py-2">Cliente</th><th class="px-3 py-2">Fecha</th>
                        <th class="px-3 py-2">Total Crédito</th><th class="px-3 py-2">Pagado</th><th class="px-3 py-2">Saldo</th>
                        <th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in props.deudores" :key="c.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                        <td class="px-3 py-2">{{ c.ultimo_folio || '—' }}</td>
                        <td class="px-3 py-2"><b>{{ c.nombre }}</b><br><span class="text-xs text-slate-400">Límite {{ money(c.limite_credito) }}</span></td>
                        <td class="px-3 py-2">{{ c.ultima_fecha ? new Date(c.ultima_fecha).toLocaleDateString('es-BO') : '—' }}</td>
                        <td class="px-3 py-2">{{ money(Number(c.saldo_actual) + Number(c.total_pagado || 0)) }}</td>
                        <td class="px-3 py-2 text-emerald-400">{{ money(c.total_pagado || 0) }}</td>
                        <td class="px-3 py-2 font-bold" :class="Number(c.saldo_actual) > 0 ? 'text-red-400' : 'text-emerald-400'">{{ money(c.saldo_actual) }}</td>
                        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="Number(c.saldo_actual) > 0 ? 'bg-amber-500 text-slate-900' : 'bg-emerald-600'">{{ Number(c.saldo_actual) > 0 ? 'Pendiente' : 'Pagado' }}</span></td>
                        <td class="px-3 py-2">
                            <button v-if="Number(c.saldo_actual) > 0" type="button" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white" @click="abrirAbono(c)">💵 Abonar</button>
                        </td>
                    </tr>
                    <tr v-if="!props.deudores.length"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Sin créditos pendientes ✔</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="props.abonosRecientes.length" class="mt-5 overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800 p-4">
            <h3 class="mb-3 font-semibold">Abonos recientes</h3>
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Fecha</th><th class="px-2 py-2">Cliente</th><th class="px-2 py-2">Método</th><th class="px-2 py-2">Referencia</th><th class="px-2 py-2">Monto</th></tr></thead>
                <tbody>
                    <tr v-for="a in props.abonosRecientes" :key="a.id" class="border-b border-slate-700">
                        <td class="px-2 py-2">{{ new Date(a.created_at).toLocaleString('es-BO') }}</td>
                        <td class="px-2 py-2">{{ a.cliente }}</td><td class="px-2 py-2">{{ a.metodo_pago }}</td>
                        <td class="px-2 py-2">{{ a.referencia || '—' }}</td>
                        <td class="px-2 py-2 font-bold text-emerald-400">{{ money(a.monto) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="mostrandoAbono" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrandoAbono = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Registrar Abono — {{ abonoClienteNombre }}</h3>
                <form @submit.prevent="form.post('/creditos/abonos', { onSuccess: () => { mostrandoAbono = false; } })">
                    <div class="mb-3"><label :class="lblCls">Monto</label><input v-model="form.monto" type="number" step="any" min="0" required :class="inputCls"><p v-if="form.errors.monto" class="mt-1 text-sm text-red-400">{{ form.errors.monto }}</p></div>
                    <div class="mb-3"><label :class="lblCls">Método de pago</label>
                        <select v-model="form.metodo_pago" :class="inputCls">
                            <option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option>
                            <option value="transferencia">Transferencia</option><option value="qr">QR (Automatizado)</option>
                        </select></div>
                    <p v-if="form.metodo_pago === 'qr'" class="mb-3 text-xs text-slate-400">QR local simulado: el abono se registra como pagado (sin pasarela bancaria real).</p>
                    <div class="mb-3"><label :class="lblCls">Referencia (opcional)</label><input v-model="form.referencia" type="text" placeholder="Nro de operación…" :class="inputCls"></div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrandoAbono = false">Cancelar</button>
                        <button type="submit" :disabled="form.processing" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Registrar Abono</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
