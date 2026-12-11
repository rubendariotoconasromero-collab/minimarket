<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Download, Factory, FileText, Lightbulb, PackageCheck, Pencil, Plus, Trash2, Truck } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import ItemsCompraModal from '../../Components/compras/ItemsCompraModal.vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { apiGet, money } from '../../lib/api';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'recibidas' },
    compras: { type: Array, required: true },
    ordenes: { type: Array, required: true },
    sugeridas: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    sucursales: { type: Array, default: () => [] },
    usuarios: { type: Array, default: () => [] },
    esAdmin: { type: Boolean, default: false },
    filtros: { type: Object, required: true },
    ordenRecibir: { type: Object, default: null },
    ordenRecibirItems: { type: Array, default: () => [] },
});

const fmtCant = (n) => String(Number(n || 0));
const { confirmar } = useConfirm();

// Filtros recibidas
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fSucursal = ref(props.filtros.sucursal_id ?? 0);
const fCajero = ref(props.filtros.cajero_id ?? 0);
function filtrar() {
    router.get('/compras', {
        tab: 'recibidas', desde: fDesde.value, hasta: fHasta.value,
        sucursal_id: fSucursal.value, cajero_id: fCajero.value,
    }, { preserveState: true });
}

// Modales
const mostrarCompraDirecta = ref(false);
const mostrarOrdenManual = ref(false);
const mostrarDetalle = ref(false);
const detalle = ref(null);
const detalleTitulo = ref('Detalle');

async function verCompra(id) {
    mostrarDetalle.value = true;
    detalleTitulo.value = 'Compra';
    try { detalle.value = await apiGet(`/api/compras/${id}`); } catch (_) { detalle.value = null; }
}
async function verOrden(id) {
    mostrarDetalle.value = true;
    detalleTitulo.value = 'Orden de compra';
    try { detalle.value = await apiGet(`/api/ordenes/${id}`); } catch (_) { detalle.value = null; }
}

// Sugeridas
const selSugeridas = ref([]);
const cantSugeridas = ref({});
const proveedorSugeridas = ref('');
function cantidadSugerida(p) {
    const su = Number(p.maximo || 0) > Number(p.stock || 0)
        ? Number(p.maximo) - Number(p.stock)
        : Number(p.minimo || 0) * 2 || Number(p.minimo || 0);
    return su > 0 ? su : Number(p.minimo || 0);
}
watch(() => props.sugeridas, (rows) => {
    const c = {};
    rows.forEach((p) => { c[p.id] = cantidadSugerida(p); });
    cantSugeridas.value = c;
}, { immediate: true });

const totalSugeridas = computed(() => props.sugeridas
    .filter((p) => selSugeridas.value.includes(p.id))
    .reduce((s, p) => s + (Number(cantSugeridas.value[p.id]) || 0) * Number(p.precio_costo || 0), 0));

function generarOrdenSugeridas() {
    const payload = { proveedor_id: proveedorSugerido(), sel: selSugeridas.value };
    selSugeridas.value.forEach((pid) => { payload['cantidad_' + pid] = cantSugeridas.value[pid]; });
    router.post('/compras/generar-orden', payload);
}
function proveedorSugerido() { return proveedorSugeridas.value; }

// Recibir orden
const recibirForm = useForm({});
async function recibirOrden() {
    const ok = await confirmar({
        titulo: 'Recibir orden',
        mensaje: '¿Confirmar recepción de esta orden?',
        textoConfirmar: 'Sí, recibir',
        tono: 'danger',
    });
    if (ok) recibirForm.post(`/compras/${props.ordenRecibir.id}/recibir`, { preserveScroll: true });
}
function inicializarRecibir() {
    const data = {};
    (props.ordenRecibirItems ?? []).forEach((it) => {
        data['rec_' + it.id] = it.cantidad;
        data['fecha_' + it.id] = it.fecha_vencimiento ?? '';
    });
    Object.assign(recibirForm, data);
}
onMounted(inicializarRecibir);
watch(() => props.ordenRecibir, inicializarRecibir);

