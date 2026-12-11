<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { CloudUpload, MonitorSmartphone, Package, ScanLine, Search, Star, Store } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import CantidadModal from '../../Components/pos/CantidadModal.vue';
import CartTable from '../../Components/pos/CartTable.vue';
import ClienteRapidoModal from '../../Components/pos/ClienteRapidoModal.vue';
import CobrarModal from '../../Components/pos/CobrarModal.vue';
import PricePickerModal from '../../Components/pos/PricePickerModal.vue';
import ScannerModal from '../../Components/pos/ScannerModal.vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppSkeleton from '../../Components/ui/AppSkeleton.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { buscarClientes, buscarProductos, money } from '../../lib/api';
import { usePosStore } from '../../stores/pos';
import { useUiStore } from '../../stores/ui';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
    posConfig: { type: Object, required: true },
    turnoAbierto: { type: Object, default: null },
    departamentos: { type: Array, default: () => [] },
    categoriasGasto: { type: Array, default: () => [] },
});

const page = usePage();
const pos = usePosStore();
const ui = useUiStore();
function mostrarToast(msg, tipo = 'success') {
    if (tipo === 'error') ui.error(msg);
    else if (tipo === 'warning') ui.warning(msg);
    else ui.success(msg);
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

function stockProducto(p) {
    if (!p.usa_inventario) return null;
    const existencia = Number(p.existencia ?? 0);
    if (existencia <= 0) return { label: 'Agotado', tone: 'danger' };
    if (Number(p.minimo ?? 0) > 0 && existencia <= Number(p.minimo)) return { label: `Bajo · ${existencia}`, tone: 'warning' };
    return { label: `Stock ${existencia}`, tone: 'gray' };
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
        <PageHeader
            title="POS Visual"
            :subtitle="`${props.posConfig.nombre_negocio} · ${page.props.sucursal?.nombre ?? ''} · ${page.props.auth?.user?.nombre ?? ''}`"
            :icon="Store"
        >
            <template #actions>
                <AppButton variant="secondary" size="sm" :icon="ScanLine" @click="mostrarScanner = true">Escanear</AppButton>
                <AppButton variant="secondary" size="sm" :icon="MonitorSmartphone" @click="pos.abrirPantallaCliente()">Pantalla cliente</AppButton>
                <AppButton as="link" href="/ventas" variant="secondary" size="sm">Ventas clásicas</AppButton>
                <StatusBadge v-if="props.turnoAbierto" status="abierta" label="CAJA ABIERTA" />
                <AppBadge v-else tone="warning">CAJA CERRADA</AppBadge>
            </template>
        </PageHeader>

        <div class="pos-grid">
            <div class="pos-catalogo">
                <AppInput v-model="q" type="text" size="lg" aria-label="Buscar producto" placeholder="Buscar producto por nombre o código…" @input="onEscribir">
                    <template #prefix><Search :size="18" /></template>
                </AppInput>

                <div class="chips">
                    <button type="button" class="chip" :class="{ 'chip--activo': !modoSugeridos && deptoActivo === 0 }" @click="modoSugeridos = false; deptoActivo = 0; cargarGrid();">Todos</button>
                    <button type="button" class="chip" :class="{ 'chip--sugeridos': modoSugeridos }" @click="modoSugeridos = true; cargarGrid();">
                        <Star :size="14" aria-hidden="true" /> Sugeridos / Más vendidos
                    </button>
                    <button
                        v-for="d in props.departamentos" :key="d.id" type="button" class="chip"
                        :class="{ 'chip--activo': !modoSugeridos && deptoActivo === d.id }"
                        @click="modoSugeridos = false; deptoActivo = d.id; cargarGrid();"
                    >{{ d.nombre }}</button>
                </div>

                <div v-if="cargando" class="prod-grid" aria-label="Cargando productos">
                    <div v-for="i in 8" :key="i" class="prod-card prod-card--skeleton">
                        <AppSkeleton :lines="3" />
                    </div>
                </div>
                <div v-else-if="!productos.length" class="pos-vacio">
                    <EmptyState title="No se encontraron productos" hint="Prueba con otro nombre, código o departamento" />
                </div>
                <div v-else class="prod-grid">
                    <button
                        v-for="p in productos" :key="p.id" type="button" class="prod-card"
                        @click="pos.seleccionarProducto(p)"
                    >
                        <span class="prod-thumb">
                            <img v-if="p.imagen" :src="p.imagen" alt="" @error="$event.target.remove()">
                            <Package v-else :size="34" aria-hidden="true" />
                        </span>
                        <span class="prod-nombre">{{ p.descripcion }}</span>
                        <span class="prod-precio num">
                            {{ money(p.precio_venta) }}
                            <span v-if="p.precios_adicionales?.length || p.tiene_componentes" class="prod-extra" aria-hidden="true">●</span>
                        </span>
                        <span class="prod-stock">
                            <template v-if="stockProducto(p)">
                                <StatusBadge :tone="stockProducto(p).tone">{{ stockProducto(p).label }}</StatusBadge>
                            </template>
                            <span v-else class="prod-stock__txt">Sin control</span>
                            <span class="prod-codigo">{{ p.codigo_barras || '' }}</span>
                        </span>
                    </button>
                </div>
            </div>

            <aside class="pos-panel">
                <div class="pos-cliente">
                    <AppField label="Cliente">
                        <AppInput v-model="qCliente" type="text" placeholder="Buscar cliente…" autocomplete="off" @input="onEscribirCliente">
                            <template #prefix><Search :size="16" /></template>
                        </AppInput>
                    </AppField>
                    <div v-if="mostrarResultadosCliente && resultadosClientes.length" class="cliente-results">
                        <button
                            v-for="c in resultadosClientes" :key="c.id" type="button" class="cliente-item"
                            @click="pos.asignarCliente(c); mostrarResultadosCliente = false; qCliente = '';"
                        >
                            <b>{{ c.nombre }}</b> <span class="cliente-item__meta">{{ c.telefono || '' }}</span>
                        </button>
                    </div>
                    <div class="pos-cliente-actual">
                        <span class="pos-cliente-actual__nombre">{{ pos.ticket.cliente?.nombre ?? 'Público General' }}</span>
                        <AppButton variant="secondary" size="sm" @click="mostrarNuevoCliente = true">+ Crear</AppButton>
                    </div>
                    <p class="pos-hint">¿No se halló el cliente? Presiona “+ Crear”.</p>
                </div>

                <div class="pos-carrito">
                    <CartTable compact />
                    <p class="pos-hint">{{ pos.totales.n }} artículo(s) en carrito</p>
                </div>

                <AppField label="Descuento (Bs)">
                    <AppInput type="number" step="any" min="0" inputmode="decimal" :model-value="pos.ticket.descuento || 0" @change="pos.setDescuentoTicket($event.target.value)" />
                </AppField>

                <div class="pos-total">
                    <span>TOTAL</span><span class="num">{{ money(pos.totales.total) }}</span>
                </div>
                <AppButton variant="success" size="xl" block :disabled="!pos.ticket.items.length" @click="mostrarCobrar = true">
                    Cobrar venta (F12)
                </AppButton>
                <AppButton v-if="pos.pendientesCount" variant="danger" size="sm" block :icon="CloudUpload" @click="sincronizarAhora">
                    Sincronizar ahora ({{ pos.pendientesCount }})
                </AppButton>
            </aside>
        </div>

        <ScannerModal v-model="mostrarScanner" @codigo="onCodigoScanner" />
        <PricePickerModal v-model="pos.mostrarPrecio" />
        <CantidadModal v-model="pos.mostrarCantidad" />
        <CobrarModal v-model="mostrarCobrar" :config="props.posConfig" :error-msg="errorCobro" :procesando="procesandoCobro" @confirmar="confirmarCobro" />
        <ClienteRapidoModal v-model="mostrarNuevoCliente" @creado="(c) => pos.asignarCliente(c)" />
    </div>
</template>

<style scoped>
.pos-grid { display: grid; align-items: start; gap: 16px; }
@media (min-width: 1280px) { .pos-grid { grid-template-columns: minmax(0, 1fr) 390px; } }
.pos-catalogo { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.chips { display: flex; gap: 8px; flex-wrap: wrap; }
.chip {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 7px 13px; border-radius: 999px; border: 1px solid var(--line-strong);
    background: var(--surface); color: var(--fg-2); font: inherit; font-size: 12.5px; font-weight: 700;
    cursor: pointer; min-height: 34px;
}
.chip:hover { background: var(--surface-2); }
.chip:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.chip--activo { background: var(--brand-solid); border-color: var(--brand-solid); color: var(--brand-fg); }
.chip--sugeridos { background: var(--warning-soft); border-color: var(--warning); color: var(--warning-fg); }

.prod-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(158px, 1fr)); gap: 12px; }
.prod-card {
    display: flex; flex-direction: column; align-items: stretch; gap: 4px;
    background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg);
    padding: 12px; text-align: left; color: var(--fg); font: inherit; cursor: pointer;
    transition: border-color .15s, transform .15s; min-height: 190px;
}
.prod-card:hover { border-color: var(--brand); }
.prod-card:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.prod-card:active { transform: scale(.99); }
.prod-card--skeleton { cursor: default; }
.prod-thumb {
    height: 88px; border-radius: 11px; background: var(--surface-sunken);
    display: flex; align-items: center; justify-content: center; overflow: hidden;
    margin-bottom: 6px; color: var(--muted); flex: 0 0 auto;
}
.prod-thumb img { width: 100%; height: 100%; object-fit: cover; }
.prod-nombre { font-size: 13px; font-weight: 650; min-height: 2.6em; line-height: 1.3; }
.prod-precio { font-size: 15px; font-weight: 800; color: var(--success-text); }
.prod-extra { color: var(--brand-text); font-size: 9px; margin-left: 2px; }
.prod-stock { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-top: 2px; }
.prod-stock__txt { font-size: 11.5px; color: var(--muted); }
.prod-codigo { font-size: 10.5px; color: var(--muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pos-vacio { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); }

.pos-panel {
    background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg);
    padding: 16px; box-shadow: var(--shadow-sm);
    display: flex; flex-direction: column; gap: 8px;
}
@media (min-width: 1280px) { .pos-panel { position: sticky; top: 82px; } }
.pos-cliente { position: relative; }
.cliente-results {
    position: absolute; left: 0; right: 0; top: 100%; z-index: 30;
    margin-top: 4px; max-height: 240px; overflow-y: auto;
    background: var(--surface); border: 1px solid var(--line); border-radius: 12px;
    box-shadow: var(--shadow-lg); padding: 6px;
}
.cliente-item {
    display: block; width: 100%; text-align: left; padding: 8px 10px;
    border: 0; border-radius: 8px; background: transparent; color: var(--fg);
    font: inherit; font-size: 13px; cursor: pointer;
}
.cliente-item:hover { background: var(--surface-2); }
.cliente-item__meta { font-size: 11.5px; color: var(--muted); }
.pos-cliente-actual { display: flex; align-items: center; gap: 8px; margin-top: 8px; }
.pos-cliente-actual__nombre { font-size: 13.5px; font-weight: 700; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pos-hint { margin: 0; font-size: 11.5px; color: var(--muted); }
.pos-carrito { max-height: 40vh; overflow-y: auto; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); padding: 4px 0; }
.pos-total {
    display: flex; justify-content: space-between; align-items: baseline;
    border-top: 1px dashed var(--line); padding-top: 8px;
    font-size: 32px; font-weight: 800; letter-spacing: -0.02em; color: var(--fg);
}
.num { font-variant-numeric: tabular-nums; }
</style>
