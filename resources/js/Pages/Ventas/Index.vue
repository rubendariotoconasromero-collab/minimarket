<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import {
    CloudUpload, FileText, Lock, MonitorSmartphone, Printer, RefreshCw, ScanLine,
    Search, ShoppingCart, Store, Trash2, UserRound, Wallet, X,
} from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import CantidadModal from '../../Components/pos/CantidadModal.vue';
import CartTable from '../../Components/pos/CartTable.vue';
import ClienteRapidoModal from '../../Components/pos/ClienteRapidoModal.vue';
import CobrarModal from '../../Components/pos/CobrarModal.vue';
import PricePickerModal from '../../Components/pos/PricePickerModal.vue';
import ScannerModal from '../../Components/pos/ScannerModal.vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { apiGet, apiPost, buscarClientes, buscarProductos, money } from '../../lib/api';
import { useConfirm } from '../../lib/useConfirm';
import { usePosStore } from '../../stores/pos';
import { useUiStore } from '../../stores/ui';

const props = defineProps({
    posConfig: { type: Object, required: true },
    turnoAbierto: { type: Object, default: null },
    departamentos: { type: Array, default: () => [] },
    categoriasGasto: { type: Array, default: () => [] },
});

const page = usePage();
const pos = usePosStore();
const ui = useUiStore();
const { confirmar } = useConfirm();

