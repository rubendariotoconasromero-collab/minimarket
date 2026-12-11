<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { FileText, Minus, Plus, Printer, Search, Trash2, UserPlus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import ClienteRapidoModal from '../../Components/pos/ClienteRapidoModal.vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import AppTextarea from '../../Components/ui/AppTextarea.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { buscarClientes, buscarProductos, money } from '../../lib/api';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'nueva' },
    historial: { type: Object, required: true },
    filtros: { type: Object, required: true },
    cotVer: { type: Object, default: null },
    cotItemsVer: { type: Array, default: () => [] },
    nombreNegocio: { type: String, default: 'Minimarket' },
    ticketPie: { type: String, default: '¡Gracias por su compra!' },
});

const { confirmar } = useConfirm();

const q = ref(props.filtros.q ?? '');
const limit = ref(props.filtros.limit ?? 10);
function filtrar() {
    router.get('/cotizaciones', { tab: 'historial', q: q.value, limit: limit.value }, { preserveState: true });
}
function pageUrl(n) {
    return '/cotizaciones?' + new URLSearchParams({ tab: 'historial', q: props.filtros.q ?? '', limit: props.filtros.limit ?? 10, page: n }).toString();
}

function imprimir() {
    window.print();
}

// Constructor
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
let timer = null;
async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }

const items = ref([]);
const clienteId = ref(0);
const clienteNombre = ref('');
const resultadosClientes = ref([]);
const mostrarResultadosClientes = ref(false);
const mostrarNuevoCliente = ref(false);
let timerCli = null;
async function buscarCliente() {
    resultadosClientes.value = (await buscarClientes(clienteNombre.value)).slice(0, 10);
    mostrarResultadosClientes.value = true;
}
function onEscribirCliente() {
    clearTimeout(timerCli);
    timerCli = setTimeout(buscarCliente, 220);
}

const form = useForm({
    items_json: '[]', cliente_id: 0, cliente_nombre: '', vigencia_dias: 7,
    condiciones: '', descuento_tipo: 'monto', descuento_global: 0,
});

const subtotal = computed(() => items.value.reduce((s, i) => s + i.cantidad * i.precio - (i.descuento || 0), 0));
const descuentoCalc = computed(() => form.descuento_tipo === 'porcentaje'
    ? subtotal.value * (parseFloat(form.descuento_global) || 0) / 100
    : (parseFloat(form.descuento_global) || 0));
const total = computed(() => Math.max(0, subtotal.value - Math.min(descuentoCalc.value, Math.max(0, subtotal.value))));

function agregarProducto(p) {
    items.value.push({
        producto_id: p.id, descripcion: p.descripcion, codigo_barras: p.codigo_barras,
        tipo_venta: p.tipo_venta, precio: Number(p.precio_venta), precio_mayoreo: Number(p.precio_mayoreo || 0),
        cantidad: 1, descuento: 0, tipo_precio: 'normal',
    });
    mostrarResultados.value = false;
    buscar.value = '';
}
function cambiarCant(idx, delta) {
    const it = items.value[idx];
    const step = it.tipo_venta === 'granel' ? 0.5 : 1;
    it.cantidad = Math.max(0, Math.round(((it.cantidad + delta * step) + Number.EPSILON) * 1000) / 1000);
    if (it.cantidad <= 0) items.value.splice(idx, 1);
}
function toggleMayoreo(idx, checked) {
    const it = items.value[idx];
    if (checked) { it.precio_anterior = it.precio; it.precio = it.precio_mayoreo; it.tipo_precio = 'mayoreo'; }
    else { it.tipo_precio = 'normal'; }
}
async function cancelarEdicion() {
    const ok = await confirmar({ titulo: 'Cancelar edición', mensaje: '¿Cancelar la edición de esta cotización?', textoConfirmar: 'Sí, cancelar', tono: 'danger' });
    if (!ok) return;
    items.value = [];
    clienteId.value = 0;
    clienteNombre.value = '';
    form.descuento_global = 0;
}
function guardar() {
    form.cliente_id = clienteId.value || 0;
    form.cliente_nombre = clienteNombre.value;
    form.items_json = JSON.stringify(items.value.map((i) => ({
        producto_id: i.producto_id, descripcion: i.descripcion, cantidad: i.cantidad,
        precio: i.precio, descuento: i.descuento || 0, tipo_precio: i.tipo_precio,
    })));
    form.post('/cotizaciones', { onSuccess: () => { items.value = []; } });
}
async function eliminarCotizacion(id) {
    const ok = await confirmar({ titulo: 'Eliminar cotización', mensaje: '¿Eliminar esta cotización?', textoConfirmar: 'Sí, eliminar', tono: 'danger' });
    if (ok) router.delete(`/cotizaciones/${id}`);
}

