<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link } from '@inertiajs/vue3';
import { Boxes, Download, History, Plus, SlidersHorizontal } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppRadioGroup from '../../Components/ui/AppRadioGroup.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';

const props = defineProps({
    existencias: { type: Object, required: true },
    lotesPorProducto: { type: Object, default: () => ({}) },
    valorTotalCosto: { type: Number, default: 0 },
    totalProductos: { type: Number, default: 0 },
    stockBajo: { type: Number, default: 0 },
    view: { type: String, default: 'principal' },
    filtros: { type: Object, required: true },
    departamentos: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    productosSelect: { type: Array, default: () => [] },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtCant = (n) => String(Number(n || 0));

const fQ = ref(props.filtros.q ?? '');
const fDepto = ref(props.filtros.departamento_id ?? 0);
const fProv = ref(props.filtros.proveedor_id ?? 0);
const fLimit = ref(props.filtros.limit ?? 10);

function aplicarFiltros() {
    router.get('/inventario', {
        view: props.view, filter: props.filtros.filter ?? '',
        q: fQ.value, departamento_id: fDepto.value, proveedor_id: fProv.value, limit: fLimit.value,
    }, { preserveState: true, replace: true });
}
function pageUrl(n) {
    const params = new URLSearchParams({
        view: props.view, filter: props.filtros.filter ?? '', q: props.filtros.q ?? '',
        departamento_id: props.filtros.departamento_id ?? 0, proveedor_id: props.filtros.proveedor_id ?? 0,
        limit: props.filtros.limit ?? 10, page: n,
    });
    return '/inventario?' + params.toString();
}

function estadoDe(p) {
    if (!p.usa_inventario) return { label: 'Sin control', tone: 'gray' };
    const stock = Number(p.stock ?? 0);
    if (stock <= 0) return { label: 'Agotado', tone: 'danger' };
    if (stock <= Number(p.minimo ?? 0)) return { label: 'Bajo', tone: 'danger' };
    return { label: 'Disponible', tone: 'success' };
}
function lotesDe(id) { return props.lotesPorProducto[id] ?? []; }

const tabs = computed(() => [
    { value: 'principal', label: 'Existencias', href: '/inventario' },
    { value: 'ajustes', label: 'Ajuste masivo', href: '/inventario?view=ajustes' },
    { value: 'historial', label: 'Historial', href: '/inventario/historial' },
]);

const columnas = [
    { key: 'codigo', label: 'Código' },
    { key: 'descripcion', label: 'Descripción' },
    { key: 'stock', label: 'Stock', align: 'right' },
    { key: 'vence', label: 'Próx. vence' },
    { key: 'minimo', label: 'Mínimo', align: 'right' },
    { key: 'maximo', label: 'Máximo', align: 'right' },
    { key: 'estado', label: 'Estado' },
    { key: 'costo', label: 'P. costo', align: 'right' },
    { key: 'valor', label: 'Valor total', align: 'right' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const linksPaginacion = computed(() => {
    const l = [];
    if (props.existencias.prev_page_url) l.push({ url: pageUrl(props.existencias.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(props.existencias.current_page ?? 1), active: true });
    if (props.existencias.next_page_url) l.push({ url: pageUrl(props.existencias.current_page + 1), label: 'Siguiente' });
    return l;
});

// ---------- Modal movimiento ----------
const mostrandoMovimiento = ref(false);
const movForm = useForm({ producto_id: '', tipo: 'entrada', cantidad: 1, fecha_vencimiento: '', motivo: '' });
const productoMov = computed(() => props.productosSelect.find((p) => p.id === Number(movForm.producto_id)));

function abrirMovimiento(producto) {
    movForm.clearErrors();
    movForm.producto_id = producto?.id ?? '';
    movForm.tipo = 'entrada';
    movForm.cantidad = 1;
    movForm.fecha_vencimiento = '';
    movForm.motivo = '';
    mostrandoMovimiento.value = true;
}
function guardarMovimiento() {
    movForm.post('/inventario/movimientos', { preserveScroll: true, onSuccess: () => { mostrandoMovimiento.value = false; } });
}

// ---------- Ajuste masivo ----------
const ajusteForm = useForm({ cantidades: {}, fecha_vencimiento: '' });
function inicializarCantidades() {
    const c = {};
    (props.existencias.data ?? []).forEach((p) => { c[p.id] = p.stock; });
    ajusteForm.cantidades = c;
}
watch(() => props.existencias, inicializarCantidades, { immediate: true });
function dejarEnCero() {
    Object.keys(ajusteForm.cantidades).forEach((k) => { ajusteForm.cantidades[k] = 0; });
}
</script>

<template>
    <div>
        <PageHeader
            title="Inventario"
            :subtitle="`Valor total costo ${money(props.valorTotalCosto)} · ${props.totalProductos} productos · ${props.stockBajo} bajo mínimo`"
            :icon="Boxes"
        >
            <template #actions>
                <AppButton as="link" href="/inventario?filter=low_stock" variant="secondary" size="sm">Ver bajos</AppButton>
                <AppButton variant="success" size="sm" :icon="Plus" @click="abrirMovimiento()">Agregar inventario</AppButton>
                <AppButton as="link" href="/ajustes-inventario" variant="secondary" size="sm" :icon="SlidersHorizontal">Ajustes</AppButton>
                <AppButton as="link" href="/inventario/historial" variant="secondary" size="sm" :icon="History">Historial</AppButton>
                <AppButton as="a" href="/inventario/exportar" variant="secondary" size="sm" :icon="Download">Excel</AppButton>
            </template>
        </PageHeader>

        <AppTabs mode="url" :model-value="props.view" :tabs="tabs" />

        <div v-if="props.filtros.filter" class="filtro-chip">
            <AppBadge tone="warning">Filtro: {{ props.filtros.filter }}</AppBadge>
        </div>

        <FilterBar as-form @submit="aplicarFiltros">
            <AppInput v-model="fQ" type="text" aria-label="Buscar productos" placeholder="Buscar código o producto…" class="filtro-q" />
            <AppSelect v-model="fDepto" class="filtro-sel" aria-label="Departamento" @change="aplicarFiltros">
                <option :value="0">Todos los departamentos</option>
                <option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
            </AppSelect>
            <AppSelect v-model="fProv" class="filtro-sel" aria-label="Proveedor" @change="aplicarFiltros">
                <option :value="0">Todos los proveedores</option>
                <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
            </AppSelect>
            <AppSelect v-model="fLimit" class="filtro-mini" aria-label="Resultados por página" @change="aplicarFiltros">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </AppSelect>
            <AppButton type="submit">Buscar</AppButton>
        </FilterBar>

        <form v-if="props.view === 'ajustes'" @submit.prevent="ajusteForm.post('/inventario/ajuste-masivo', { preserveScroll: true })">
            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Ajuste masivo de productos</h3>
                    <AppField label="Fecha de lote (entradas)">
                        <AppInput v-model="ajusteForm.fecha_vencimiento" type="date" class="w-44" />
                    </AppField>
                    <AppButton type="button" variant="secondary" size="sm" @click="dejarEnCero">Dejar en 0</AppButton>
                    <AppButton type="submit" variant="danger" size="sm">Procesar ajuste</AppButton>
                </div>
                <div class="overflow-x-auto">
                    <table class="tabla-simple">
                        <thead><tr><th>Código</th><th>Descripción</th><th class="right">Stock actual</th><th>Nuevo stock</th></tr></thead>
                        <tbody>
                            <tr v-for="p in props.existencias.data" :key="p.id">
                                <td class="muted">{{ p.codigo_barras || '—' }}</td>
                                <td class="bold">{{ p.descripcion }}</td>
                                <td class="right num">{{ fmtCant(p.stock) }}<span v-if="p.stock_calculado" class="muted text-xs"> (según componentes)</span></td>
                                <td><AppInput v-model="ajusteForm.cantidades[p.id]" type="number" step="any" min="0" class="w-32" :aria-label="`Nuevo stock de ${p.descripcion}`" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="muted text-xs mt-2">Edita el nuevo stock total (se ajusta FEFO por lotes si el producto vence). Los sin cambio se ignoran.</p>
            </section>
        </form>

        <section v-else class="card">
            <AppTable :columns="columnas" :rows="props.existencias.data" dense empty-title="Sin productos para el filtro">
                <template #cell-codigo="{ row }"><span class="muted">{{ row.codigo_barras || '—' }}</span></template>
                <template #cell-descripcion="{ row }">
                    <div class="desc-cell">
                        <span class="bold">{{ row.descripcion }}</span>
                        <AppBadge v-if="row.tipo_venta === 'granel'" tone="info">kg</AppBadge>
                        <AppBadge v-if="row.tipo_venta === 'paquete'" tone="brand">Paquete</AppBadge>
                    </div>
                    <div v-if="lotesDe(row.id).length" class="lotes">
                        <span v-for="l in lotesDe(row.id)" :key="l.id" class="lote">
                            {{ new Date(l.fecha_vencimiento + 'T00:00:00').toLocaleDateString('es-BO') }}: {{ fmtCant(l.cantidad) }}
                        </span>
                    </div>
                </template>
                <template #cell-stock="{ row }"><b class="num">{{ fmtCant(row.stock) }}</b><span v-if="row.stock_calculado" class="muted text-xs"> (según componentes)</span></template>
                <template #cell-vence="{ row }">
                    <span :class="{ 'text-danger-text bold': row.proximo_vencimiento && row.proximo_vencimiento < new Date().toISOString().slice(0,10) }">
                        {{ row.proximo_vencimiento ? new Date(row.proximo_vencimiento + 'T00:00:00').toLocaleDateString('es-BO') : '—' }}
                    </span>
                </template>
                <template #cell-minimo="{ row }"><span class="num">{{ fmtCant(row.minimo) }}</span></template>
                <template #cell-maximo="{ row }"><span class="num">{{ fmtCant(row.maximo) }}</span></template>
                <template #cell-estado="{ row }"><StatusBadge :tone="estadoDe(row).tone" :label="estadoDe(row).label" /></template>
                <template #cell-costo="{ row }"><span class="num">{{ money(row.precio_costo) }}</span></template>
                <template #cell-valor="{ row }"><b class="num">{{ money(Number(row.stock ?? 0) * Number(row.precio_costo ?? 0)) }}</b></template>
                <template #cell-acciones="{ row }">
                    <span class="acciones">
                        <AppButton variant="secondary" size="sm" @click="abrirMovimiento(row)">Ajustar stock</AppButton>
                        <AppButton as="link" :href="`/inventario/historial?producto_id=${row.id}`" variant="secondary" size="sm">Ver historial</AppButton>
                    </span>
                </template>
            </AppTable>
            <AppPagination :links="linksPaginacion" :from="props.existencias.from ?? 0" :to="props.existencias.to ?? 0" :total="props.existencias.total ?? 0" />
        </section>

        <AppModal v-model="mostrandoMovimiento" title="Gestionar movimientos — ajustar stock" size="sm">
            <form id="mov-form" @submit.prevent="guardarMovimiento">
                <AppField label="Producto" class="mb-3" :error="movForm.errors.producto_id">
                    <AppSelect v-model="movForm.producto_id" required>
                        <option value="">— Seleccionar —</option>
                        <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
                    </AppSelect>
                </AppField>
                <AppField label="Operación" class="mb-3">
                    <AppRadioGroup
                        v-model="movForm.tipo" name="tipo-movimiento"
                        :options="[{ value: 'entrada', label: 'Entrada (+)' }, { value: 'salida', label: 'Salida (−)' }]"
                    />
                </AppField>
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Cantidad" :error="movForm.errors.cantidad">
                        <AppInput v-model="movForm.cantidad" type="number" step="any" min="0" required />
                    </AppField>
                    <AppField label="Fecha vencimiento (lote)" :error="movForm.errors.fecha_vencimiento">
                        <AppInput v-model="movForm.fecha_vencimiento" type="date" />
                        <span v-if="productoMov?.usa_vencimiento && movForm.tipo === 'entrada'" class="muted text-xs">Obligatoria: controla vencimiento por lotes.</span>
                    </AppField>
                </div>
                <AppField label="Motivo del ajuste" class="mt-3">
                    <AppInput v-model="movForm.motivo" type="text" placeholder="Motivo" />
                </AppField>
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrandoMovimiento = false">Cancelar</AppButton>
                <AppButton type="submit" form="mov-form" :loading="movForm.processing">Procesar ajuste</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.card-head { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
.card-title { margin: 0; font-size: 15px; font-weight: 700; flex: 1; }
.filtro-chip { margin: -6px 0 10px; }
.filtro-q { min-width: 220px; flex: 1 1 240px; }
.filtro-sel { width: 185px; }
.filtro-mini { width: 110px; }
.tabla-simple { width: 100%; border-collapse: collapse; font-size: 13px; }
.tabla-simple th { text-align: left; padding: 8px 10px; font-size: 11px; text-transform: uppercase; color: var(--muted); border-bottom: 1px solid var(--line); background: var(--surface-2); }
.tabla-simple td { padding: 7px 10px; border-bottom: 1px solid var(--line); }
.right { text-align: right; }
.num { font-variant-numeric: tabular-nums; }
.muted { color: var(--muted); }
.bold { font-weight: 700; }
.text-xs { font-size: 12px; }
.desc-cell { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.lotes { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; }
.lote { font-size: 11px; color: var(--fg-2); background: var(--surface-2); border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
</style>
