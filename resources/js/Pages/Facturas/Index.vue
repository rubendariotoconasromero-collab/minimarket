<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router } from '@inertiajs/vue3';
import { Printer, Receipt } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { apiGet, money } from '../../lib/api';
import { kilos } from '../../lib/etiquetaPesaje';

const props = defineProps({
    ventas: { type: Object, required: true },
    filtros: { type: Object, required: true },
    sucursales: { type: Array, default: () => [] },
    cajeros: { type: Array, default: () => [] },
    esAdmin: { type: Boolean, default: false },
    ticket: { type: Object, default: null },
    ticketItems: { type: Array, default: () => [] },
});

const fSucursal = ref(props.filtros.sucursal_id ?? 0);
const fCajero = ref(props.filtros.cajero_id ?? 0);
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fLimit = ref(props.filtros.limit ?? 10);

function filtrar() {
    router.get('/facturas', {
        sucursal_id: fSucursal.value, cajero_id: fCajero.value,
        desde: fDesde.value, hasta: fHasta.value, limit: fLimit.value,
    }, { preserveState: true });
}
function pageUrl(n) {
    return '/facturas?' + new URLSearchParams({
        sucursal_id: props.filtros.sucursal_id ?? 0, cajero_id: props.filtros.cajero_id ?? 0,
        desde: props.filtros.desde ?? '', hasta: props.filtros.hasta ?? '',
        limit: props.filtros.limit ?? 10, page: n,
    }).toString();
}

const mostrarDetalle = ref(false);
const detalle = ref(null);
async function verDetalle(id) {
    mostrarDetalle.value = true;
    try { detalle.value = await apiGet(`/api/ventas/${id}`); } catch (_) { detalle.value = null; }
}

function imprimir() {
    window.print();
}

const fmtCant = (n) => String(Number(n || 0));

