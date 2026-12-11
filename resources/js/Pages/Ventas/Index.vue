<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import CantidadModal from '../../Components/pos/CantidadModal.vue';
import CartTable from '../../Components/pos/CartTable.vue';
import ClienteRapidoModal from '../../Components/pos/ClienteRapidoModal.vue';
import CobrarModal from '../../Components/pos/CobrarModal.vue';
import PricePickerModal from '../../Components/pos/PricePickerModal.vue';
import ScannerModal from '../../Components/pos/ScannerModal.vue';
import { apiGet, apiPost, buscarClientes, buscarProductos, money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';

const props = defineProps({
    posConfig: { type: Object, required: true },
    turnoAbierto: { type: Object, default: null },
    departamentos: { type: Array, default: () => [] },
    categoriasGasto: { type: Array, default: () => [] },
});

const page = usePage();
const pos = usePosStore();
const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

// Toast simple
const toast = ref(null);
let toastTimer = null;
function mostrarToast(msg, tipo = 'success') {
    toast.value = { msg, tipo };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.value = null; }, 4200);
}

// Buscador de productos
const qProducto = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
let timerBusqueda = null;
async function buscar() {
    const bal = await pos.intentarBarcodeBalanza(qProducto.value.trim());
    if (bal.handled) {
        if (bal.error) mostrarToast(bal.error, 'warning');
        qProducto.value = '';
        resultados.value = [];
        mostrarResultados.value = false;
        return;
    }
    resultados.value = await buscarProductos(qProducto.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribirProducto() {
    clearTimeout(timerBusqueda);
    timerBusqueda = setTimeout(buscar, 220);
}
async function onEnterProducto(e) {
    e.preventDefault();
    const bal = await pos.intentarBarcodeBalanza(qProducto.value.trim());
    if (bal.handled) {
        if (bal.error) mostrarToast(bal.error, 'warning');
        qProducto.value = '';
        mostrarResultados.value = false;
        return;
    }
    const rows = await buscarProductos(qProducto.value, { limit: 5 });
    if (rows.length) {
        pos.seleccionarProducto(rows[0]);
        qProducto.value = '';
        mostrarResultados.value = false;
    }
}

// Asignar cliente
const mostrarAsignar = ref(false);
const mostrarNuevoCliente = ref(false);
const qCliente = ref('');
const resultadosClientes = ref([]);
let timerCliente = null;
async function buscarCliente() {
    resultadosClientes.value = (await buscarClientes(qCliente.value)).slice(0, 12);
}
function onEscribirCliente() {
    clearTimeout(timerCliente);
    timerCliente = setTimeout(buscarCliente, 220);
}

// Gasto rápido
const mostrarGasto = ref(false);
const gastoForm = useForm({ categoria_id: '', concepto: '', monto: '', afecta_caja: true });

// Ventas del día
const ventasHoy = ref([]);
async function cargarVentasHoy() {
    try { ventasHoy.value = await apiGet('/api/ventas-hoy'); } catch (_) {}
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
        if (r.offline) {
            mostrarToast('Sin conexión: venta guardada localmente y se sincronizará al reconectar.', 'warning');
        } else {
            mostrarToast(`Venta ${r.venta.folio} registrada · Total ${money(r.venta.total)}${r.venta.puntos_ganados ? ` · +${r.venta.puntos_ganados} puntos` : ''} · Cambio ${money(r.venta.cambio)}`);
        }
        await cargarVentasHoy();
        pos.refrescarCache().catch(() => {});
    } catch (e) {
        errorCobro.value = e.message;
    } finally {
        procesandoCobro.value = false;
    }
}

async function sincronizarAhora() {
    const r = await pos.sincronizarPendientes();
    if (r.ok) mostrarToast(`Sincronizadas ${r.ok} venta(s) pendiente(s)`);
    else if (r.errores?.length) mostrarToast(r.errores[0] + ' (la venta quedó en cola)', 'error');
    else mostrarToast('Sin conexión o sin pendientes por sincronizar', 'warning');
    await cargarVentasHoy();
}

const mostrarScanner = ref(false);
async function onCodigoScanner(codigo) {
    const bal = await pos.intentarBarcodeBalanza(codigo);
    if (bal.handled) {
        if (bal.error) mostrarToast(bal.error, 'warning');
        return;
    }
    qProducto.value = codigo;
    const rows = await buscarProductos(codigo, { limit: 5 });
    if (rows.length) {
        pos.seleccionarProducto(rows[0]);
        qProducto.value = '';
    } else {
        mostrarToast('Código no encontrado: ' + codigo, 'warning');
    }
}

// Detalle / devolución / cancelación
const mostrarDetalle = ref(false);
const detalle = ref(null);
const mostrarDevolucion = ref(false);
const devItemId = ref(null);
const devMax = ref(0);
const devCantidad = ref(0);
const devMotivo = ref('');
const mostrarCancelar = ref(false);
const cancelarId = ref(null);
const cancelPin = ref('');
const errorAccion = ref('');

async function verDetalle(id) {
    try {
        detalle.value = await apiGet(`/api/ventas/${id}`);
        mostrarDetalle.value = true;
    } catch (e) {
        mostrarToast(e.message, 'error');
    }
}
function abrirDevolucion(item) {
    devItemId.value = item.id;
    devMax.value = Number(item.cantidad) - Number(item.devuelto || 0);
    devCantidad.value = devMax.value;
    devMotivo.value = '';
    mostrarDetalle.value = false;
    mostrarDevolucion.value = true;
}
async function confirmarDevolucion() {
    errorAccion.value = '';
    try {
        const d = await apiPost(`/api/ventas/${detalle.value.id}/devoluciones`, {
            venta_item_id: devItemId.value,
            cantidad: parseFloat(devCantidad.value) || 0,
            motivo: devMotivo.value,
        });
        mostrarToast('Devolución registrada: ' + money(d.monto));
        mostrarDevolucion.value = false;
        await cargarVentasHoy();
        pos.refrescarCache().catch(() => {});
    } catch (e) {
        errorAccion.value = e.message;
    }
}
function abrirCancelar() {
    cancelarId.value = detalle.value.id;
    cancelPin.value = '';
    errorAccion.value = '';
    mostrarDetalle.value = false;
    mostrarCancelar.value = true;
}
async function confirmarCancelacion() {
    errorAccion.value = '';
    try {
        await apiPost(`/api/ventas/${cancelarId.value}/cancelar`, { pin: cancelPin.value || null });
        mostrarToast('Venta cancelada y stock repuesto.');
        mostrarCancelar.value = false;
        await cargarVentasHoy();
        pos.refrescarCache().catch(() => {});
    } catch (e) {
        errorAccion.value = e.message;
    }
}

const mostrarCotizaciones = ref(false);
const listaCotizaciones = ref([]);
async function abrirCotizaciones() {
    mostrarCotizaciones.value = true;
    try { listaCotizaciones.value = await apiGet('/api/cotizaciones-pendientes'); } catch (_) { listaCotizaciones.value = []; }
}
async function elegirCotizacion(id) {
    try {
        await pos.cargarCotizacion(id);
        mostrarCotizaciones.value = false;
        mostrarToast('Cotización cargada en el ticket');
    } catch (e) {
        mostrarToast(e.message, 'error');
    }
}

function reimprimirUltimo() {
    const id = localStorage.getItem('mm_ultimo_ticket');
    if (id) verDetalle(Number(id));
    else mostrarToast('Aún no hay tickets en esta sesión', 'warning');
}

function onF12(e) {
    if (e.key === 'F12') {
        e.preventDefault();
        if (pos.ticket.items.length) mostrarCobrar.value = true;
    }
}

onMounted(() => {
    pos.inicializar(props.posConfig, 'sess_cajero_' + (page.props.auth?.user?.id ?? 1));
    const cotId = new URLSearchParams(location.search).get('cotizacion');
    if (cotId) {
        pos.cargarCotizacion(Number(cotId))
            .then(() => mostrarToast('Cotización cargada en el ticket'))
            .catch(() => mostrarToast('No se pudo cargar la cotización', 'error'))
            .finally(() => window.history.replaceState({}, '', '/ventas'));
    }
    cargarVentasHoy();
    setTimeout(() => pos.refrescarCache().catch(() => {}), 600);
    document.addEventListener('keydown', onF12);
    setTimeout(() => document.getElementById('buscarProducto')?.focus(), 300);
});
onBeforeUnmount(() => document.removeEventListener('keydown', onF12));
</script>

<template>
    <div>
        <div v-if="toast" class="fixed right-4 top-4 z-[90] max-w-sm rounded-xl px-4 py-3 font-bold text-white shadow-2xl"
            :class="toast.tipo === 'error' ? 'bg-red-600' : toast.tipo === 'warning' ? 'bg-amber-600' : 'bg-emerald-600'">{{ toast.msg }}</div>

        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Ventas</h1>
                <p class="text-sm text-blue-100">{{ props.posConfig.nombre_negocio }} · Enter agrega · F12 cobrar · lector USB compatible</p>
            </div>
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <button type="button" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25" @click="mostrarScanner = true">📷 Escanear</button>
                <button type="button" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25" @click="pos.refrescarCache().then((n) => mostrarToast(`Catálogo actualizado (${n} productos)`)).catch(() => mostrarToast('Sin conexión: se usa la caché local', 'warning'))">⟳ Actualizar Catálogo</button>
                <button v-if="pos.pendientesCount" type="button" class="rounded-lg bg-orange-600 px-3 py-2 text-sm font-bold" @click="sincronizarAhora">↥ Sincronizar Ahora ({{ pos.pendientesCount }})</button>
                <span v-if="props.turnoAbierto" class="rounded-full bg-emerald-500 px-3 py-1.5 text-xs font-bold">CAJA ABIERTA</span>
                <span v-else class="rounded-full bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-900">CAJA CERRADA</span>
                <Link href="/cierre-caja" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25">Cerrar Caja</Link>
            </div>
        </div>

        <div class="mb-3 flex flex-wrap gap-2">
            <button
                v-for="(t, i) in pos.tickets" :key="t.id" type="button"
                class="rounded-xl border px-3 py-1.5 text-sm font-bold"
                :class="i === pos.activoIdx ? 'border-blue-500 bg-blue-600 text-white' : 'border-slate-600 text-slate-300'"
                @click="pos.activarTicket(i)"
            >{{ t.label }}{{ t.items.length ? ' · ' + t.items.length : '' }}</button>
            <button type="button" class="rounded-xl bg-emerald-600 px-3 py-1.5 text-sm font-bold text-white" @click="pos.nuevoTicket()">+ Nuevo</button>
        </div>

        <div class="grid items-start gap-4 xl:grid-cols-[1fr_360px]">
            <div class="space-y-4">
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4">
                    <div class="relative">
                        <input
                            id="buscarProducto" v-model="qProducto" type="text" autocomplete="off"
                            placeholder="Escanear código o buscar producto…"
                            class="w-full rounded-xl border border-slate-600 bg-slate-900 px-4 py-3 text-slate-100 outline-none focus:border-blue-500"
                            @input="onEscribirProducto" @keydown.enter="onEnterProducto" @focus="buscar"
                        >
                        <div v-if="mostrarResultados && resultados.length" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-80 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                            <div v-for="p in resultados" :key="p.id" class="flex cursor-pointer items-center justify-between border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="pos.seleccionarProducto(p); qProducto = ''; mostrarResultados = false;">
                                <span><b>{{ p.descripcion }}</b><br><span class="text-xs text-slate-400">{{ p.codigo_barras || '' }}{{ p.tipo_venta === 'granel' ? ' · x kg' : '' }}</span></span>
                                <span class="font-bold text-emerald-400">{{ money(p.precio_venta) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="font-semibold">Ticket actual</h3>
                        <button type="button" class="text-sm font-bold text-red-400 hover:underline" @click="confirm('¿Eliminar todos los productos del ticket?') && pos.vaciarTicket()">🗑 Eliminar Todo</button>
                    </div>
                    <CartTable />
                </div>

                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4">
                    <div class="mb-2 flex items-center gap-2">
                        <h3 class="font-semibold">Ventas del día y Devoluciones</h3>
                        <span class="flex-1"></span>
                        <button type="button" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="cargarVentasHoy">⟳ Actualizar</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Ticket</th><th class="px-2 py-2">Fecha</th><th class="px-2 py-2">Cliente</th><th class="px-2 py-2">Estado</th><th class="px-2 py-2">Total</th><th class="px-2 py-2">Acciones</th></tr></thead>
                            <tbody>
                                <tr v-for="v in ventasHoy" :key="v.id" class="border-b border-slate-700">
                                    <td class="px-2 py-2 font-bold">#{{ v.id }} <span class="text-xs text-slate-400">{{ v.folio || '' }}</span></td>
                                    <td class="px-2 py-2">{{ new Date(v.created_at).toLocaleString('es-BO') }}</td>
                                    <td class="px-2 py-2">{{ v.cliente_nombre || 'Público General' }}</td>
                                    <td class="px-2 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="v.estado === 'completada' ? 'bg-emerald-600' : 'bg-red-600'">{{ v.estado }}</span></td>
                                    <td class="px-2 py-2 font-bold">{{ money(v.total) }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">
                                        <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="verDetalle(v.id)">Detalle</button>
                                    </td>
                                </tr>
                                <tr v-if="!ventasHoy.length"><td colspan="6" class="px-2 py-6 text-center text-slate-400">Sin ventas hoy en esta sucursal</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4 xl:sticky xl:top-20">
                <button type="button" class="flex w-full items-center justify-between rounded-xl border border-slate-600 px-3 py-2.5 font-semibold hover:bg-slate-700" @click="mostrarAsignar = true">
                    <span>👤 {{ pos.ticket.cliente?.nombre ?? 'Público General' }}</span><span class="text-xs text-slate-400">[F4]</span>
                </button>
                <button v-if="pos.ticket.cliente" type="button" class="mt-2 w-full rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="pos.asignarCliente(null)">✕ Quitar cliente</button>

                <div class="mt-3 flex gap-2">
                    <button type="button" class="flex-1 rounded-lg border px-3 py-2 text-sm font-bold" :class="pos.modoMayoreo ? 'border-amber-500 bg-amber-500 text-slate-900' : 'border-slate-600'" @click="pos.modoMayoreo = !pos.modoMayoreo">M. Mayoreo</button>
                    <label class="flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold">
                        <input v-model="pos.agregarIva" type="checkbox" class="h-4 w-4 accent-blue-500"> Agregar IVA
                    </label>
                </div>

                <div class="mt-3 border-t border-dashed border-slate-600 pt-3">
                    <div class="flex justify-between py-0.5 text-slate-400"><span>Subtotal</span><span>{{ money(pos.totales.subtotal) }}</span></div>
                    <div class="my-2"><label :class="lblCls">Desc. Ticket (Bs)</label>
                        <input type="number" step="any" min="0" :value="pos.ticket.descuento || 0" :class="inputCls" @change="pos.setDescuentoTicket($event.target.value)"></div>
                    <div class="flex justify-between py-0.5 text-slate-400"><span>Descuento</span><span>- {{ money(pos.totales.descuento) }}</span></div>
                    <div class="flex justify-between py-1 text-lg font-bold"><span>Total:</span><span>{{ money(pos.totales.total) }}</span></div>
                    <p class="text-xs text-slate-400">{{ pos.totales.n }} producto(s) en la venta actual</p>
                </div>

                <button type="button" class="mt-3 w-full rounded-xl bg-emerald-600 py-3 font-bold text-white hover:brightness-110 disabled:opacity-50" :disabled="!pos.ticket.items.length" @click="mostrarCobrar = true">F12 - Cobrar</button>
                <button type="button" class="mt-2 w-full rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold" @click="pos.abrirPantallaCliente()">🖥 MONITOR CLIENTE</button>
                <button type="button" class="mt-2 w-full rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold" @click="reimprimirUltimo">🖨 Reimprimir Último Ticket</button>

                <div class="mt-3 flex flex-col gap-2">
                    <button type="button" class="rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold" @click="abrirCotizaciones">📄 Cargar Cotización</button>
                    <button type="button" class="rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold" @click="mostrarGasto = true">💸 Registrar Gasto</button>
                    <Link href="/cierre-caja" class="rounded-lg border border-slate-600 px-3 py-2 text-center text-sm font-bold">🔒 Cierre de Caja</Link>
                    <Link href="/pos" class="rounded-lg border border-slate-600 px-3 py-2 text-center text-sm font-bold">🧾 Abrir POS Visual (F11)</Link>
                </div>
            </div>
        </div>

        <!-- Modales POS -->
        <ScannerModal v-model="mostrarScanner" @codigo="onCodigoScanner" />
        <PricePickerModal v-model="pos.mostrarPrecio" />
        <CantidadModal v-model="pos.mostrarCantidad" />
        <CobrarModal v-model="mostrarCobrar" :config="props.posConfig" :error-msg="errorCobro" :procesando="procesandoCobro" @confirmar="confirmarCobro" />
        <ClienteRapidoModal v-model="mostrarNuevoCliente" @creado="(c) => pos.asignarCliente(c)" />

        <!-- Asignar cliente -->
        <div v-if="mostrarAsignar" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarAsignar = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Asignar Venta a Cliente</h3>
                <input v-model="qCliente" type="text" placeholder="Buscar cliente por nombre, NIT o celular…" :class="inputCls" @input="onEscribirCliente">
                <div class="mt-2 max-h-72 overflow-auto rounded-xl border border-slate-600">
                    <div v-for="c in resultadosClientes" :key="c.id" class="flex cursor-pointer items-center justify-between border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="pos.asignarCliente(c); mostrarAsignar = false;">
                        <span><b>{{ c.nombre }}</b><br><span class="text-xs text-slate-400">{{ c.telefono || '' }} · {{ c.rfc || '' }}</span></span>
                        <span class="text-xs text-slate-400">Saldo {{ money(c.saldo_actual) }}</span>
                    </div>
                    <div v-if="!resultadosClientes.length" class="px-3 py-3 text-slate-400">Sin resultados. Usa “Nuevo Cliente”.</div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white" @click="mostrarAsignar = false; mostrarNuevoCliente = true">+ Nuevo Cliente</button>
                    <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarAsignar = false">Cerrar</button>
                </div>
            </div>
        </div>

        <!-- Gasto rápido -->
        <div v-if="mostrarGasto" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarGasto = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Registrar Gasto</h3>
                <form @submit.prevent="gastoForm.post('/gastos', { preserveScroll: true, onSuccess: () => { mostrarGasto = false; gastoForm.reset(); } })">
                    <div class="mb-3"><label :class="lblCls">Categoría</label>
                        <select v-model="gastoForm.categoria_id" :class="inputCls"><option value="">General</option><option v-for="c in props.categoriasGasto" :key="c.id" :value="c.id">{{ c.nombre }}</option></select></div>
                    <div class="mb-3"><label :class="lblCls">Concepto</label><input v-model="gastoForm.concepto" type="text" required placeholder="Descripción del gasto" :class="inputCls"></div>
                    <div class="mb-3"><label :class="lblCls">Monto</label><input v-model="gastoForm.monto" type="number" step="any" min="0" required placeholder="0.00" :class="inputCls"></div>
                    <label class="flex items-center gap-2 text-sm"><input v-model="gastoForm.afecta_caja" type="checkbox" class="h-4 w-4 accent-orange-500"> Descontar de caja</label>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarGasto = false">Cancelar</button>
                        <button type="submit" :disabled="gastoForm.processing" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Registrar Gasto</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Cargar cotización -->
        <div v-if="mostrarCotizaciones" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarCotizaciones = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Cargar Cotización</h3>
                <button v-for="c in listaCotizaciones" :key="c.id" type="button" class="mb-2 flex w-full items-center justify-between rounded-xl border border-slate-600 px-3 py-2.5 font-semibold hover:bg-slate-700" @click="elegirCotizacion(c.id)">
                    <span>{{ c.folio || ('COT-' + c.id) }} · {{ c.cliente_nombre || 'Sin cliente' }}</span><b>{{ money(c.total) }}</b>
                </button>
                <p v-if="!listaCotizaciones.length" class="py-4 text-center text-slate-400">No hay cotizaciones pendientes</p>
                <div class="mt-3 flex justify-end"><button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarCotizaciones = false">Cerrar</button></div>
            </div>
        </div>

        <!-- Detalle de venta -->
        <div v-if="mostrarDetalle && detalle" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarDetalle = false">
            <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-2 text-lg font-semibold">Detalle de Ticket #{{ detalle.id }}</h3>
                <p class="text-sm text-slate-300">Cajero: {{ detalle.cajero_nombre || '' }} · Cliente: {{ detalle.cliente_nombre || 'Público General' }} · {{ detalle.created_at }}</p>
                <p class="mb-3 text-sm text-slate-300">Método: <b>{{ detalle.metodo_pago }}</b> · Estado: <b>{{ detalle.estado }}</b>{{ detalle.nota ? ' · Nota: ' + detalle.nota : '' }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Cant.</th><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Precio</th><th class="px-2 py-2">Importe</th><th class="px-2 py-2">Devuelto</th><th class="px-2 py-2"></th></tr></thead>
                        <tbody>
                            <tr v-for="i in detalle.items" :key="i.id" class="border-b border-slate-700">
                                <td class="px-2 py-2">{{ i.cantidad }}</td><td class="px-2 py-2">{{ i.descripcion }}</td>
                                <td class="px-2 py-2">{{ money(i.precio_unitario) }}</td><td class="px-2 py-2">{{ money(i.importe) }}</td>
                                <td class="px-2 py-2">{{ i.devuelto || 0 }}</td>
                                <td class="px-2 py-2">
                                    <button v-if="detalle.estado === 'completada' && Number(i.cantidad) > Number(i.devuelto || 0)" type="button" class="rounded-lg bg-orange-600 px-2 py-1 text-xs font-bold text-white" @click="abrirDevolucion(i)">Devolver</button>
                                </td>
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
                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <button v-if="detalle.estado === 'completada'" type="button" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white" @click="abrirCancelar">Cancelar venta completa</button>
                    <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarDetalle = false">Cerrar</button>
                </div>
            </div>
        </div>

        <!-- Devolución -->
        <div v-if="mostrarDevolucion" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarDevolucion = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Registrar Devolución</h3>
                <p v-if="errorAccion" class="mb-2 rounded-lg bg-red-500/10 p-2 text-sm font-semibold text-red-400">{{ errorAccion }}</p>
                <p class="mb-2 text-sm text-slate-400">Cantidad máxima a devolver: <b>{{ devMax }}</b></p>
                <label :class="lblCls">Cantidad</label><input v-model="devCantidad" type="number" step="any" min="0" :max="devMax" :class="inputCls">
                <label class="mb-1 mt-3 block text-xs font-bold uppercase text-slate-400">Motivo</label><input v-model="devMotivo" type="text" placeholder="Motivo de la devolución" :class="inputCls">
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarDevolucion = false">Cancelar</button>
                    <button type="button" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white" @click="confirmarDevolucion">Confirmar Devolución</button>
                </div>
            </div>
        </div>

        <!-- Cancelar venta -->
        <div v-if="mostrarCancelar" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarCancelar = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-2 text-lg font-semibold">Cancelar Venta Completa</h3>
                <p class="mb-3 text-sm text-slate-400">Se repondrá el stock y se revertirán puntos/saldo. Los administradores no necesitan PIN (déjalo vacío).</p>
                <p v-if="errorAccion" class="mb-2 rounded-lg bg-red-500/10 p-2 text-sm font-semibold text-red-400">{{ errorAccion }}</p>
                <label :class="lblCls">PIN administrativo</label><input v-model="cancelPin" type="password" placeholder="PIN (si no eres Admin)" :class="inputCls">
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarCancelar = false">Cancelar</button>
                    <button type="button" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white" @click="confirmarCancelacion">Sí, cancelar venta</button>
                </div>
            </div>
        </div>
    </div>
</template>
