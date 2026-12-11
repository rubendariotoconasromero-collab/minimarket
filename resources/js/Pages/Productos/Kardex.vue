<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, PackageSearch } from 'lucide-vue-next';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';

const props = defineProps({
    producto: { type: Object, required: true },
    movimientos: { type: Object, required: true },
});

const columnas = [
    { key: 'fecha', label: 'Fecha' },
    { key: 'tipo', label: 'Tipo' },
    { key: 'cantidad', label: 'Cantidad', align: 'right' },
    { key: 'anterior', label: 'Anterior', align: 'right' },
    { key: 'nuevo', label: 'Nuevo', align: 'right' },
    { key: 'motivo', label: 'Motivo' },
    { key: 'referencia', label: 'Ref.' },
    { key: 'vence', label: 'Vence' },
    { key: 'usuario', label: 'Usuario' },
];

function tono(tipo) {
    const t = String(tipo).toLowerCase();
    if (t.includes('entrada') || t.includes('compra')) return 'success';
    if (t.includes('salida') || t.includes('venta') || t.includes('baja')) return 'danger';
    return 'gray';
}
</script>

<template>
    <div>
        <PageHeader
            title="Kardex de movimientos"
            :subtitle="`${props.producto.descripcion} · ${props.producto.codigo_barras || 'sin código'}`"
            :icon="PackageSearch"
        >
            <template #actions>
                <Link href="/productos" class="volver"><ArrowLeft :size="16" /> Volver a productos</Link>
            </template>
        </PageHeader>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.movimientos.data" dense empty-title="Sin movimientos">
                <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                <template #cell-tipo="{ row }"><AppBadge :tone="tono(row.tipo)">{{ row.tipo }}</AppBadge></template>
                <template #cell-cantidad="{ row }">
                    <b class="num" :class="Number(row.cantidad) < 0 ? 'text-danger-text' : 'text-success-text'">{{ row.cantidad }}</b>
                </template>
                <template #cell-anterior="{ row }"><span class="num">{{ row.stock_anterior }}</span></template>
                <template #cell-nuevo="{ row }"><b class="num">{{ row.stock_nuevo }}</b></template>
                <template #cell-motivo="{ row }">{{ row.motivo }}</template>
                <template #cell-referencia="{ row }"><span class="muted">{{ row.referencia }}</span></template>
                <template #cell-vence="{ row }">{{ row.fecha_vencimiento ?? '—' }}</template>
                <template #cell-usuario="{ row }">{{ row.usuario ?? '' }}</template>
            </AppTable>
            <AppPagination
                v-if="props.movimientos.links?.length"
                :links="props.movimientos.links"
                :from="props.movimientos.from ?? 0"
                :to="props.movimientos.to ?? 0"
                :total="props.movimientos.total ?? 0"
            />
        </section>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.volver {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px;
    border: 1px solid var(--line-strong); border-radius: 10px;
    color: var(--fg); font-size: 13px; font-weight: 700; text-decoration: none; background: var(--surface);
}
.volver:hover { background: var(--surface-2); text-decoration: none; }
.muted { color: var(--muted); }
.num { font-variant-numeric: tabular-nums; }
</style>
