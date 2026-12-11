<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import CantidadModal from '../../Components/pos/CantidadModal.vue';
import CartTable from '../../Components/pos/CartTable.vue';
import ClienteRapidoModal from '../../Components/pos/ClienteRapidoModal.vue';
import CobrarModal from '../../Components/pos/CobrarModal.vue';
import PricePickerModal from '../../Components/pos/PricePickerModal.vue';
import ScannerModal from '../../Components/pos/ScannerModal.vue';
import { buscarClientes, buscarProductos, money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
    posConfig: { type: Object, required: true },
    turnoAbierto: { type: Object, default: null },
    departamentos: { type: Array, default: () => [] },
    categoriasGasto: { type: Array, default: () => [] },
});

const page = usePage();
const pos = usePosStore();
const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';

const toast = ref(null);
let toastTimer = null;
function mostrarToast(msg, tipo = 'success') {
    toast.value = { msg, tipo };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.value = null; }, 4200);
}

const q = ref('');
const deptoActivo = ref(0);
const modoSugeridos = ref(false);
const productos = ref([]);
const cargando = ref(true);
let timerBusqueda = null;

async function cargarGrid() {
    cargando.value = true;
    try {
        const params = { limit: 120 };
        if (modoSugeridos.value) params.sugeridos = '1';
        else if (deptoActivo.value > 0) params.departamento_id = deptoActivo.value;
        productos.value = await buscarProductos(q.value, params);
    } catch (_) {
        productos.value = [];
    } finally {
        cargando.value = false;
    }
}
function onEscribir() {
    clearTimeout(timerBusqueda);
    timerBusqueda = setTimeout(cargarGrid, 250);
}

// Cliente POS
const qCliente = ref('');
const resultadosClientes = ref([]);
const mostrarResultadosCliente = ref(false);
const mostrarNuevoCliente = ref(false);
let timerCliente = null;
async function buscarCliente() {
    resultadosClientes.value = (await buscarClientes(qCliente.value)).slice(0, 10);
    mostrarResultadosCliente.value = true;
}
function onEscribirCliente() {
    clearTimeout(timerCliente);
    timerCliente = setTimeout(buscarCliente, 220);
}

const mostrarCobrar = ref(false);
const procesandoCobro = ref(false);
const errorCobro = ref('');

async function confirmarCobro(payloadParcial) {
    procesandoCobro.value = true;
    errorCobro.value = '';
    try {
        const r = await pos.cobrar(payloadParcial);
        mostrarCobrar.value = false;
        if (r.offline) mostrarToast('Sin conexión: venta guardada localmente y se sincronizará al reconectar.', 'warning');
        else mostrarToast(`Venta ${r.venta.folio} registrada · Total ${money(r.venta.total)} · Cambio ${money(r.venta.cambio)}`);
        cargarGrid();
    } catch (e) {
        errorCobro.value = e.message;
    } finally {
        procesandoCobro.value = false;
    }
}

async function sincronizarAhora() {
    const r = await pos.sincronizarPendientes();
    if (r.ok) mostrarToast(`Sincronizadas ${r.ok} venta(s)`);
    else if (r.errores?.length) mostrarToast(r.errores[0] + ' (quedó en cola)', 'error');
    else mostrarToast('No hay ventas pendientes', 'warning');
    cargarGrid();
}

const mostrarScanner = ref(false);
async function onCodigoScanner(codigo) {
    q.value = codigo;
    const rows = await buscarProductos(codigo, { limit: 5 });
    if (rows.length) {
        pos.seleccionarProducto(rows[0]);
        q.value = '';
    } else {
        mostrarToast('Código no encontrado: ' + codigo, 'warning');
    }
}

function onF12(e) {
    if (e.key === 'F12') {
        e.preventDefault();
        if (pos.ticket.items.length) mostrarCobrar.value = true;
    }
}

onMounted(() => {
    pos.inicializar(props.posConfig, 'sess_cajero_' + (page.props.auth?.user?.id ?? 1));
    cargarGrid();
    setTimeout(() => pos.refrescarCache().catch(() => {}), 600);
    document.addEventListener('keydown', onF12);
});
onBeforeUnmount(() => document.removeEventListener('keydown', onF12));
</script>