function mostrarToast(msg, tipo = 'success') {
    if (tipo === 'error') ui.error(msg);
    else if (tipo === 'warning') ui.warning(msg);
    else ui.success(msg);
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
function elegirProducto(p) {
    pos.seleccionarProducto(p);
    qProducto.value = '';
    mostrarResultados.value = false;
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
function guardarGasto() {
    gastoForm.post('/gastos', {
        preserveScroll: true,
        onSuccess: () => { mostrarGasto.value = false; gastoForm.reset(); },
    });
}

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

async function vaciarTicketConfirmado() {
    const ok = await confirmar({
        titulo: 'Vaciar ticket',
        mensaje: '¿Eliminar todos los productos del ticket actual?',
        textoConfirmar: 'Sí, vaciar',
        tono: 'danger',
    });
    if (ok) pos.vaciarTicket();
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

const columnasVentas = [
    { key: 'ticket', label: 'Ticket' },
    { key: 'fecha', label: 'Fecha' },
    { key: 'cliente', label: 'Cliente' },
    { key: 'estado', label: 'Estado' },
    { key: 'total', label: 'Total', align: 'right' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const columnasDetalle = [
    { key: 'cantidad', label: 'Cant.', align: 'right' },
    { key: 'descripcion', label: 'Producto' },
    { key: 'precio', label: 'Precio', align: 'right' },
    { key: 'importe', label: 'Importe', align: 'right' },
    { key: 'devuelto', label: 'Devuelto', align: 'right' },
    { key: 'acciones', label: '', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader
            title="Ventas"
            :subtitle="`${props.posConfig.nombre_negocio} · Enter agrega · F12 cobrar · lector USB compatible`"
            :icon="ShoppingCart"
        >
            <template #actions>
                <AppButton variant="secondary" size="sm" :icon="ScanLine" @click="mostrarScanner = true">Escanear</AppButton>
                <AppButton
                    variant="secondary" size="sm" :icon="RefreshCw"
                    @click="pos.refrescarCache().then((n) => mostrarToast(`Catálogo actualizado (${n} productos)`)).catch(() => mostrarToast('Sin conexión: se usa la caché local', 'warning'))"
                >Actualizar catálogo</AppButton>
                <AppButton v-if="pos.pendientesCount" variant="danger" size="sm" :icon="CloudUpload" @click="sincronizarAhora">
                    Sincronizar ({{ pos.pendientesCount }})
                </AppButton>
                <StatusBadge v-if="props.turnoAbierto" status="abierta" label="CAJA ABIERTA" />
                <AppBadge v-else tone="warning">CAJA CERRADA</AppBadge>
                <AppButton as="link" href="/cierre-caja" variant="secondary" size="sm" :icon="Lock">Cerrar caja</AppButton>
            </template>
        </PageHeader>

        <div class="ticket-tabs" role="tablist" aria-label="Tickets abiertos">
            <button
                v-for="(t, i) in pos.tickets" :key="t.id" type="button" role="tab"
                class="ticket-tab" :class="{ 'ticket-tab--active': i === pos.activoIdx }"
                :aria-selected="i === pos.activoIdx"
                @click="pos.activarTicket(i)"
            >{{ t.label }}{{ t.items.length ? ' · ' + t.items.length : '' }}</button>
            <AppButton variant="success" size="sm" @click="pos.nuevoTicket()">+ Nuevo ticket</AppButton>
        </div>

        <div class="ventas-grid">
            <div class="ventas-main">
                <section class="card">
                    <div class="search-wrap">
                        <AppInput
                            id="buscarProducto" v-model="qProducto" type="text" size="lg" autocomplete="off"
                            aria-label="Buscar producto"
                            placeholder="Escanear código o buscar producto…"
                            @input="onEscribirProducto" @keydown.enter="onEnterProducto" @focus="buscar"
                        >
                            <template #prefix><Search :size="18" /></template>
                        </AppInput>
                        <div v-if="mostrarResultados && resultados.length" class="search-results">
                            <button
                                v-for="p in resultados" :key="p.id" type="button" class="search-item"
                                @click="elegirProducto(p)"
                            >
                                <span class="search-item__info">
                                    <b>{{ p.descripcion }}</b>
                                    <span class="search-item__meta">{{ p.codigo_barras || '' }}{{ p.tipo_venta === 'granel' ? ' · x kg' : '' }}</span>
                                </span>
                                <b class="num text-success-text">{{ money(p.precio_venta) }}</b>
                            </button>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head">
                        <h2 class="card-title">Ticket actual</h2>
                        <AppButton variant="ghost" size="sm" :icon="Trash2" class="danger-ghost" @click="vaciarTicketConfirmado">Eliminar todo</AppButton>
                    </div>
                    <CartTable />
                </section>

                <section class="card">
                    <div class="card-head">
                        <h2 class="card-title">Ventas del día y devoluciones</h2>
                        <AppButton variant="secondary" size="sm" :icon="RefreshCw" @click="cargarVentasHoy">Actualizar</AppButton>
                    </div>
                    <AppTable :columns="columnasVentas" :rows="ventasHoy" dense empty-title="Sin ventas hoy en esta sucursal">
                        <template #cell-ticket="{ row }">
                            <b>#{{ row.id }}</b> <span class="text-xs text-muted">{{ row.folio || '' }}</span>
                        </template>
                        <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                        <template #cell-cliente="{ row }">{{ row.cliente_nombre || 'Público General' }}</template>
                        <template #cell-estado="{ row }"><StatusBadge :status="row.estado" /></template>
                        <template #cell-total="{ row }"><b class="num">{{ money(row.total) }}</b></template>
                        <template #cell-acciones="{ row }">
                            <AppButton variant="secondary" size="sm" @click="verDetalle(row.id)">Detalle</AppButton>
                        </template>
                    </AppTable>
                </section>
            </div>

            <aside class="resumen-panel">
                <AppButton variant="secondary" block class="cliente-btn" :icon="UserRound" @click="mostrarAsignar = true">
                    <span class="cliente-btn__txt">{{ pos.ticket.cliente?.nombre ?? 'Público General' }}</span>
                </AppButton>
                <AppButton v-if="pos.ticket.cliente" variant="ghost" size="sm" block @click="pos.asignarCliente(null)">
                    <X :size="14" /> Quitar cliente
                </AppButton>

                <div class="modos">
                    <button type="button" class="modo" :class="{ 'modo--activo': pos.modoMayoreo }" @click="pos.modoMayoreo = !pos.modoMayoreo">
                        Precio mayoreo
                    </button>
                    <AppCheckbox v-model="pos.agregarIva" label="Agregar IVA" class="modo-check" />
                </div>

                <div class="totales">
                    <div class="totales__row"><span>Subtotal</span><span class="num">{{ money(pos.totales.subtotal) }}</span></div>
                    <AppField label="Descuento del ticket (Bs)" class="mt-2">
                        <AppInput
                            type="number" step="any" min="0" inputmode="decimal"
                            :model-value="pos.ticket.descuento || 0"
                            @change="pos.setDescuentoTicket($event.target.value)"
                        />
                    </AppField>
                    <div class="totales__row"><span>Descuento</span><span class="num">- {{ money(pos.totales.descuento) }}</span></div>
                    <div class="totales__total"><span>Total</span><span class="num">{{ money(pos.totales.total) }}</span></div>
                    <p class="totales__hint">{{ pos.totales.n }} producto(s) en la venta actual</p>
                </div>

                <AppButton variant="success" size="xl" block :disabled="!pos.ticket.items.length" @click="mostrarCobrar = true">
                    Cobrar (F12)
                </AppButton>
                <div class="acciones-secundarias">
                    <AppButton variant="secondary" size="sm" block :icon="MonitorSmartphone" @click="pos.abrirPantallaCliente()">Monitor cliente</AppButton>
                    <AppButton variant="secondary" size="sm" block :icon="Printer" @click="reimprimirUltimo">Reimprimir último</AppButton>
                    <AppButton variant="secondary" size="sm" block :icon="FileText" @click="abrirCotizaciones">Cargar cotización</AppButton>
                    <AppButton variant="secondary" size="sm" block :icon="Wallet" @click="mostrarGasto = true">Registrar gasto</AppButton>
                    <AppButton as="link" href="/cierre-caja" variant="secondary" size="sm" block :icon="Lock">Cierre de caja</AppButton>
                    <AppButton as="link" href="/pos" variant="secondary" size="sm" block :icon="Store">Abrir POS Visual (F11)</AppButton>
                </div>
            </aside>
        </div>

        <!-- Modales POS -->
        <ScannerModal v-model="mostrarScanner" @codigo="onCodigoScanner" />
        <PricePickerModal v-model="pos.mostrarPrecio" />
        <CantidadModal v-model="pos.mostrarCantidad" />
        <CobrarModal v-model="mostrarCobrar" :config="props.posConfig" :error-msg="errorCobro" :procesando="procesandoCobro" @confirmar="confirmarCobro" />
        <ClienteRapidoModal v-model="mostrarNuevoCliente" @creado="(c) => pos.asignarCliente(c)" />

        <AppModal v-model="mostrarAsignar" title="Asignar venta a cliente" size="sm">
            <AppField label="Buscar cliente">
                <AppInput v-model="qCliente" type="text" placeholder="Nombre, NIT o celular…" @input="onEscribirCliente">
                    <template #prefix><Search :size="16" /></template>
                </AppInput>
            </AppField>
            <div class="lista-resultados">
                <button v-for="c in resultadosClientes" :key="c.id" type="button" class="lista-item" @click="pos.asignarCliente(c); mostrarAsignar = false;">
                    <span class="lista-item__info">
                        <b>{{ c.nombre }}</b>
                        <span class="lista-item__meta">{{ c.telefono || '' }} · {{ c.rfc || '' }}</span>
                    </span>
                    <span class="lista-item__meta">Saldo {{ money(c.saldo_actual) }}</span>
                </button>
                <p v-if="!resultadosClientes.length" class="lista-vacia">Sin resultados. Usa “Nuevo cliente”.</p>
            </div>
            <template #footer>
                <AppButton variant="secondary" @click="mostrarAsignar = false; mostrarNuevoCliente = true">+ Nuevo cliente</AppButton>
                <AppButton variant="ghost" @click="mostrarAsignar = false">Cerrar</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarGasto" title="Registrar gasto" size="sm">
            <form id="gasto-rapido-form" @submit.prevent="guardarGasto">
                <AppField label="Categoría" class="mb-3">
                    <AppSelect v-model="gastoForm.categoria_id">
                        <option value="">General</option>
                        <option v-for="c in props.categoriasGasto" :key="c.id" :value="c.id">{{ c.nombre }}</option>
                    </AppSelect>
                </AppField>
                <AppField label="Concepto" class="mb-3">
                    <AppInput v-model="gastoForm.concepto" type="text" required placeholder="Descripción del gasto" />
                </AppField>
                <AppField label="Monto (Bs)" class="mb-3">
                    <AppInput v-model="gastoForm.monto" type="number" step="any" min="0" required placeholder="0.00" />
                </AppField>
                <AppCheckbox v-model="gastoForm.afecta_caja" label="Descontar de caja" />
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarGasto = false">Cancelar</AppButton>
                <AppButton type="submit" form="gasto-rapido-form" variant="danger" :loading="gastoForm.processing">Registrar gasto</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarCotizaciones" title="Cargar cotización" size="sm">
            <div class="lista-resultados">
                <button v-for="c in listaCotizaciones" :key="c.id" type="button" class="lista-item" @click="elegirCotizacion(c.id)">
                    <span class="lista-item__info">
                        <b>{{ c.folio || ('COT-' + c.id) }}</b>
                        <span class="lista-item__meta">{{ c.cliente_nombre || 'Sin cliente' }}</span>
                    </span>
                    <b class="num">{{ money(c.total) }}</b>
                </button>
                <p v-if="!listaCotizaciones.length" class="lista-vacia">No hay cotizaciones pendientes.</p>
            </div>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarCotizaciones = false">Cerrar</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarDetalle" :title="detalle ? `Detalle de ticket #${detalle.id}` : 'Detalle de ticket'" size="lg">
            <template v-if="detalle">
                <p class="detalle-meta">Cajero: {{ detalle.cajero_nombre || '' }} · Cliente: {{ detalle.cliente_nombre || 'Público General' }} · {{ detalle.created_at }}</p>
                <p class="detalle-meta">Método: <b>{{ detalle.metodo_pago }}</b> · Estado: <b>{{ detalle.estado }}</b>{{ detalle.nota ? ' · Nota: ' + detalle.nota : '' }}</p>
                <AppTable :columns="columnasDetalle" :rows="detalle.items" dense>
                    <template #cell-cantidad="{ row }"><span class="num">{{ row.cantidad }}</span></template>
                    <template #cell-descripcion="{ row }">{{ row.descripcion }}</template>
                    <template #cell-precio="{ row }"><span class="num">{{ money(row.precio_unitario) }}</span></template>
                    <template #cell-importe="{ row }"><span class="num">{{ money(row.importe) }}</span></template>
                    <template #cell-devuelto="{ row }"><span class="num">{{ row.devuelto || 0 }}</span></template>
                    <template #cell-acciones="{ row }">
                        <AppButton
                            v-if="detalle.estado === 'completada' && Number(row.cantidad) > Number(row.devuelto || 0)"
                            variant="danger" size="sm" @click="abrirDevolucion(row)"
                        >Devolver</AppButton>
                    </template>
                </AppTable>
                <div class="detalle-totales">
                    <div class="totales__row"><span>Subtotal</span><span class="num">{{ money(detalle.subtotal) }}</span></div>
                    <div class="totales__row"><span>Descuento</span><span class="num">- {{ money(detalle.descuento) }}</span></div>
                    <div class="totales__row"><span>Devoluciones</span><span class="num text-danger-text">- {{ money(detalle.total_devoluciones) }}</span></div>
                    <div class="totales__total"><span>Total neto</span><span class="num">{{ money(detalle.total_neto) }}</span></div>
                </div>
            </template>
            <template #footer>
                <AppButton v-if="detalle?.estado === 'completada'" variant="danger" @click="abrirCancelar">Cancelar venta completa</AppButton>
                <AppButton variant="secondary" @click="mostrarDetalle = false">Cerrar</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarDevolucion" title="Registrar devolución" size="sm">
            <p v-if="errorAccion" class="error-box">{{ errorAccion }}</p>
            <p class="detalle-meta">Cantidad máxima a devolver: <b>{{ devMax }}</b></p>
            <AppField label="Cantidad" class="mb-3">
                <AppInput v-model="devCantidad" type="number" step="any" min="0" :max="devMax" />
            </AppField>
            <AppField label="Motivo">
                <AppInput v-model="devMotivo" type="text" placeholder="Motivo de la devolución" />
            </AppField>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarDevolucion = false">Cancelar</AppButton>
                <AppButton variant="danger" @click="confirmarDevolucion">Confirmar devolución</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarCancelar" title="Cancelar venta completa" size="sm">
            <p class="detalle-meta">Se repondrá el stock y se revertirán puntos/saldo. Los administradores no necesitan PIN (déjalo vacío).</p>
            <p v-if="errorAccion" class="error-box">{{ errorAccion }}</p>
            <AppField label="PIN administrativo">
                <AppInput v-model="cancelPin" type="password" placeholder="PIN (si no eres Admin)" />
            </AppField>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarCancelar = false">Cancelar</AppButton>
                <AppButton variant="danger" @click="confirmarCancelacion">Sí, cancelar venta</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.ticket-tabs { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 14px; }
.ticket-tab {
    border: 1px solid var(--line-strong); background: var(--surface); color: var(--fg-2);
    border-radius: 10px; padding: 8px 12px; font: inherit; font-size: 13px; font-weight: 700;
    cursor: pointer; min-height: 38px;
}
.ticket-tab:hover { background: var(--surface-2); }
.ticket-tab:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.ticket-tab--active { background: var(--brand-solid); border-color: var(--brand-solid); color: var(--brand-fg); }

.ventas-grid { display: grid; align-items: start; gap: 16px; }
@media (min-width: 1280px) { .ventas-grid { grid-template-columns: minmax(0, 1fr) 370px; } }
.ventas-main { display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 16px; box-shadow: var(--shadow-sm); }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; flex-wrap: wrap; }
.card-title { margin: 0; font-size: 15px; font-weight: 700; color: var(--fg); }
.danger-ghost { color: var(--danger-text); }
.danger-ghost:hover { background: var(--danger-soft); color: var(--danger-text); }

.search-wrap { position: relative; }
.search-results {
    position: absolute; left: 0; right: 0; top: calc(100% + 6px); z-index: 30;
    max-height: 320px; overflow-y: auto;
    background: var(--surface); border: 1px solid var(--line); border-radius: 14px;
    box-shadow: var(--shadow-lg); padding: 6px;
}
.search-item {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    width: 100%; text-align: left; padding: 9px 10px; border: 0; border-radius: 10px;
    background: transparent; color: var(--fg); font: inherit; font-size: 13.5px; cursor: pointer;
}
.search-item:hover { background: var(--surface-2); }
.search-item:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.search-item__info { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.search-item__meta { font-size: 11.5px; color: var(--muted); }

.resumen-panel {
    background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg);
    padding: 16px; box-shadow: var(--shadow-sm); display: flex; flex-direction: column; gap: 8px;
}
@media (min-width: 1280px) { .resumen-panel { position: sticky; top: 82px; } }
.cliente-btn { justify-content: flex-start; min-height: 44px; }
.cliente-btn__txt { overflow: hidden; text-overflow: ellipsis; }
.modos { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.modo {
    flex: 1 1 130px; min-height: 40px; border-radius: 10px;
    border: 1px solid var(--line-strong); background: var(--surface); color: var(--fg);
    font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer;
}
.modo:hover { background: var(--surface-2); }
.modo:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.modo--activo { border-color: var(--warning); background: var(--warning-soft); color: var(--warning-fg); }
.modo-check { flex: 1 1 130px; }
.totales { border-top: 1px dashed var(--line); padding-top: 10px; }
.totales__row { display: flex; justify-content: space-between; padding: 3px 0; color: var(--muted); font-size: 13.5px; }
.totales__total { display: flex; justify-content: space-between; align-items: baseline; padding: 6px 0 2px; font-size: 32px; font-weight: 800; letter-spacing: -0.02em; color: var(--fg); }
.totales__hint { margin: 0; font-size: 12px; color: var(--muted); }
.acciones-secundarias { display: flex; flex-direction: column; gap: 6px; }
.lista-resultados { max-height: 280px; overflow-y: auto; border: 1px solid var(--line); border-radius: 12px; margin-top: 8px; }
.lista-item {
    display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%;
    padding: 10px 12px; border: 0; border-bottom: 1px solid var(--line); background: transparent;
    color: var(--fg); font: inherit; font-size: 13px; text-align: left; cursor: pointer;
}
.lista-item:last-child { border-bottom: 0; }
.lista-item:hover { background: var(--surface-2); }
.lista-item:focus-visible { outline: none; box-shadow: inset 0 0 0 3px var(--ring); }
.lista-item__info { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.lista-item__meta { font-size: 11.5px; color: var(--muted); }
.lista-vacia { margin: 0; padding: 14px; text-align: center; color: var(--muted); font-size: 13px; }
.detalle-meta { margin: 0 0 8px; font-size: 13px; color: var(--muted); }
.detalle-totales { margin-top: 12px; border-top: 1px dashed var(--line); padding-top: 10px; }
.detalle-totales .totales__total { font-size: 18px; }
.error-box {
    margin: 0 0 10px; padding: 10px 12px; border-radius: 10px;
    background: var(--danger-soft); color: var(--danger-text);
    border: 1px solid var(--danger); font-size: 13px; font-weight: 700;
}
.num { font-variant-numeric: tabular-nums; }
</style>
