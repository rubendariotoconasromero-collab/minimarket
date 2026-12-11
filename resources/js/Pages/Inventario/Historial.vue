<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, History } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';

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

const columnas = [
    { key: 'fecha', label: 'Fecha / hora' },
    { key: 'producto', label: 'Producto' },
    { key: 'tipo', label: 'Operación' },
    { key: 'cantidad', label: 'Cambio', align: 'right' },
    { key: 'balance', label: 'Balance', align: 'right' },
    { key: 'motivo', label: 'Motivo' },
    { key: 'usuario', label: 'Responsable' },
];
const links = computed(() => {
    const l = [];
    if (props.historial.prev_page_url) l.push({ url: pageUrl(props.historial.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(props.historial.current_page ?? 1), active: true });
    if (props.historial.next_page_url) l.push({ url: pageUrl(props.historial.current_page + 1), label: 'Siguiente' });
    return l;
});
</script>

<template>
    <div>
        <PageHeader title="Historial de movimientos" subtitle="Kardex de la sucursal actual" :icon="History">
            <template #actions>
                <Link href="/inventario" class="volver"><ArrowLeft :size="16" /> Existencias</Link>
            </template>
        </PageHeader>

        <FilterBar as-form @submit="filtrar">
            <AppSelect v-model="fProducto" class="filtro-prod" aria-label="Producto" @change="filtrar">
                <option :value="0">Todos los productos</option>
                <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
            </AppSelect>
            <AppInput v-model="fDesde" type="date" class="filtro-fecha" aria-label="Desde" />
            <AppInput v-model="fHasta" type="date" class="filtro-fecha" aria-label="Hasta" />
            <AppButton type="submit">Filtrar</AppButton>
        </FilterBar>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.historial.data" dense empty-title="Sin movimientos para el filtro">
                <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                <template #cell-producto="{ row }">
                    <b>{{ row.producto }}</b> <span class="muted text-xs">{{ row.codigo_barras || '' }}</span>
                </template>
                <template #cell-tipo="{ row }">
                    <AppBadge :tone="Number(row.cantidad) < 0 ? 'danger' : 'success'">{{ row.tipo }}</AppBadge>
                </template>
                <template #cell-cantidad="{ row }"><b class="num">{{ row.cantidad }}</b></template>
                <template #cell-balance="{ row }"><span class="num">{{ row.stock_anterior }} → <b>{{ row.stock_nuevo }}</b></span></template>
                <template #cell-motivo="{ row }">{{ row.motivo }} <span class="muted text-xs">{{ row.referencia }}</span></template>
                <template #cell-usuario="{ row }">{{ row.usuario ?? '' }}</template>
            </AppTable>
            <AppPagination :links="links" :from="props.historial.from ?? 0" :to="props.historial.to ?? 0" :total="props.historial.total ?? 0" />
        </section>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.filtro-prod { width: 260px; }
.filtro-fecha { width: 165px; }
.volver {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px;
    border: 1px solid var(--line-strong); border-radius: 10px; color: var(--fg);
    font-size: 13px; font-weight: 700; text-decoration: none; background: var(--surface);
}
.volver:hover { background: var(--surface-2); text-decoration: none; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
</style>
