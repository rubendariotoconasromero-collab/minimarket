<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { apiGet, money } from '../../lib/api';

const props = defineProps({
    ventas: { type: Object, required: true },
    filtros: { type: Object, required: true },
    sucursales: { type: Array, default: () => [] },
    cajeros: { type: Array, default: () => [] },
    esAdmin: { type: Boolean, default: false },
    ticket: { type: Object, default: null },
    ticketItems: { type: Array, default: () => [] },
});

const inputCls = 'rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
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

const fmtCant = (n) => { const v = Number(n || 0); return Number.isInteger(v) ? String(v) : String(v); };
</script>

<template>
    <div>
        <div v-if="props.ticket" class="mb-4 rounded-2xl border border-slate-700 bg-slate-800 p-4">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-semibold">Ticket #{{ props.ticket.id }} {{ props.ticket.folio || '' }}</h3>
                <span class="flex-1"></span>
                <button type="button" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white" @click="window.print()">🖨 Imprimir Ticket</button>
                <Link href="/facturas" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold">✕ Cerrar vista</Link>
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
                            <td>{{ fmtCant(i.cantidad) }}</td>
                            <td>{{ i.descripcion }} x {{ money(i.precio_unitario) }}</td>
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

        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Facturas / Tickets</h1>
            <p class="text-sm text-blue-100">{{ props.ventas.total }} ticket(s) · reimpresión y detalle (documentos internos, sin SIAT en v1)</p>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
            <select v-model="fLimit" :class="inputCls" style="width:auto" @change="filtrar">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </select>
            <select v-if="props.esAdmin" v-model="fSucursal" :class="inputCls" style="width:auto">
                <option :value="0">Todas</option>
                <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
            </select>
            <select v-model="fCajero" :class="inputCls" style="width:auto">
                <option :value="0">Todos los cajeros</option>
                <option v-for="u in props.cajeros" :key="u.id" :value="u.id">{{ u.nombre }}</option>
            </select>
            <input v-model="fDesde" type="date" :class="inputCls" style="width:auto">
            <input v-model="fHasta" type="date" :class="inputCls" style="width:auto">
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">BUSCAR</button>
            <Link href="/facturas" class="rounded-xl border border-slate-600 px-3 py-2.5 text-sm font-bold">Limpiar</Link>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase text-slate-400">
                        <th class="px-3 py-2">Ticket</th><th class="px-3 py-2">Sucursal</th><th class="px-3 py-2">Cajero</th>
                        <th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Cliente</th><th class="px-3 py-2">Método</th>
                        <th class="px-3 py-2">Total</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in props.ventas.data" :key="v.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                        <td class="px-3 py-2 font-bold">#{{ v.id }} <span class="text-xs text-slate-400">{{ v.folio || '' }}</span></td>
                        <td class="px-3 py-2">{{ v.sucursal }}</td>
                        <td class="px-3 py-2">{{ v.cajero }}</td>
                        <td class="px-3 py-2">{{ new Date(v.created_at).toLocaleString('es-BO') }}</td>
                        <td class="px-3 py-2">{{ v.cliente || 'Público General' }}</td>
                        <td class="px-3 py-2"><span class="rounded bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">{{ v.metodo_pago }}</span></td>
                        <td class="px-3 py-2 font-bold">{{ money(v.total) }}</td>
                        <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="v.estado === 'completada' ? 'bg-emerald-600' : 'bg-red-600'">{{ v.estado }}</span></td>
                        <td class="whitespace-nowrap px-3 py-2">
                            <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="verDetalle(v.id)">Detalle</button>
                            <Link :href="`/facturas?ticket_print=${v.id}`" class="ml-1 rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" target="_blank">🖨 Ticket</Link>
                        </td>
                    </tr>
                    <tr v-if="!props.ventas.data?.length"><td colspan="9" class="px-3 py-8 text-center text-slate-400">Sin tickets para los filtros</td></tr>
                </tbody>
            </table>
            <div class="flex items-center justify-end gap-2 px-4 py-3 text-sm text-slate-400">
                <span>Total {{ props.ventas.total }} · Página {{ props.ventas.current_page }} de {{ props.ventas.last_page }}</span>
                <Link v-if="props.ventas.prev_page_url" :href="pageUrl(props.ventas.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">← Anterior</Link>
                <Link v-if="props.ventas.next_page_url" :href="pageUrl(props.ventas.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">Siguiente →</Link>
            </div>
        </div>

        <div v-if="mostrarDetalle" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarDetalle = false">
            <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <template v-if="detalle">
                    <h3 class="mb-2 text-lg font-semibold">Detalle de Ticket #{{ detalle.id }}</h3>
                    <p class="text-sm text-slate-300"><b>Cajero:</b> {{ detalle.cajero_nombre || '' }} · <b>Cliente:</b> {{ detalle.cliente_nombre || 'Público General' }} · {{ detalle.created_at }}</p>
                    <p class="mb-3 text-sm text-slate-300"><b>Método de Pago:</b> {{ detalle.metodo_pago }}<span v-if="detalle.nota"> · <b>Nota:</b> {{ detalle.nota }}</span></p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Cant.</th><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Precio</th><th class="px-2 py-2">Importe</th></tr></thead>
                            <tbody>
                                <tr v-for="i in detalle.items" :key="i.id" class="border-b border-slate-700">
                                    <td class="px-2 py-2">{{ i.cantidad }}</td><td class="px-2 py-2">{{ i.descripcion }}</td>
                                    <td class="px-2 py-2">{{ money(i.precio_unitario) }}</td><td class="px-2 py-2">{{ money(i.importe) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 border-t border-dashed border-slate-600 pt-2 text-sm">
                        <div class="flex justify-between"><span>Subtotal:</span><span>{{ money(detalle.subtotal) }}</span></div>
                        <div class="flex justify-between"><span>Descuento:</span><span>- {{ money(detalle.descuento) }}</span></div>
                        <div class="flex justify-between"><span>Devoluciones:</span><span class="text-red-400">- {{ money(detalle.total_devoluciones) }}</span></div>
                        <div class="flex justify-between text-base font-bold"><span>TOTAL NETO:</span><span>{{ money(detalle.total_neto) }}</span></div>
                    </div>
                    <div class="mt-4 flex justify-end gap-2">
                        <a :href="`/facturas?ticket_print=${detalle.id}`" target="_blank" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white">🖨 Imprimir Ticket</a>
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarDetalle = false">Cerrar</button>
                    </div>
                </template>
                <p v-else class="py-8 text-center text-slate-400">Cargando…</p>
            </div>
        </div>

        <style>
            @media print {
                body * { visibility: hidden; }
                #ticketPrint, #ticketPrint * { visibility: visible; }
                #ticketPrint { position: absolute; left: 0; top: 0; }
            }
        </style>
    </div>
</template>