const tabs = [
    { value: 'nueva', label: 'Nueva cotización', href: '/cotizaciones?tab=nueva' },
    { value: 'historial', label: 'Historial', href: '/cotizaciones?tab=historial' },
];
const columnasHistorial = [
    { key: 'folio', label: 'Folio' }, { key: 'fecha', label: 'Fecha' },
    { key: 'cliente', label: 'Cliente' }, { key: 'total', label: 'Total', align: 'right' },
    { key: 'vence', label: 'Vence' }, { key: 'estado', label: 'Estado' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const columnasItems = [
    { key: 'descripcion', label: 'Descripción' },
    { key: 'precio', label: 'Precio unit. (editable)' },
    { key: 'cantidad', label: 'Cantidad' },
    { key: 'descuento', label: 'Descuento Bs' },
    { key: 'importe', label: 'Importe', align: 'right' },
    { key: 'acciones', label: '', align: 'right' },
];
const links = computed(() => {
    const l = [];
    if (props.historial.prev_page_url) l.push({ url: pageUrl(props.historial.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(props.historial.current_page ?? 1), active: true });
    if (props.historial.next_page_url) l.push({ url: pageUrl(props.historial.current_page + 1), label: 'Siguiente' });
    return l;
});

function tonoEstado(estado) {
    if (estado === 'pendiente') return 'warning';
    if (estado === 'vendida') return 'success';
    return 'gray';
}
</script>

<template>
    <div>
        <div v-if="props.cotVer" class="print-card">
            <div class="print-card__head">
                <h3 class="print-card__title">Cotización {{ props.cotVer.folio || ('COT-' + props.cotVer.id) }}</h3>
                <AppButton variant="success" size="sm" :icon="Printer" @click="imprimir">Guardar e imprimir</AppButton>
                <AppButton as="link" href="/cotizaciones?tab=historial" variant="secondary" size="sm">← Historial</AppButton>
            </div>
            <div id="ticketPrint" class="mx-auto mt-4 w-[80mm] bg-white p-3 text-xs text-slate-900">
                <div class="text-center text-sm font-extrabold">{{ props.nombreNegocio }}</div>
                <div class="text-center">COTIZACIÓN {{ props.cotVer.folio || '' }}</div>
                <div>Fecha: {{ new Date(props.cotVer.created_at).toLocaleDateString('es-BO') }} · Vence: {{ props.cotVer.vence_at || '—' }}</div>
                <div>Cliente: {{ props.cotVer.cliente_nombre || 'Sin cliente' }}</div>
                <hr class="my-2">
                <table class="w-full">
                    <thead><tr><th class="text-left">Cant.</th><th class="text-left">Descripción</th><th class="text-right">Precio</th><th class="text-right">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="i in props.cotItemsVer" :key="i.id">
                            <td>{{ i.cantidad }}</td><td>{{ i.descripcion }}</td>
                            <td class="text-right">{{ money(i.precio_unitario) }}</td><td class="text-right">{{ money(i.importe) }}</td>
                        </tr>
                    </tbody>
                </table>
                <hr class="my-2">
                <div class="flex justify-between"><span>Subtotal:</span><span>{{ money(props.cotVer.subtotal) }}</span></div>
                <div class="flex justify-between"><span>Descuento:</span><span>- {{ money(props.cotVer.descuento_global) }}</span></div>
                <div class="flex justify-between font-extrabold"><span>TOTAL:</span><span>{{ money(props.cotVer.total) }}</span></div>
                <div v-if="props.cotVer.condiciones" class="mt-1">Condiciones: {{ props.cotVer.condiciones }}</div>
                <div class="mt-2 text-center">{{ props.ticketPie }}</div>
            </div>
        </div>

        <PageHeader title="Cotizaciones" subtitle="Genera cotizaciones para tus clientes y conviértelas en ventas" :icon="FileText" />

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <template v-if="props.tab === 'historial'">
            <FilterBar as-form @submit="filtrar">
                <AppInput v-model="q" type="text" aria-label="Buscar cotizaciones" placeholder="Buscar por folio o cliente…" class="filtro-q" />
                <AppSelect v-model="limit" class="filtro-mini" aria-label="Resultados por página" @change="filtrar">
                    <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
                </AppSelect>
                <AppButton type="submit">Buscar</AppButton>
            </FilterBar>

            <section class="card">
                <AppTable :columns="columnasHistorial" :rows="props.historial.data" dense empty-title="No se encontraron cotizaciones">
                    <template #cell-folio="{ row }"><b>{{ row.folio || ('COT-' + row.id) }}</b></template>
                    <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleDateString('es-BO') }}</template>
                    <template #cell-cliente="{ row }">{{ row.cliente_nombre || 'Sin cliente' }}</template>
                    <template #cell-total="{ row }"><b class="num">{{ money(row.total) }}</b></template>
                    <template #cell-vence="{ row }">{{ row.vence_at || '—' }}</template>
                    <template #cell-estado="{ row }"><AppBadge :tone="tonoEstado(row.estado)">{{ row.estado }}</AppBadge></template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton as="link" :href="`/cotizaciones?tab=historial&id=${row.id}`" variant="secondary" size="sm">Ver / imprimir</AppButton>
                            <template v-if="row.estado === 'pendiente'">
                                <AppButton as="link" :href="`/cotizaciones/${row.id}/vender`" method="post" variant="success" size="sm">Vender →</AppButton>
                                <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Eliminar cotización" @click="eliminarCotizacion(row.id)" />
                            </template>
                        </span>
                    </template>
                </AppTable>
                <AppPagination :links="links" :from="props.historial.from ?? 0" :to="props.historial.to ?? 0" :total="props.historial.total ?? 0" />
            </section>
        </template>

        <template v-else>
            <form @submit.prevent="guardar">
                <section class="card">
                    <div class="buscador">
                        <AppField label="Buscar producto">
                            <AppInput v-model="buscar" type="text" placeholder="Buscar producto…" autocomplete="off" @input="onEscribir">
                                <template #prefix><Search :size="16" /></template>
                            </AppInput>
                        </AppField>
                        <div v-if="mostrarResultados" class="resultados">
                            <button v-for="p in resultados" :key="p.id" type="button" class="resultado" @click="agregarProducto(p)">
                                <span class="resultado__info">
                                    <b>{{ p.descripcion }}</b>
                                    <span class="muted text-xs">{{ p.codigo_barras || '' }}</span>
                                </span>
                                <b class="num text-success-text">{{ money(p.precio_venta) }}</b>
                            </button>
                            <p v-if="!resultados.length" class="vacio">Sin resultados</p>
                        </div>
                    </div>

                    <h3 class="card-title mt-4">Productos cotizados</h3>
                    <AppTable :columns="columnasItems" :rows="items" dense empty-title="No hay productos agregados a la cotización">
                        <template #cell-descripcion="{ row }">
                            <b>{{ row.descripcion }}</b>
                            <AppBadge v-if="row.tipo_precio === 'mayoreo'" tone="info">Por mayor</AppBadge>
                            <br><span class="muted text-xs">{{ row.codigo_barras || '' }}</span>
                        </template>
                        <template #cell-precio="{ row }">
                            <span class="precio-cell">
                                <AppInput v-model="row.precio" type="number" step="any" min="0" class="w-28" :aria-label="`Precio de ${row.descripcion}`" />
                                <label v-if="Number(row.precio_mayoreo) > 0" class="check-inline">
                                    <input type="checkbox" :checked="row.tipo_precio === 'mayoreo'" class="check" @change="toggleMayoreo(items.indexOf(row), $event.target.checked)">
                                    Mayoreo ({{ money(row.precio_mayoreo) }})
                                </label>
                            </span>
                        </template>
                        <template #cell-cantidad="{ row }">
                            <span class="qty">
                                <AppButton variant="secondary" size="sm" icon-only :icon="Minus" aria-label="Disminuir cantidad" @click="cambiarCant(items.indexOf(row), -1)" />
                                <AppInput v-model="row.cantidad" type="number" step="any" min="0" class="w-16" :aria-label="`Cantidad de ${row.descripcion}`" />
                                <AppButton variant="secondary" size="sm" icon-only :icon="Plus" aria-label="Aumentar cantidad" @click="cambiarCant(items.indexOf(row), 1)" />
                            </span>
                        </template>
                        <template #cell-descuento="{ row }"><AppInput v-model="row.descuento" type="number" step="any" min="0" class="w-24" :aria-label="`Descuento de ${row.descripcion}`" /></template>
                        <template #cell-importe="{ row }"><b class="num">{{ money(row.cantidad * row.precio - (row.descuento || 0)) }}</b></template>
                        <template #cell-acciones="{ row }">
                            <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Quitar producto" @click="items.splice(items.indexOf(row), 1)" />
                        </template>
                    </AppTable>
                </section>

                <div class="grid gap-4 lg:grid-cols-2 mt-4">
                    <section class="card">
                        <h3 class="card-title">Cliente</h3>
                        <div class="buscador">
                            <AppField label="Buscar / nombre del cliente">
                                <AppInput v-model="clienteNombre" type="text" placeholder="Buscar cliente o escribe el nombre…" autocomplete="off" @input="onEscribirCliente">
                                    <template #prefix><Search :size="16" /></template>
                                </AppInput>
                            </AppField>
                            <div v-if="mostrarResultadosClientes" class="resultados">
                                <button v-for="c in resultadosClientes" :key="c.id" type="button" class="resultado" @click="clienteId = c.id; clienteNombre = c.nombre; mostrarResultadosClientes = false;">
                                    <b>{{ c.nombre }}</b>
                                    <span class="muted text-xs">{{ c.telefono || '' }} · {{ c.rfc || '' }}</span>
                                </button>
                                <p v-if="!resultadosClientes.length" class="vacio">Sin cliente: queda como texto libre</p>
                            </div>
                        </div>
                        <AppButton variant="secondary" size="sm" :icon="UserPlus" class="mt-2" @click="mostrarNuevoCliente = true">Nuevo cliente</AppButton>
                        <div class="grid gap-3 sm:grid-cols-2 mt-3">
                            <AppField label="Vigencia (días)"><AppInput v-model="form.vigencia_dias" type="number" min="1" /></AppField>
                            <AppField label="Descuento global">
                                <div class="flex gap-2">
                                    <AppSelect v-model="form.descuento_tipo" class="w-24" aria-label="Tipo de descuento">
                                        <option value="monto">Bs</option><option value="porcentaje">%</option>
                                    </AppSelect>
                                    <AppInput v-model="form.descuento_global" type="number" step="any" min="0" />
                                </div>
                            </AppField>
                        </div>
                        <AppField label="Condiciones (modificable)" class="mt-3">
                            <AppTextarea v-model="form.condiciones" rows="3" placeholder="Condiciones comerciales…" />
                        </AppField>
                    </section>

                    <section class="card">
                        <h3 class="card-title">Resumen</h3>
                        <div class="row"><span>Subtotal</span><span class="num">{{ money(subtotal) }}</span></div>
                        <div class="row"><span>Descuento</span><span class="num">- {{ money(Math.min(descuentoCalc, Math.max(0, subtotal))) }}</span></div>
                        <div class="row row--total"><span>Total</span><span class="num text-success-text">{{ money(total) }}</span></div>
                        <p v-if="form.errors.items_json" class="error-text">{{ form.errors.items_json }}</p>
                        <div class="flex flex-wrap gap-2 mt-4">
                            <AppButton type="submit" :disabled="!items.length" :loading="form.processing">Guardar e imprimir</AppButton>
                            <AppButton type="button" variant="secondary" @click="cancelarEdicion">Cancelar edición</AppButton>
                        </div>
                    </section>
                </div>
            </form>
        </template>

        <ClienteRapidoModal v-model="mostrarNuevoCliente" @creado="(c) => { clienteId = c.id; clienteNombre = c.nombre; }" />
    </div>
</template>

<style>
@media print {
    body:has(#ticketPrint) * { visibility: hidden; }
    body:has(#ticketPrint) #ticketPrint,
    body:has(#ticketPrint) #ticketPrint * { visibility: visible; }
    body:has(#ticketPrint) #ticketPrint { position: absolute; left: 0; top: 0; width: 80mm; }
}
</style>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); min-width: 0; }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.print-card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 16px; margin-bottom: 16px; box-shadow: var(--shadow-sm); }
.print-card__head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.print-card__title { margin: 0; font-size: 15px; font-weight: 700; flex: 1; }
.filtro-q { min-width: 220px; flex: 1 1 240px; }
.filtro-mini { width: 110px; }
.buscador { position: relative; max-width: 560px; }
.resultados {
    position: absolute; left: 0; right: 0; top: 100%; z-index: 30; margin-top: 4px; max-height: 288px; overflow-y: auto;
    background: var(--surface); border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow-lg); padding: 6px;
}
.resultado {
    display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%;
    text-align: left; padding: 9px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--fg); font: inherit; font-size: 13px; cursor: pointer;
}
.resultado:hover { background: var(--surface-2); }
.resultado__info { display: flex; flex-direction: column; gap: 2px; }
.vacio { margin: 0; padding: 10px; color: var(--muted); font-size: 13px; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; flex-wrap: wrap; }
.precio-cell { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.check-inline { display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; color: var(--muted); }
.check { width: 15px; height: 15px; accent-color: var(--brand); }
.qty { display: inline-flex; align-items: center; gap: 4px; }
.row { display: flex; justify-content: space-between; gap: 10px; padding: 3px 0; font-size: 13.5px; color: var(--muted); }
.row--total { border-top: 1px dashed var(--line); margin-top: 6px; padding-top: 8px; font-size: 18px; font-weight: 800; color: var(--fg); }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
.error-text { color: var(--danger-text); font-size: 13px; font-weight: 700; }
</style>