async function cancelarOrden(id) {
    const ok = await confirmar({ titulo: 'Cancelar orden', mensaje: '¿Cancelar esta orden?', textoConfirmar: 'Sí, cancelar', tono: 'danger' });
    if (ok) router.post(`/compras/${id}/cancelar-orden`);
}

// Proveedores
const mostrandoProveedor = ref(false);
const provForm = useForm({ id: null, nombre: '', telefono: '', rfc: '', email: '', direccion: '', disponible_global: true });
function abrirNuevoProveedor() {
    provForm.reset();
    provForm.id = null;
    provForm.disponible_global = true;
    mostrandoProveedor.value = true;
}
function abrirEdicionProveedor(p) {
    Object.assign(provForm, { id: p.id, nombre: p.nombre, telefono: p.telefono ?? '', rfc: p.rfc ?? '', email: p.email ?? '', direccion: p.direccion ?? '', disponible_global: !!Number(p.disponible_global) });
    mostrandoProveedor.value = true;
}
function guardarProveedor() {
    const opts = { preserveScroll: true, onSuccess: () => { mostrandoProveedor.value = false; } };
    if (provForm.id) provForm.put(`/proveedores/${provForm.id}`, opts);
    else provForm.post('/proveedores', opts);
}
async function desactivarProveedor(id) {
    const ok = await confirmar({ titulo: 'Desactivar proveedor', mensaje: '¿Desactivar este proveedor?', textoConfirmar: 'Sí, desactivar', tono: 'danger' });
    if (ok) router.delete(`/proveedores/${id}`);
}

const tabs = [
    { value: 'recibidas', label: 'Compras recibidas', href: '/compras?tab=recibidas' },
    { value: 'ordenes', label: 'Órdenes de compra', href: '/compras?tab=ordenes' },
    { value: 'sugeridas', label: `Sugeridas (${props.sugeridas.length})`, href: '/compras?tab=sugeridas' },
    { value: 'proveedores', label: 'Proveedores', href: '/compras?tab=proveedores' },
];

