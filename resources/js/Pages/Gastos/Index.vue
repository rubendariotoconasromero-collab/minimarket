<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    gastos: { type: Object, required: true },
    totalPeriodo: { type: Number, default: 0 },
    categorias: { type: Array, default: () => [] },
    usuarios: { type: Array, default: () => [] },
    filtros: { type: Object, required: true },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const fUsuario = ref(props.filtros.usuario_id ?? 0);
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fLimit = ref(props.filtros.limit ?? 10);

function filtrar() {
    router.get('/gastos', { usuario_id: fUsuario.value, desde: fDesde.value, hasta: fHasta.value, limit: fLimit.value }, { preserveState: true });
}

const mostrandoModal = ref(false);
const form = useForm({ categoria_id: '', concepto: '', monto: '', notas: '', afecta_caja: true });
function abrirNuevo() {
    form.reset();
    form.afecta_caja = true;
    mostrandoModal.value = true;
}
function pageUrl(n) {
    return '/gastos?' + new URLSearchParams({
        usuario_id: props.filtros.usuario_id ?? 0, desde: props.filtros.desde ?? '',
        hasta: props.filtros.hasta ?? '', limit: props.filtros.limit ?? 10, page: n,
    }).toString();
}
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Gastos</h1>
                <p class="text-sm text-blue-100">{{ money(props.totalPeriodo) }} en gastos del periodo</p>
            </div>
            <button type="button" class="ml-auto rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold hover:bg-orange-500" @click="abrirNuevo">+ Nuevo Gasto</button>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
            <select v-model="fLimit" :class="inputCls" style="width:auto" @change="filtrar">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </select>
            <select v-model="fUsuario" :class="inputCls" style="width:auto">
                <option :value="0">Todos los usuarios</option>
                <option v-for="u in props.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
            </select>
            <input v-model="fDesde" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
            <input v-model="fHasta" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">BUSCAR</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Usuario</th><th class="px-3 py-2">Categoría</th>
                        <th class="px-3 py-2">Concepto</th><th class="px-3 py-2">Notas</th><th class="px-3 py-2">Tipo</th>
                        <th class="px-3 py-2">Monto</th><th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="g in props.gastos.data" :key="g.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                        <td class="px-3 py-2">{{ new Date(g.created_at).toLocaleString('es-BO') }}</td>
                        <td class="px-3 py-2">{{ g.usuario }}</td>
                        <td class="px-3 py-2">{{ g.categoria || 'General' }}</td>
                        <td class="px-3 py-2 font-semibold">{{ g.concepto }}</td>
                        <td class="px-3 py-2">{{ g.notas || '—' }}</td>
                        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="g.afecta_caja ? 'bg-amber-500 text-slate-900' : 'bg-slate-500'">{{ g.afecta_caja ? 'Caja chica' : 'No afecta caja' }}</span></td>
                        <td class="px-3 py-2 font-bold text-red-400">{{ money(g.monto) }}</td>
                        <td class="px-3 py-2">
                            <Link :href="`/gastos/${g.id}`" method="delete" as="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Eliminar este gasto?') || $event.preventDefault()">✕</Link>
                        </td>
                    </tr>
                    <tr v-if="!props.gastos.data?.length"><td colspan="8" class="px-3 py-8 text-center text-slate-400">No hay gastos en este período</td></tr>
                </tbody>
            </table>
            <div class="flex items-center justify-end gap-2 px-4 py-3 text-sm text-slate-400">
                <span>Total Gastos: <b class="text-slate-100">{{ money(props.totalPeriodo) }}</b> · Página {{ props.gastos.current_page }} de {{ props.gastos.last_page }}</span>
                <Link v-if="props.gastos.prev_page_url" :href="pageUrl(props.gastos.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">«</Link>
                <Link v-if="props.gastos.next_page_url" :href="pageUrl(props.gastos.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">»</Link>
            </div>
        </div>

        <div v-if="mostrandoModal" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrandoModal = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Nuevo Gasto</h3>
                <form @submit.prevent="form.post('/gastos', { preserveScroll: true, onSuccess: () => { mostrandoModal = false; } })">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">Categoría</label>
                            <select v-model="form.categoria_id" :class="inputCls"><option value="">General</option><option v-for="c in props.categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option></select></div>
                        <div><label :class="lblCls">Monto *</label><input v-model="form.monto" type="number" step="any" min="0" required placeholder="0.00" :class="inputCls"></div>
                    </div>
                    <div class="mt-3"><label :class="lblCls">Concepto *</label><input v-model="form.concepto" type="text" required :class="inputCls"></div>
                    <div class="mt-3"><label :class="lblCls">Notas</label><input v-model="form.notas" type="text" :class="inputCls"></div>
                    <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="form.afecta_caja" type="checkbox" class="h-4 w-4 accent-orange-500"> Descontar de caja chica <span class="text-slate-400">(se resta del efectivo esperado al cerrar)</span></label>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrandoModal = false">Cancelar</button>
                        <button type="submit" :disabled="form.processing" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Registrar Gasto</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