<template>
    <div>
        <div v-if="toast" class="fixed right-4 top-4 z-[90] max-w-sm rounded-xl px-4 py-3 font-bold text-white shadow-2xl"
            :class="toast.tipo === 'error' ? 'bg-red-600' : toast.tipo === 'warning' ? 'bg-amber-600' : 'bg-emerald-600'">{{ toast.msg }}</div>

        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">POS Visual - {{ props.posConfig.nombre_negocio }}</h1>
                <p class="text-sm text-blue-100">{{ page.props.sucursal?.nombre }} · {{ page.props.auth?.user?.nombre }}</p>
            </div>
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <button type="button" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25" @click="mostrarScanner = true">📷 Escanear</button>
                <button type="button" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25" @click="pos.abrirPantallaCliente()">🖥 Pantalla Cliente</button>
                <Link href="/ventas" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25">Ventas Clásicas</Link>
                <span v-if="props.turnoAbierto" class="rounded-full bg-emerald-500 px-3 py-1.5 text-xs font-bold">CAJA ABIERTA</span>
                <span v-else class="rounded-full bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-900">CAJA CERRADA</span>
            </div>
        </div>

        <div class="grid items-start gap-4 xl:grid-cols-[1fr_380px]">
            <div>

                <input v-model="q" type="text" placeholder="🔎 Buscar producto por nombre o código…" :class="inputCls" @input="onEscribir">

                <div class="my-3 flex flex-wrap gap-2">
                    <button type="button" class="rounded-full border px-3 py-1.5 text-xs font-bold" :class="!modoSugeridos && deptoActivo === 0 ? 'border-blue-500 bg-blue-600 text-white' : 'border-slate-600 text-slate-300'" @click="modoSugeridos = false; deptoActivo = 0; cargarGrid();">Todos</button>
                    <button type="button" class="rounded-full border px-3 py-1.5 text-xs font-bold" :class="modoSugeridos ? 'border-amber-500 bg-amber-500 text-slate-900' : 'border-slate-600 text-slate-300'" @click="modoSugeridos = true; cargarGrid();">⭐ Sugeridos / Más vendidos</button>
                    <button
                        v-for="d in props.departamentos" :key="d.id" type="button"
                        class="rounded-full border px-3 py-1.5 text-xs font-bold"
                        :class="!modoSugeridos && deptoActivo === d.id ? 'border-blue-500 bg-blue-600 text-white' : 'border-slate-600 text-slate-300'"
                        @click="modoSugeridos = false; deptoActivo = d.id; cargarGrid();"
                    >{{ d.nombre }}</button>
                </div>

                <div v-if="cargando" class="py-10 text-center text-slate-400">Cargando productos…</div>
                <div v-else-if="!productos.length" class="py-10 text-center text-slate-400">No se encontraron productos</div>
                <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <button
                        v-for="p in productos" :key="p.id" type="button"
                        class="rounded-2xl border border-slate-700 bg-slate-800 p-3 text-left hover:border-blue-500"
                        @click="pos.seleccionarProducto(p)"
                    >
                        <div class="mb-2 flex h-20 items-center justify-center overflow-hidden rounded-xl bg-slate-900 text-3xl">
                            <img v-if="p.imagen" :src="p.imagen" class="h-full w-full object-cover" alt="" @error="$event.target.remove()">
                            <span v-else>📦</span>
                        </div>
                        <div class="min-h-[2.2em] text-sm font-semibold">{{ p.descripcion }}</div>
                        <div class="font-bold text-emerald-400">
                            {{ money(p.precio_venta) }}
                            <span v-if="p.precios_adicionales?.length || p.tiene_componentes" class="text-blue-400">●</span>
                        </div>
                        <div class="text-xs text-slate-400">{{ p.usa_inventario ? 'Stock: ' + p.existencia : 'Sin control' }} · {{ p.codigo_barras || '' }}</div>
                    </button>
                </div>
            </div>

            <aside class="rounded-2xl border border-slate-700 bg-slate-800 p-4 xl:sticky xl:top-20">
                <div class="relative mb-2">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Cliente</label>
                    <input v-model="qCliente" type="text" placeholder="Buscar cliente…" :class="inputCls" autocomplete="off" @input="onEscribirCliente">
                    <div v-if="mostrarResultadosCliente && resultadosClientes.length" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-60 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                        <div v-for="c in resultadosClientes" :key="c.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="pos.asignarCliente(c); mostrarResultadosCliente = false; qCliente = '';">
                            <b>{{ c.nombre }}</b> <span class="text-xs text-slate-400">{{ c.telefono || '' }}</span>
                        </div>
                    </div>
                </div>
                <div class="mb-1 flex items-center gap-2">
                    <span class="text-sm font-semibold">{{ pos.ticket.cliente?.nombre ?? 'Cliente Genérico (Público General)' }}</span>
                    <button type="button" class="ml-auto rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="mostrarNuevoCliente = true">+ Crear</button>
                </div>
                <p class="mb-2 text-xs text-slate-400">¿No se halló el cliente? Presiona “+ Crear Nuevo”.</p>

                <div class="max-h-[42vh] overflow-auto">
                    <CartTable compact />
                </div>
                <p class="mt-1 text-xs text-slate-400">{{ pos.totales.n }} artículo(s) en carrito</p>

                <div class="mt-2">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Descuento (Bs)</label>
                    <input type="number" step="any" min="0" :value="pos.ticket.descuento || 0" :class="inputCls" @change="pos.setDescuentoTicket($event.target.value)">
                </div>

                <div class="mt-2 flex justify-between border-t border-dashed border-slate-600 pt-2 text-lg font-bold">
                    <span>TOTAL:</span><span>{{ money(pos.totales.total) }}</span>
                </div>
                <button type="button" class="mt-2 w-full rounded-xl bg-emerald-600 py-3 font-bold text-white hover:brightness-110 disabled:opacity-50" :disabled="!pos.ticket.items.length" @click="mostrarCobrar = true">
                    Cobrar Venta (F12)
                </button>
                <button v-if="pos.pendientesCount" type="button" class="mt-2 w-full rounded-lg bg-orange-600 px-3 py-2 text-sm font-bold text-white" @click="sincronizarAhora">
                    ↥ Sincronizar Ahora ({{ pos.pendientesCount }})
                </button>
            </aside>
        </div>

        <ScannerModal v-model="mostrarScanner" @codigo="onCodigoScanner" />
        <PricePickerModal v-model="pos.mostrarPrecio" />
        <CantidadModal v-model="pos.mostrarCantidad" />
        <CobrarModal v-model="mostrarCobrar" :config="props.posConfig" :error-msg="errorCobro" :procesando="procesandoCobro" @confirmar="confirmarCobro" />
        <ClienteRapidoModal v-model="mostrarNuevoCliente" @creado="(c) => pos.asignarCliente(c)" />
    </div>
</template>