const colCompras = [
    { key: 'folio', label: 'Folio' }, { key: 'proveedor', label: 'Proveedor' },
    { key: 'usuario', label: 'Usuario' }, { key: 'sucursal', label: 'Sucursal' },
    { key: 'fecha', label: 'Fecha' }, { key: 'articulos', label: 'Artículos' },
    { key: 'total', label: 'Total', align: 'right' }, { key: 'acciones', label: '', align: 'right' },
];
const colOrdenes = [
    { key: 'folio', label: 'Folio' }, { key: 'proveedor', label: 'Proveedor' },
    { key: 'usuario', label: 'Usuario' }, { key: 'sucursal', label: 'Sucursal' },
    { key: 'fecha', label: 'Fecha' }, { key: 'items', label: 'Ítems', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' }, { key: 'estado', label: 'Estado' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const colSugeridas = [
    { key: 'sel', label: '', width: '36px' }, { key: 'producto', label: 'Producto / estado' },
    { key: 'stock', label: 'Stock / mín / máx' }, { key: 'cantidad', label: 'Para pedir' },
    { key: 'costo', label: 'Costo (u.)', align: 'right' }, { key: 'venta', label: 'Venta (u.)', align: 'right' },
    { key: 'subtotal', label: 'Subtotal', align: 'right' },
];
const colProveedores = [
    { key: 'nombre', label: 'Nombre' }, { key: 'telefono', label: 'Teléfono' },
    { key: 'rfc', label: 'NIT/CI' }, { key: 'email', label: 'Email' },
    { key: 'direccion', label: 'Dirección' }, { key: 'estado', label: 'Estado' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader title="Compras" subtitle="Compras recibidas, órdenes, sugerencias y proveedores" :icon="Truck">
            <template #actions>
                <AppBadge tone="warning">Sugeridas: {{ props.sugeridas.length }}</AppBadge>
            </template>
        </PageHeader>

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <template v-if="props.tab === 'recibidas'">
            <FilterBar as-form @submit="filtrar">
                <AppButton type="button" variant="success" :icon="Plus" @click="mostrarCompraDirecta = true">Nueva compra directa</AppButton>
                <AppInput v-model="fDesde" type="date" class="filtro-fecha" aria-label="Desde" />
                <AppInput v-model="fHasta" type="date" class="filtro-fecha" aria-label="Hasta" />
                <AppSelect v-if="props.esAdmin" v-model="fSucursal" class="filtro-sel" aria-label="Sucursal">
                    <option :value="0">Todas las sucursales</option>
                    <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                </AppSelect>
                <AppSelect v-model="fCajero" class="filtro-sel" aria-label="Usuario">
                    <option :value="0">Todos los usuarios</option>
                    <option v-for="u in props.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </AppSelect>
                <AppButton type="submit">Filtrar</AppButton>
            </FilterBar>

            <section class="card">
                <AppTable :columns="colCompras" :rows="props.compras" dense empty-title="No hay compras registradas">
                    <template #cell-folio="{ row }"><b>{{ row.folio || ('C-' + row.id) }}</b></template>
                    <template #cell-proveedor="{ row }">{{ row.proveedor || '—' }}</template>
                    <template #cell-usuario="{ row }">{{ row.usuario }}</template>
                    <template #cell-sucursal="{ row }">{{ row.sucursal }}</template>
                    <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                    <template #cell-articulos="{ row }">{{ fmtCant(row.cant_total) }} u. ({{ row.n_items }} ítems)</template>
                    <template #cell-total="{ row }"><b class="num">{{ money(row.total) }}</b></template>
                    <template #cell-acciones="{ row }"><AppButton variant="secondary" size="sm" @click="verCompra(row.id)">Detalle</AppButton></template>
                </AppTable>
            </section>
        </template>

        <template v-else-if="props.tab === 'ordenes'">
            <section v-if="props.ordenRecibir" class="card receive-card">
                <h3 class="card-title">Recibir orden {{ props.ordenRecibir.folio || '' }} — {{ props.ordenRecibir.proveedor }}</h3>
                <form @submit.prevent="recibirOrden">
                    <div class="overflow-x-auto">
                        <table class="tabla-simple">
                            <thead><tr><th>Producto</th><th>Cant. ordenada</th><th>Cant. recibida</th><th>Vence (lote)</th><th class="right">Costo</th></tr></thead>
                            <tbody>
                                <tr v-for="it in props.ordenRecibirItems" :key="it.id">
                                    <td class="bold">{{ it.descripcion }}</td>
                                    <td class="num">{{ fmtCant(it.cantidad) }}</td>
                                    <td><AppInput v-model="recibirForm['rec_' + it.id]" type="number" step="any" min="0" class="w-32" :aria-label="`Cantidad recibida de ${it.descripcion}`" /></td>
                                    <td>
                                        <AppInput v-if="Number(it.usa_vencimiento)" v-model="recibirForm['fecha_' + it.id]" type="date" :aria-label="`Vencimiento de ${it.descripcion}`" />
                                        <span v-else class="muted">—</span>
                                    </td>
                                    <td class="right num">{{ money(it.costo) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex gap-2">
                        <AppButton type="submit" variant="success" :icon="PackageCheck" :loading="recibirForm.processing">Recibir compra</AppButton>
                        <AppButton as="link" href="/compras?tab=ordenes" variant="secondary">Cancelar</AppButton>
                    </div>
                </form>
            </section>

            <FilterBar>
                <AppButton variant="primary" :icon="Plus" @click="mostrarOrdenManual = true">Nueva orden de compra</AppButton>
                <AppButton as="link" href="/compras?tab=sugeridas" variant="secondary" :icon="Lightbulb">Generar desde sugeridas ({{ props.sugeridas.length }})</AppButton>
            </FilterBar>

            <section class="card">
                <AppTable :columns="colOrdenes" :rows="props.ordenes" dense empty-title="No hay órdenes de compra">
                    <template #cell-folio="{ row }"><b>{{ row.folio || ('OC-' + row.id) }}</b></template>
                    <template #cell-proveedor="{ row }">{{ row.proveedor }}</template>
                    <template #cell-usuario="{ row }">{{ row.usuario }}</template>
                    <template #cell-sucursal="{ row }">{{ row.sucursal }}</template>
                    <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                    <template #cell-items="{ row }"><span class="num">{{ row.n_items }}</span></template>
                    <template #cell-total="{ row }"><b class="num">{{ money(row.total) }}</b></template>
                    <template #cell-estado="{ row }"><StatusBadge :status="row.estado" /></template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton variant="secondary" size="sm" @click="verOrden(row.id)">Detalle</AppButton>
                            <AppButton as="a" :href="`/compras/${row.id}/exportar`" variant="secondary" size="sm" :icon="Download" aria-label="Exportar orden" />
                            <AppButton v-if="row.estado === 'pendiente'" as="link" :href="`/compras?tab=ordenes&recibir=${row.id}`" variant="success" size="sm">Recibir</AppButton>
                            <AppButton v-if="row.estado === 'pendiente'" variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Cancelar orden" @click="cancelarOrden(row.id)" />
                        </span>
                    </template>
                </AppTable>
            </section>
        </template>

        <template v-else-if="props.tab === 'sugeridas'">
            <section class="card">
                <h3 class="card-title">Reabastecimiento recomendado</h3>
                <p class="muted text-sm">Productos con stock bajo o agotados en esta sucursal.</p>
                <form @submit.prevent="generarOrdenSugeridas">
                    <div class="sugeridas-head">
                        <AppSelect v-model="proveedorSugeridas" required class="filtro-sel" aria-label="Proveedor">
                            <option value="">-- Elige qué proveedor surtirá --</option>
                            <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                        </AppSelect>
                        <span class="muted text-sm">Total de selección: <b class="text-fg num">{{ money(totalSugeridas) }}</b></span>
                        <AppButton type="submit" class="ml-auto">Crear orden →</AppButton>
                    </div>
                    <AppTable :columns="colSugeridas" :rows="props.sugeridas" dense empty-title="Todos los productos tienen stock suficiente" empty-hint="No hay sugerencias de compra">
                        <template #cell-sel="{ row }">
                            <input v-model="selSugeridas" type="checkbox" :value="row.id" class="check" :aria-label="`Seleccionar ${row.descripcion}`">
                        </template>
                        <template #cell-producto="{ row }">
                            <b>{{ row.descripcion }}</b>
                            <AppBadge :tone="Number(row.stock) <= 0 ? 'danger' : 'warning'">{{ Number(row.stock) <= 0 ? 'Agotado' : 'Bajo' }}</AppBadge>
                            <span class="block muted text-xs">{{ row.codigo_barras || '' }}</span>
                        </template>
                        <template #cell-stock="{ row }"><span class="num">{{ fmtCant(row.stock) }} / {{ fmtCant(row.minimo) }} / {{ fmtCant(row.maximo) }}</span></template>
                        <template #cell-cantidad="{ row }"><AppInput v-model="cantSugeridas[row.id]" type="number" step="any" min="0" class="w-28" :aria-label="`Cantidad para ${row.descripcion}`" /></template>
                        <template #cell-costo="{ row }"><span class="num">{{ money(row.precio_costo) }}</span></template>
                        <template #cell-venta="{ row }"><span class="num">{{ money(row.precio_venta) }}</span></template>
                        <template #cell-subtotal="{ row }"><b class="num">{{ money((Number(cantSugeridas[row.id]) || 0) * Number(row.precio_costo || 0)) }}</b></template>
                    </AppTable>
                </form>
            </section>
        </template>

        <template v-else>
            <FilterBar>
                <AppButton variant="success" :icon="Plus" @click="abrirNuevoProveedor">Nuevo proveedor</AppButton>
            </FilterBar>
            <section class="card">
                <AppTable :columns="colProveedores" :rows="props.proveedores" dense empty-title="Sin proveedores">
                    <template #cell-nombre="{ row }"><b>{{ row.nombre }}</b></template>
                    <template #cell-telefono="{ row }">{{ row.telefono || '—' }}</template>
                    <template #cell-rfc="{ row }">{{ row.rfc || '—' }}</template>
                    <template #cell-email="{ row }">{{ row.email || '—' }}</template>
                    <template #cell-direccion="{ row }">{{ row.direccion || '—' }}</template>
                    <template #cell-estado="{ row }"><AppBadge :tone="row.activo ? 'success' : 'gray'">{{ row.activo ? 'Activo' : 'Inactivo' }}</AppBadge></template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton variant="secondary" size="sm" icon-only :icon="Pencil" :aria-label="`Editar ${row.nombre}`" @click="abrirEdicionProveedor(row)" />
                            <AppButton v-if="row.activo" variant="danger" size="sm" @click="desactivarProveedor(row.id)">Desactivar</AppButton>
                        </span>
                    </template>
                </AppTable>
            </section>
        </template>

        <ItemsCompraModal v-model="mostrarCompraDirecta" titulo="Nueva compra directa" url="/compras/directa" :proveedores="props.proveedores" con-vencimiento mostrar-notas />
        <ItemsCompraModal v-model="mostrarOrdenManual" titulo="Nueva orden de compra" url="/compras/orden-manual" :proveedores="props.proveedores" proveedor-requerido />

        <AppModal v-model="mostrandoProveedor" :title="provForm.id ? 'Editar proveedor' : 'Nuevo proveedor'" size="sm">
            <form id="prov-form" @submit.prevent="guardarProveedor">
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Nombre *"><AppInput v-model="provForm.nombre" type="text" required /></AppField>
                    <AppField label="Teléfono"><AppInput v-model="provForm.telefono" type="text" /></AppField>
                    <AppField label="NIT/CI"><AppInput v-model="provForm.rfc" type="text" /></AppField>
                    <AppField label="Email"><AppInput v-model="provForm.email" type="email" /></AppField>
                    <AppField label="Dirección" class="sm:col-span-2"><AppInput v-model="provForm.direccion" type="text" /></AppField>
                </div>
                <AppCheckbox v-model="provForm.disponible_global" label="Disponible global (visible en todas las sucursales)" class="mt-3" />
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrandoProveedor = false">Cancelar</AppButton>
                <AppButton type="submit" form="prov-form" :loading="provForm.processing">Guardar</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarDetalle" :title="`${detalleTitulo} ${detalle?.folio || ''}`" size="lg">
            <template v-if="detalle">
                <p class="muted text-sm"><b>Proveedor:</b> {{ detalle.proveedor || '—' }} · <b>Fecha:</b> {{ detalle.created_at }}</p>
                <AppTable
                    :columns="[{ key: 'descripcion', label: 'Producto' }, { key: 'cantidad', label: 'Cantidad', align: 'right' }, { key: 'costo', label: 'Costo', align: 'right' }, { key: 'subtotal', label: 'Subtotal', align: 'right' }]"
                    :rows="detalle.items" dense
                >
                    <template #cell-cantidad="{ row }"><span class="num">{{ fmtCant(row.cantidad) }}</span></template>
                    <template #cell-costo="{ row }"><span class="num">{{ money(row.costo) }}</span></template>
                    <template #cell-subtotal="{ row }"><span class="num">{{ money(row.subtotal) }}</span></template>
                </AppTable>
                <p class="total">Total: <b class="num">{{ money(detalle.total) }}</b></p>
            </template>
            <p v-else class="muted py-6 text-center">Cargando…</p>
            <template #footer>
                <AppButton variant="secondary" @click="mostrarDetalle = false">Cerrar</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.receive-card { border-color: var(--success); margin-bottom: 16px; }
.filtro-fecha { width: 160px; }
.filtro-sel { width: 200px; }
.sugeridas-head { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.tabla-simple { width: 100%; border-collapse: collapse; font-size: 13px; }
.tabla-simple th { text-align: left; padding: 8px 10px; font-size: 11px; text-transform: uppercase; color: var(--muted); border-bottom: 1px solid var(--line); background: var(--surface-2); }
.tabla-simple td { padding: 7px 10px; border-bottom: 1px solid var(--line); }
.right { text-align: right; }
.num { font-variant-numeric: tabular-nums; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.bold { font-weight: 700; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.check { width: 16px; height: 16px; accent-color: var(--brand); }
.total { margin: 12px 0 0; font-size: 16px; font-weight: 700; }
.text-fg { color: var(--fg); }
</style>
