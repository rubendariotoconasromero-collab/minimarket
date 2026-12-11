<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    historial: { type: Object, required: true },
    filtros: { type: Object, required: true },
    productosSelect: { type: Array, default: () => [] },
});

const fProducto = ref(props.filtros.producto_id ?? 0);
const fDesde = ref(props.filtros.hist_desde ?? '');
const fHasta = ref(props.filtros.hist_hasta ?? '');

function filtrar() {
    router.get('/inventario/historial', {
        producto_id: fProducto.value, hist_desde: fDesde.value, hist_hasta: fHasta.value,
    }, { preserveState: true });
}
function pageUrl(n) {
    const params = new URLSearchParams({
        producto_id: props.filtros.producto_id ?? 0,
        hist_desde: props.filtros.hist_desde ?? '', hist_hasta: props.filtros.hist_hasta ?? '', page: n,
    });
    return '/inventario/historial?' + params.toString();
}
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Historial de Movimientos</h1>
            <p class="text-sm text-blue-100">Kardex de la sucursal actual</p>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
            <select v-model="fProducto" class="w-auto max-w-xs rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5" @change="filtrar">
                <option :value="0">Todos los productos</option>
                <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
            </select>
            <input v-model="fDesde" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5">
            <input v-model="fHasta" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5">
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Filtrar</button>
            <Link href="/inventario" class="rounded-xl border border-slate-600 px-4 py-2.5 font-bold text-slate-100">← Existencias</Link>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Fecha / Hora</th><th class="px-3 py-2">Producto</th><th class="px-3 py-2">Operación</th>
                        <th class="px-3 py-2">Cambio</th><th class="px-3 py-2">Balance</th><th class="px-3 py-2">Motivo</th><th class="px-3 py-2">Responsable</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="h in props.historial.data" :key="h.id" class="border-b border-slate-700">
                        <td class="px-3 py-2">{{ new Date(h.created_at).toLocaleString('es-BO') }}</td>
                        <td class="px-3 py-2"><b>{{ h.producto }}</b> <span class="text-xs text-slate-400">{{ h.codigo_barras || '' }}</span></td>
                        <td class="px-3 py-2"><span class="rounded px-2 py-0.5 text-xs font-bold text-white" :class="Number(h.cantidad) < 0 ? 'bg-red-600' : 'bg-emerald-600'">{{ h.tipo }}</span></td>
                        <td class="px-3 py-2 font-bold">{{ h.cantidad }}</td>
                        <td class="px-3 py-2">{{ h.stock_anterior }} → <b>{{ h.stock_nuevo }}</b></td>
                        <td class="px-3 py-2">{{ h.motivo }} <span class="text-slate-400">{{ h.referencia }}</span></td>
                        <td class="px-3 py-2">{{ h.usuario ?? '' }}</td>
                    </tr>
                    <tr v-if="!props.historial.data?.length"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Sin movimientos para el filtro</td></tr>
                </tbody>
            </table>
            <div class="flex items-center justify-end gap-2 px-4 py-3 text-sm text-slate-400">
                <span>Página {{ props.historial.current_page }} de {{ props.historial.last_page }}</span>
                <Link v-if="props.historial.prev_page_url" :href="pageUrl(props.historial.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">«</Link>
                <Link v-if="props.historial.next_page_url" :href="pageUrl(props.historial.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">»</Link>
            </div>
        </div>
    </div>
</template>