const columnas = [
    { key: 'ticket', label: 'Ticket' }, { key: 'sucursal', label: 'Sucursal' },
    { key: 'cajero', label: 'Cajero' }, { key: 'fecha', label: 'Fecha' },
    { key: 'cliente', label: 'Cliente' }, { key: 'metodo', label: 'Método' },
    { key: 'total', label: 'Total', align: 'right' }, { key: 'estado', label: 'Estado' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const links = computed(() => {
    const l = [];
    if (props.ventas.prev_page_url) l.push({ url: pageUrl(props.ventas.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(props.ventas.current_page ?? 1), active: true });
    if (props.ventas.next_page_url) l.push({ url: pageUrl(props.ventas.current_page + 1), label: 'Siguiente' });
    return l;
});
</script>

<template>
    <div>
        <div v-if="props.ticket" class="print-card">
            <div class="print-card__head">
                <h3 class="print-card__title">Ticket #{{ props.ticket.id }} {{ props.ticket.folio || '' }}</h3>
                <AppButton variant="success" size="sm" :icon="Printer" @click="imprimir">Imprimir ticket</AppButton>
                <AppButton as="link" href="/facturas" variant="secondary" size="sm">Cerrar vista</AppButton>
            </div>
            <div id="ticketPrint" class="mx-auto mt-4 bg-white p-3 text-xs text-slate-900" :style="{ width: (props.ticket.config?.ancho || 80) + 'mm' }">
                <img v-if="props.ticket.config?.mostrar_logo && props.ticket.config?.logo" :src="props.ticket.config.logo" class="mx-auto max-w-[60mm]" alt="">
                <div class="text-center text-sm font-extrabold">{{ props.ticket.config?.encabezado || props.ticket.config?.nombre_negocio }}</div>
                <div class="text-center">{{ props.ticket.sucursal }} · {{ props.ticket.cajero }}</div>
                <div class="text-center">{{ new Date(props.ticket.created_at).toLocaleString('es-BO') }} · Ticket #{{ props.ticket.id }} {{ props.ticket.folio || '' }}</div>
                <div>Cliente: {{ props.ticket.cliente || 'Público General' }}</div>
                <div>Método: {{ props.ticket.metodo_pago }}<span v-if="props.ticket.nota"> · Nota: {{ props.ticket.nota }}</span></div>
                <hr class="my-2">
                <table class="w-full">
                    <thead><tr><th class="text-left">Cant.</th><th class="text-left">Producto</th><th class="text-right">Importe</th></tr></thead>
                    <tbody>
                        <tr v-for="i in props.ticketItems" :key="i.id">
                            <td>{{ i.pesaje_codigo ? kilos(Math.round(i.cantidad * 1000)) : fmtCant(i.cantidad) }}</td>
                            <td>{{ i.descripcion }} x {{ money(i.precio_unitario) }}<template v-if="i.pesaje_codigo">/kg<br>Folio {{ i.pesaje_codigo }}</template></td>
                            <td class="text-right">{{ money(i.importe) }}</td>
                        </tr>
                    </tbody>
                </table>
                <hr class="my-2">
                <div class="flex justify-between"><span>Subtotal:</span><span>{{ money(props.ticket.subtotal) }}</span></div>
                <div class="flex justify-between"><span>Descuento:</span><span>- {{ money(props.ticket.descuento) }}</span></div>
                <div v-if="Number(props.ticket.iva_monto) > 0" class="flex justify-between"><span>IVA:</span><span>+ {{ money(props.ticket.iva_monto) }}</span></div>
                <div v-if="Number(props.ticket.total_devoluciones) > 0" class="flex justify-between"><span>Devoluciones:</span><span>- {{ money(props.ticket.total_devoluciones) }}</span></div>
                <div class="flex justify-between text-sm font-extrabold"><span>TOTAL:</span><span>{{ money(props.ticket.total) }}</span></div>
                <div v-if="Number(props.ticket.pago_recibido) > 0" class="flex justify-between"><span>Recibido:</span><span>{{ money(props.ticket.pago_recibido) }}</span></div>
                <div v-if="Number(props.ticket.cambio) > 0" class="flex justify-between"><span>Cambio:</span><span>{{ money(props.ticket.cambio) }}</span></div>
                <div class="mt-2 text-center">{{ props.ticket.config?.pie }}</div>
            </div>
        </div>

        <PageHeader
            title="Facturas / Tickets"
            :subtitle="`${props.ventas.total} ticket(s) · reimpresión y detalle (documentos internos, sin SIAT en v1)`"
            :icon="Receipt"
        />

        <FilterBar as-form @submit="filtrar">
            <AppSelect v-model="fLimit" class="filtro-mini" aria-label="Resultados por página" @change="filtrar">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </AppSelect>
            <AppSelect v-if="props.esAdmin" v-model="fSucursal" class="filtro-sel" aria-label="Sucursal">
                <option :value="0">Todas</option>
                <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
            </AppSelect>
            <AppSelect v-model="fCajero" class="filtro-sel" aria-label="Cajero">
                <option :value="0">Todos los cajeros</option>
                <option v-for="u in props.cajeros" :key="u.id" :value="u.id">{{ u.nombre }}</option>
            </AppSelect>
            <AppInput v-model="fDesde" type="date" class="filtro-fecha" aria-label="Desde" />
            <AppInput v-model="fHasta" type="date" class="filtro-fecha" aria-label="Hasta" />
            <AppButton type="submit">Buscar</AppButton>
            <AppButton as="link" href="/facturas" variant="ghost">Limpiar</AppButton>
        </FilterBar>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.ventas.data" dense empty-title="Sin tickets para los filtros">
                <template #cell-ticket="{ row }"><b>#{{ row.id }}</b> <span class="muted text-xs">{{ row.folio || '' }}</span></template>
                <template #cell-sucursal="{ row }">{{ row.sucursal }}</template>
                <template #cell-cajero="{ row }">{{ row.cajero }}</template>
                <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                <template #cell-cliente="{ row }">{{ row.cliente || 'Público General' }}</template>
                <template #cell-metodo="{ row }"><AppBadge tone="brand">{{ row.metodo_pago }}</AppBadge></template>
                <template #cell-total="{ row }"><b class="num">{{ money(row.total) }}</b></template>
                <template #cell-estado="{ row }"><AppBadge :tone="row.estado === 'completada' ? 'success' : 'danger'">{{ row.estado }}</AppBadge></template>
                <template #cell-acciones="{ row }">
                    <span class="acciones">
                        <AppButton variant="secondary" size="sm" @click="verDetalle(row.id)">Detalle</AppButton>
                        <AppButton as="a" :href="`/facturas?ticket_print=${row.id}`" target="_blank" variant="secondary" size="sm" :icon="Printer" aria-label="Reimprimir ticket" />
                    </span>
                </template>
            </AppTable>
            <AppPagination :links="links" :from="props.ventas.from ?? 0" :to="props.ventas.to ?? 0" :total="props.ventas.total ?? 0" />
        </section>

        <AppModal v-model="mostrarDetalle" :title="detalle ? `Detalle de ticket #${detalle.id}` : 'Detalle de ticket'" size="lg">
            <template v-if="detalle">
                <p class="muted text-sm"><b>Cajero:</b> {{ detalle.cajero_nombre || '' }} · <b>Cliente:</b> {{ detalle.cliente_nombre || 'Público General' }} · {{ detalle.created_at }}</p>
                <p class="muted text-sm"><b>Método de pago:</b> {{ detalle.metodo_pago }}<span v-if="detalle.nota"> · <b>Nota:</b> {{ detalle.nota }}</span></p>
                <AppTable
                    :columns="[{ key: 'cantidad', label: 'Cant.', align: 'right' }, { key: 'descripcion', label: 'Producto' }, { key: 'precio', label: 'Precio', align: 'right' }, { key: 'importe', label: 'Importe', align: 'right' }]"
                    :rows="detalle.items" dense
                >
                    <template #cell-descripcion="{ row }">{{ row.descripcion }} <small v-if="row.pesaje_codigo">· Folio {{ row.pesaje_codigo }}</small></template>
                    <template #cell-cantidad="{ row }"><span class="num">{{ row.cantidad }}</span></template>
                    <template #cell-precio="{ row }"><span class="num">{{ money(row.precio_unitario) }}</span></template>
                    <template #cell-importe="{ row }"><span class="num">{{ money(row.importe) }}</span></template>
                </AppTable>
                <div class="totales">
                    <div class="row"><span>Subtotal</span><span class="num">{{ money(detalle.subtotal) }}</span></div>
                    <div class="row"><span>Descuento</span><span class="num">- {{ money(detalle.descuento) }}</span></div>
                    <div class="row"><span>Devoluciones</span><span class="num text-danger-text">- {{ money(detalle.total_devoluciones) }}</span></div>
                    <div class="row row--total"><span>Total neto</span><span class="num">{{ money(detalle.total_neto) }}</span></div>
                </div>
            </template>
            <p v-else class="muted py-8 text-center">Cargando…</p>
            <template #footer>
                <AppButton v-if="detalle" as="a" :href="`/facturas?ticket_print=${detalle.id}`" target="_blank" variant="success" :icon="Printer">Imprimir ticket</AppButton>
                <AppButton variant="secondary" @click="mostrarDetalle = false">Cerrar</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style>
@media print {
    body:has(#ticketPrint) * { visibility: hidden; }
    body:has(#ticketPrint) #ticketPrint,
    body:has(#ticketPrint) #ticketPrint * { visibility: visible; }
    body:has(#ticketPrint) #ticketPrint { position: absolute; left: 0; top: 0; }
}
</style>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.print-card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 16px; margin-bottom: 16px; box-shadow: var(--shadow-sm); }
.print-card__head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.print-card__title { margin: 0; font-size: 15px; font-weight: 700; flex: 1; }
.filtro-mini { width: 110px; }
.filtro-sel { width: 180px; }
.filtro-fecha { width: 160px; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.totales { margin-top: 12px; border-top: 1px dashed var(--line); padding-top: 10px; }
.row { display: flex; justify-content: space-between; gap: 10px; padding: 3px 0; font-size: 13.5px; color: var(--muted); }
.row--total { border-top: 1px solid var(--line); margin-top: 6px; padding-top: 8px; font-size: 18px; font-weight: 800; color: var(--fg); }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
</style>
