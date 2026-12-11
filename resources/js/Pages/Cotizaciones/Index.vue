<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClienteRapidoModal from '../../Components/pos/ClienteRapidoModal.vue';
import { buscarClientes, buscarProductos, money } from '../../lib/api';

const props = defineProps({
    tab: { type: String, default: 'nueva' },
    historial: { type: Object, required: true },
    filtros: { type: Object, required: true },
    cotVer: { type: Object, default: null },
    cotItemsVer: { type: Array, default: () => [] },
    nombreNegocio: { type: String, default: 'Minimarket' },
    ticketPie: { type: String, default: '¡Gracias por su compra!' },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

const q = ref(props.filtros.q ?? '');
const limit = ref(props.filtros.limit ?? 10);
function filtrar() {
    router.get('/cotizaciones', { tab: 'historial', q: q.value, limit: limit.value }, { preserveState: true });
}
function pageUrl(n) {
    return '/cotizaciones?' + new URLSearchParams({ tab: 'historial', q: props.filtros.q ?? '', limit: props.filtros.limit ?? 10, page: n }).toString();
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
function cancelarEdicion() {
    if (!confirm('¿Cancelar la edición de esta cotización?')) return;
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
</script>

<template>
    <div>
        <div v-if="props.cotVer" class="mb-4 rounded-2xl border border-slate-700 bg-slate-800 p-4">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-semibold">Cotización {{ props.cotVer.folio || ('COT-' + props.cotVer.id) }}</h3>
                <span class="flex-1"></span>
                <button type="button" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white" @click="window.print()">🖨 Guardar e Imprimir</button>
                <Link href="/cotizaciones?tab=historial" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold">← Historial</Link>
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

        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Cotizaciones</h1>
            <p class="text-sm text-blue-100">Genera cotizaciones para tus clientes y conviértelas en ventas fácilmente</p>
        </div>

        <div class="mb-4 flex gap-2">
            <Link href="/cotizaciones?tab=nueva" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'nueva' ? 'bg-blue-600 text-white' : 'text-slate-300'">+ Nueva Cotización</Link>
            <Link href="/cotizaciones?tab=historial" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'historial' ? 'bg-blue-600 text-white' : 'text-slate-300'">Historial</Link>
        </div>

        <template v-if="props.tab === 'historial'">
            <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
                <input v-model="q" type="text" placeholder="Buscar por folio o cliente…" class="min-w-[220px] max-w-sm flex-1 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500">
                <select v-model="limit" :class="inputCls" style="width:auto" @change="filtrar">
                    <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
                </select>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Buscar</button>
            </form>

            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Folio</th><th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Cliente</th><th class="px-3 py-2">Total</th><th class="px-3 py-2">Vence</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="c in props.historial.data" :key="c.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2 font-bold">{{ c.folio || ('COT-' + c.id) }}</td>
                            <td class="px-3 py-2">{{ new Date(c.created_at).toLocaleDateString('es-BO') }}</td>
                            <td class="px-3 py-2">{{ c.cliente_nombre || 'Sin cliente' }}</td>
                            <td class="px-3 py-2 font-bold">{{ money(c.total) }}</td>
                            <td class="px-3 py-2">{{ c.vence_at || '—' }}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="c.estado === 'pendiente' ? 'bg-amber-500 text-slate-900' : c.estado === 'vendida' ? 'bg-emerald-600' : 'bg-slate-500'">{{ c.estado }}</span></td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <Link :href="`/cotizaciones?tab=historial&id=${c.id}`" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold">Ver/Imprimir</Link>
                                <template v-if="c.estado === 'pendiente'">
                                    <Link :href="`/cotizaciones/${c.id}/vender`" method="post" as="button" class="ml-1 rounded-lg bg-emerald-600 px-2 py-1 text-xs font-bold text-white">Vender →</Link>
                                    <Link :href="`/cotizaciones/${c.id}`" method="delete" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Eliminar esta cotización?') || $event.preventDefault()">✕</Link>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="!props.historial.data?.length"><td colspan="7" class="px-3 py-8 text-center text-slate-400">No se encontraron cotizaciones.</td></tr>
                    </tbody>
                </table>
                <div class="flex items-center justify-end gap-2 px-4 py-3 text-sm text-slate-400">
                    <span>Mostrando {{ props.historial.current_page }} de {{ props.historial.last_page }} · Total {{ props.historial.total }}</span>
                    <Link v-if="props.historial.prev_page_url" :href="pageUrl(props.historial.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">Anterior</Link>
                    <Link v-if="props.historial.next_page_url" :href="pageUrl(props.historial.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">Siguiente</Link>
                </div>
            </div>
        </template>

        <template v-else>
            <form @submit.prevent="guardar">
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <div class="relative mb-4 max-w-xl">
                        <label :class="lblCls">Buscar Producto</label>
                        <input v-model="buscar" type="text" placeholder="Buscar producto…" :class="inputCls" autocomplete="off" @input="onEscribir">
                        <div v-if="mostrarResultados" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-72 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                            <div v-for="p in resultados" :key="p.id" class="flex cursor-pointer items-center justify-between border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="agregarProducto(p)">
                                <span><b>{{ p.descripcion }}</b><br><span class="text-xs text-slate-400">{{ p.codigo_barras || '' }}</span></span>
                                <span class="font-bold text-emerald-400">{{ money(p.precio_venta) }}</span>
                            </div>
                            <div v-if="!resultados.length" class="px-3 py-3 text-slate-400">Sin resultados</div>
                        </div>
                    </div>

                    <h3 class="mb-2 font-semibold">Productos Cotizados</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Descripción</th><th class="px-2 py-2">Precio Unit. (Editable)</th><th class="px-2 py-2">Cantidad</th><th class="px-2 py-2">Descuento Bs</th><th class="px-2 py-2">Importe</th><th class="px-2 py-2"></th></tr></thead>
                            <tbody>
                                <tr v-for="(it, i) in items" :key="i" class="border-b border-slate-700">
                                    <td class="px-2 py-2"><b>{{ it.descripcion }}</b> <span v-if="it.tipo_precio === 'mayoreo'" class="rounded bg-cyan-600 px-1.5 py-0.5 text-[10px] font-bold text-white">Por Mayor</span><br><span class="text-xs text-slate-400">{{ it.codigo_barras || '' }}</span></td>
                                    <td class="px-2 py-2 whitespace-nowrap">
                                        <input v-model="it.precio" type="number" step="any" min="0" class="w-28 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5">
                                        <label v-if="Number(it.precio_mayoreo) > 0" class="ml-2 text-xs"><input type="checkbox" :checked="it.tipo_precio === 'mayoreo'" class="accent-blue-500" @change="toggleMayoreo(i, $event.target.checked)"> Mayoreo ({{ money(it.precio_mayoreo) }})</label>
                                    </td>
                                    <td class="px-2 py-2 whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1">
                                            <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 font-bold" @click="cambiarCant(i, -1)">−</button>
                                            <input v-model="it.cantidad" type="number" step="any" min="0" class="w-16 rounded-lg border border-slate-600 bg-slate-900 px-1 py-1 text-center">
                                            <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 font-bold" @click="cambiarCant(i, 1)">+</button>
                                        </span>
                                    </td>
                                    <td class="px-2 py-2"><input v-model="it.descuento" type="number" step="any" min="0" class="w-24 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                    <td class="px-2 py-2 font-bold">{{ money(it.cantidad * it.precio - (it.descuento || 0)) }}</td>
                                    <td class="px-2 py-2"><button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="items.splice(i, 1)">✕ Quitar</button></td>
                                </tr>
                                <tr v-if="!items.length"><td colspan="6" class="px-2 py-8 text-center text-slate-400">No hay productos agregados a la cotización.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                        <h3 class="mb-3 font-semibold">Cliente</h3>
                        <div class="relative mb-3">
                            <label :class="lblCls">Buscar / Nombre del cliente</label>
                            <input v-model="clienteNombre" type="text" placeholder="Buscar cliente o escribe el nombre…" :class="inputCls" autocomplete="off" @input="onEscribirCliente">
                            <div v-if="mostrarResultadosClientes" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-56 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                                <div v-for="c in resultadosClientes" :key="c.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="clienteId = c.id; clienteNombre = c.nombre; mostrarResultadosClientes = false;">
                                    <b>{{ c.nombre }}</b> <span class="text-xs text-slate-400">{{ c.telefono || '' }} · {{ c.rfc || '' }}</span>
                                </div>
                                <div v-if="!resultadosClientes.length" class="px-3 py-3 text-slate-400">Sin cliente: queda como texto libre</div>
                            </div>
                        </div>
                        <button type="button" class="mb-3 rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="mostrarNuevoCliente = true">+ Nuevo Cliente</button>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label :class="lblCls">Vigencia (Días)</label><input v-model="form.vigencia_dias" type="number" min="1" :class="inputCls"></div>
                            <div><label :class="lblCls">Descuento Global</label>
                                <div class="flex gap-2">
                                    <select v-model="form.descuento_tipo" class="w-24 rounded-xl border border-slate-600 bg-slate-900 px-2 py-2.5"><option value="monto">Bs</option><option value="porcentaje">%</option></select>
                                    <input v-model="form.descuento_global" type="number" step="any" min="0" :class="inputCls">
                                </div></div>
                        </div>
                        <div class="mt-3"><label :class="lblCls">Condiciones (Modificable)</label><textarea v-model="form.condiciones" rows="3" placeholder="Condiciones comerciales…" :class="inputCls"></textarea></div>
                    </div>

                    <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                        <h3 class="mb-3 font-semibold">Resumen</h3>
                        <div class="flex justify-between py-0.5 text-slate-300"><span>Subtotal:</span><span>{{ money(subtotal) }}</span></div>
                        <div class="flex justify-between py-0.5 text-slate-300"><span>Descuento:</span><span>- {{ money(Math.min(descuentoCalc, Math.max(0, subtotal))) }}</span></div>
                        <div class="flex justify-between border-t border-dashed border-slate-600 py-1 text-lg font-bold"><span>Total:</span><span class="text-emerald-400">{{ money(total) }}</span></div>
                        <p v-if="form.errors.items_json" class="mt-2 text-sm text-red-400">{{ form.errors.items_json }}</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button type="submit" :disabled="form.processing || !items.length" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">💾 Guardar e Imprimir</button>
                            <button type="button" class="rounded-xl border border-slate-600 px-4 py-2.5 font-bold" @click="cancelarEdicion">Cancelar Edición</button>
                        </div>
                    </div>
                </div>
            </form>
        </template>

        <ClienteRapidoModal v-model="mostrarNuevoCliente" @creado="(c) => { clienteId = c.id; clienteNombre = c.nombre; }" />

        <style>
            @media print {
                body * { visibility: hidden; }
                #ticketPrint, #ticketPrint * { visibility: visible; }
                #ticketPrint { position: absolute; left: 0; top: 0; width: 80mm; }
            }
        </style>
    </div>
</template>
