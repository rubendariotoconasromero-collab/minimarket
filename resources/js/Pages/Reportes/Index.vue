<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router } from '@inertiajs/vue3';
import {
    ArcElement, BarElement, CategoryScale, Chart as ChartJS, Filler, Legend,
    LineElement, LinearScale, PointElement, Title, Tooltip,
} from 'chart.js';
import { BarChart3, Boxes, Download, Package, Printer, Receipt, TrendingUp, Wallet } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Bar, Doughnut, Line } from 'vue-chartjs';
import AppButton from '../../Components/ui/AppButton.vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatCard from '../../Components/ui/StatCard.vue';
import { apiGet, apiPost, money } from '../../lib/api';
import { leerTokens } from '../../lib/chartTheme';
import { useConfirm } from '../../lib/useConfirm';
import { useUiStore } from '../../stores/ui';

ChartJS.register(ArcElement, BarElement, CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Legend, Filler);

const props = defineProps({
    tab: { type: String, default: 'resumen' },
    periodo: { type: String, default: 'hoy' },
    desde: { type: String, required: true },
    hasta: { type: String, required: true },
    sucursalFiltro: { type: Number, default: 0 },
    cajeroFiltro: { type: Number, default: 0 },
    kpis: { type: Object, required: true },
    sumMetodo: { type: Object, required: true },
    porDepto: { type: Array, default: () => [] },
    gananciaDepto: { type: Array, default: () => [] },
    gastosCat: { type: Array, default: () => [] },
    porUsuario: { type: Array, default: () => [] },
    masVendidos: { type: Array, default: () => [] },
    rotacion: { type: Array, default: () => [] },
    ventasDetalle: { type: Array, default: () => [] },
    vendidosDetalle: { type: Array, default: () => [] },
    qrDetalle: { type: Array, default: () => [] },
    qrStats: { type: Array, default: () => [] },
    chart: { type: Object, required: true },
    sucursales: { type: Array, default: () => [] },
    cajeros: { type: Array, default: () => [] },
    esAdmin: { type: Boolean, default: false },
});

const ui = useUiStore();
const { confirmar } = useConfirm();

const fPeriodo = ref(props.periodo);
const fDesde = ref(props.desde);
const fHasta = ref(props.hasta);
const fSucursal = ref(props.sucursalFiltro);
const fCajero = ref(props.cajeroFiltro);

function filtrar() {
    router.get('/reportes', {
        tab: props.tab, periodo: fPeriodo.value, desde: fDesde.value, hasta: fHasta.value,
        sucursal_id: fSucursal.value, cajero_id: fCajero.value,
    }, { preserveState: true });
}
function urlTab(tab) {
    return '/reportes?' + new URLSearchParams({
        tab, periodo: props.periodo, desde: props.desde, hasta: props.hasta,
        sucursal_id: props.sucursalFiltro, cajero_id: props.cajeroFiltro,
    }).toString();
}
function urlExport(tipo) {
    return `/reportes/${tipo}?` + new URLSearchParams({
        periodo: props.periodo, desde: props.desde, hasta: props.hasta,
        sucursal_id: props.sucursalFiltro, cajero_id: props.cajeroFiltro,
    }).toString();
}

// Tema reactivo: al cambiar html.light, los computed se recalculan y Chart.js repinta.
const temaTick = ref(0);
let observadorTema = null;
onMounted(() => {
    observadorTema = new MutationObserver(() => { temaTick.value += 1; });
    observadorTema.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});
onBeforeUnmount(() => observadorTema?.disconnect());

const tokens = computed(() => {
    void temaTick.value;
    return leerTokens();
});

function tooltipDinero(ctx) {
    const valor = ctx.parsed?.y ?? ctx.parsed ?? ctx.raw ?? 0;
    return `${ctx.label ?? ctx.dataset.label ?? ''}: ${money(valor)}`;
}

const chartOpts = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { position: 'bottom', labels: { color: tokens.value.text2, boxWidth: 12, usePointStyle: true } },
        tooltip: {
            backgroundColor: tokens.value.tooltipBg, titleColor: tokens.value.tooltipFg,
            bodyColor: tokens.value.tooltipFg,
            padding: 10, cornerRadius: 10, callbacks: { label: tooltipDinero },
        },
    },
    scales: {
        x: { ticks: { color: tokens.value.muted }, grid: { color: tokens.value.line }, border: { display: false } },
        y: { ticks: { color: tokens.value.muted }, grid: { color: tokens.value.line }, border: { display: false } },
    },
}));

const chartOptsDoughnut = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { position: 'bottom', labels: { color: tokens.value.text2, boxWidth: 12, usePointStyle: true } },
        tooltip: {
            backgroundColor: tokens.value.tooltipBg, titleColor: tokens.value.tooltipFg,
            bodyColor: tokens.value.tooltipFg,
            padding: 10, cornerRadius: 10, callbacks: { label: tooltipDinero },
        },
    },
}));

const chartMetodo = computed(() => ({
    labels: props.chart.metodoLabels,
    datasets: [{ data: props.chart.metodoData, backgroundColor: [tokens.value.brand, tokens.value.success, tokens.value.violet, tokens.value.warning], borderWidth: 2, borderColor: tokens.value.surface }],
}));
const chartDepto = computed(() => ({
    labels: props.chart.deptoLabels,
    datasets: [{ label: 'Ventas Bs', data: props.chart.deptoData, backgroundColor: tokens.value.brand, borderRadius: 8 }],
}));
const chartGastos = computed(() => ({
    labels: props.chart.gastosLabels,
    datasets: [{ data: props.chart.gastosData, backgroundColor: [tokens.value.danger, tokens.value.warning, tokens.value.info, tokens.value.violet, tokens.value.success, tokens.value.muted], borderWidth: 2, borderColor: tokens.value.surface }],
}));
const chartHora = computed(() => ({
    labels: [...Array(24).keys()].map((h) => h + ':00'),
    datasets: [{ label: 'Ventas Bs', data: props.chart.horaData, borderColor: tokens.value.brand, backgroundColor: tokens.value.brand + '2e', fill: true, tension: 0.35, pointRadius: 2 }],
}));
const chartComparativa = computed(() => ({
    labels: ['Ventas', 'Costo', 'Gastos', 'Ganancia', 'Devoluciones'],
    datasets: [{ data: props.chart.comparativa, backgroundColor: [tokens.value.brand, tokens.value.danger, tokens.value.warning, tokens.value.success, tokens.value.violet], borderRadius: 8 }],
}));

const tabs = [
    { value: 'resumen', label: 'Resumen general', href: urlTab('resumen') },
    { value: 'ventas', label: 'Reporte de ventas', href: urlTab('ventas') },
    { value: 'vendidos', label: 'Productos vendidos', href: urlTab('vendidos') },
    { value: 'qr', label: 'Pagos QR', href: urlTab('qr') },
];

// Detalle de venta y acciones
const mostrarDetalle = ref(false);
const detalle = ref(null);
async function verDetalle(id) {
    mostrarDetalle.value = true;
    try { detalle.value = await apiGet(`/api/ventas/${id}`); } catch (_) { detalle.value = null; }
}

const mostrarDevolucion = ref(false);
const devItemId = ref(null);
const devMax = ref(0);
const devCantidad = ref(0);
const devMotivo = ref('');
function abrirDevolucion(item) {
    devItemId.value = item.id;
    devMax.value = Number(item.cantidad) - Number(item.devuelto || 0);
    devCantidad.value = devMax.value;
    devMotivo.value = '';
    mostrarDevolucion.value = true;
}
async function confirmarDevolucion() {
    try {
        const d = await apiPost(`/api/ventas/${detalle.value.id}/devoluciones`, {
            venta_item_id: devItemId.value, cantidad: parseFloat(devCantidad.value) || 0, motivo: devMotivo.value,
        });
        ui.success('Devolución registrada: ' + money(d.monto));
        mostrarDevolucion.value = false;
        mostrarDetalle.value = false;
        router.reload();
    } catch (e) { ui.error(e.message); }
}

const mostrarCancelar = ref(false);
const cancelPin = ref('');
async function abrirCancelar() {
    const ok = await confirmar({ titulo: 'Cancelar venta', mensaje: '¿Cancelar la venta completa?', textoConfirmar: 'Sí, continuar', tono: 'danger' });
    if (!ok) return;
    cancelPin.value = '';
    mostrarCancelar.value = true;
}
async function confirmarCancelacion() {
    try {
        await apiPost(`/api/ventas/${detalle.value.id}/cancelar`, { pin: cancelPin.value || null });
        ui.success('Venta cancelada');
        mostrarCancelar.value = false;
        mostrarDetalle.value = false;
        router.reload();
    } catch (e) { ui.error(e.message); }
}

const columnasVentas = [
    { key: 'id', label: 'Ticket' }, { key: 'fecha', label: 'Fecha' },
    { key: 'sucursal', label: 'Sucursal' }, { key: 'cajero', label: 'Cajero' },
    { key: 'cliente', label: 'Cliente' }, { key: 'metodo', label: 'Método' },
    { key: 'total', label: 'Total', align: 'right' }, { key: 'estado', label: 'Estado' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
const columnasVendidos = [
    { key: 'codigo', label: 'Código' }, { key: 'producto', label: 'Producto' },
    { key: 'cantidad', label: 'Cantidad', align: 'right' }, { key: 'costo', label: 'Costo', align: 'right' },
    { key: 'ganancia', label: 'Ganancia', align: 'right' }, { key: 'total', label: 'Total', align: 'right' },
];
const columnasGanancia = [
    { key: 'nombre', label: 'Departamento' }, { key: 'ganancia', label: 'Ganancia', align: 'right' },
];
const columnasRotacion = [
    { key: 'nombre', label: 'Depto' }, { key: 'rotacion', label: 'Rotación', align: 'right' },
];
const columnasUsuario = [
    { key: 'nombre', label: 'Usuario' }, { key: 'n', label: 'Ventas', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' },
];
const columnasMasVendidos = [
    { key: 'pos', label: '#', align: 'right' }, { key: 'producto', label: 'Producto' },
    { key: 'cantidad', label: 'Cantidad', align: 'right' }, { key: 'total', label: 'Total', align: 'right' },
];
const columnasQr = [
    { key: 'qr_id', label: 'QR ID' }, { key: 'sucursal', label: 'Sucursal' },
    { key: 'tipo', label: 'Tipo' }, { key: 'monto', label: 'Monto', align: 'right' },
    { key: 'estado', label: 'Estado' }, { key: 'creado', label: 'Creado' },
    { key: 'pagado', label: 'Pagado' },
];
const columnasDetalle = [
    { key: 'cantidad', label: 'Cant.', align: 'right' }, { key: 'descripcion', label: 'Producto' },
    { key: 'precio', label: 'Precio', align: 'right' }, { key: 'importe', label: 'Importe', align: 'right' },
    { key: 'devuelto', label: 'Devuelto', align: 'right' }, { key: 'acciones', label: '', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader
            title="Reportes"
            :subtitle="`Periodo: ${props.desde} → ${props.hasta}`"
            :icon="BarChart3"
        />

        <FilterBar as-form @submit="filtrar">
            <AppSelect v-model="fPeriodo" class="filtro-sel" aria-label="Periodo" @change="filtrar">
                <option value="hoy">Hoy</option><option value="semana">Semana</option>
                <option value="mes">Mes</option><option value="custom">Personalizado</option>
            </AppSelect>
            <AppInput v-model="fDesde" type="date" class="filtro-fecha" aria-label="Desde" />
            <AppInput v-model="fHasta" type="date" class="filtro-fecha" aria-label="Hasta" />
            <AppSelect v-if="props.esAdmin" v-model="fSucursal" class="filtro-sel" aria-label="Sucursal" @change="filtrar">
                <option :value="0">Todas las sucursales</option>
                <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
            </AppSelect>
            <AppSelect v-model="fCajero" class="filtro-sel" aria-label="Cajero" @change="filtrar">
                <option :value="0">Todos los usuarios</option>
                <option v-for="u in props.cajeros" :key="u.id" :value="u.id">{{ u.nombre }}</option>
            </AppSelect>
            <AppButton type="submit">Filtrar</AppButton>
        </FilterBar>

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <template v-if="props.tab === 'resumen'">
            <div class="kpi-grid">
                <StatCard label="Total ventas" :value="money(props.kpis.total_ventas)" :hint="`${props.kpis.n_ventas} tickets en el periodo`" :icon="TrendingUp" tone="brand" />
                <StatCard label="Costo de productos" :value="money(props.kpis.costo_vendido)" hint="Según costo histórico congelado" :icon="Package" tone="danger" />
                <StatCard label="Total gastos" :value="money(props.kpis.total_gastos)" :icon="Wallet" tone="danger" />
                <StatCard label="Ganancia neta" :value="money(props.kpis.ganancia_neta)" hint="Ventas − costos − gastos − devoluciones" :icon="TrendingUp" :tone="props.kpis.ganancia_neta >= 0 ? 'success' : 'danger'" />
                <StatCard label="Inventario (costo)" :value="money(props.kpis.valor_inventario_costo)" :icon="Boxes" />
                <StatCard label="Inventario (venta)" :value="money(props.kpis.valor_inventario_venta)" :hint="`Margen potencial ${money(props.kpis.margen_potencial)}`" :icon="Receipt" />
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="card">
                    <h3 class="card-title">Ventas por método de pago</h3>
                    <div class="chart-box"><Doughnut :data="chartMetodo" :options="chartOptsDoughnut" /></div>
                </section>
                <section class="card">
                    <h3 class="card-title">Ventas por departamento</h3>
                    <div class="chart-box"><Bar :data="chartDepto" :options="chartOpts" /></div>
                </section>
                <section class="card">
                    <h3 class="card-title">Ganancia por departamento</h3>
                    <AppTable :columns="columnasGanancia" :rows="props.gananciaDepto" dense empty-title="Sin datos">
                        <template #cell-ganancia="{ row }"><b class="num" :class="Number(row.t) < 0 ? 'text-danger-text' : 'text-success-text'">{{ money(row.t) }}</b></template>
                    </AppTable>
                </section>
                <section class="card">
                    <h3 class="card-title">Gastos por categoría</h3>
                    <div class="chart-box"><Doughnut :data="chartGastos" :options="chartOptsDoughnut" /></div>
                </section>
                <section class="card">
                    <h3 class="card-title">Rotación de inventarios (por depto)</h3>
                    <p class="muted text-xs mb-2">Rotación = costo ventas / valor stock. &gt; 1: alta rotación. &lt; 1: rotación lenta.</p>
                    <AppTable :columns="columnasRotacion" :rows="props.rotacion" dense empty-title="Sin datos">
                        <template #cell-rotacion="{ row }"><b class="num">{{ row.rotacion }}</b></template>
                    </AppTable>
                </section>
                <section class="card">
                    <h3 class="card-title">Ventas por hora (pico de tráfico)</h3>
                    <div class="chart-box"><Line :data="chartHora" :options="chartOpts" /></div>
                </section>
                <section class="card">
                    <h3 class="card-title">Ticket promedio</h3>
                    <div class="ticket-promedio num">{{ money(props.kpis.ticket_promedio) }}</div>
                    <p class="muted text-xs">Promedio por venta · sobre {{ props.kpis.n_ventas }} ventas</p>
                    <h3 class="card-title mt-4">Comparativa financiera</h3>
                    <div class="chart-box chart-box--sm"><Bar :data="chartComparativa" :options="chartOpts" /></div>
                </section>
                <section class="card">
                    <h3 class="card-title">Ventas por usuario</h3>
                    <AppTable :columns="columnasUsuario" :rows="props.porUsuario" dense empty-title="Sin datos">
                        <template #cell-nombre="{ row }"><b>{{ row.nombre }}</b></template>
                        <template #cell-n="{ row }"><span class="num">{{ row.n }}</span></template>
                        <template #cell-total="{ row }"><span class="num">{{ money(row.t) }}</span></template>
                    </AppTable>
                    <h3 class="card-title mt-4">Tendencias y proyección mensual</h3>
                    <p class="text-sm">Proyección: <b>{{ money(props.kpis.proyeccion_mensual) }}</b> / mes</p>
                    <p class="muted text-xs">Promedio diario del periodo: {{ money(props.kpis.promedio_diario) }}/día ({{ props.kpis.dias_periodo }} días).</p>
                </section>
                <section class="card">
                    <h3 class="card-title">Productos más vendidos</h3>
                    <AppTable :columns="columnasMasVendidos" :rows="props.masVendidos" dense empty-title="Sin ventas en el periodo">
                        <template #cell-pos="{ row }"><span class="num">{{ props.masVendidos.indexOf(row) + 1 }}</span></template>
                        <template #cell-producto="{ row }">{{ row.descripcion }}</template>
                        <template #cell-cantidad="{ row }"><b class="num">{{ row.cant }}</b></template>
                        <template #cell-total="{ row }"><span class="num">{{ money(row.t) }}</span></template>
                    </AppTable>
                </section>
            </div>
        </template>

        <template v-else-if="props.tab === 'ventas'">
            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Reporte de ventas</h3>
                    <span class="muted text-xs">Ef: <b>{{ money(props.sumMetodo.efectivo) }}</b> · QR: {{ money(props.sumMetodo.qr) }} · Tarj: {{ money(props.sumMetodo.tarjeta) }} · Créd: {{ money(props.sumMetodo.credito) }} · <span class="text-danger-text">Devoluciones: -{{ money(props.kpis.total_devoluciones) }}</span></span>
                    <AppButton as="a" :href="urlExport('exportar-ventas')" variant="success" size="sm" :icon="Download">Exportar CSV</AppButton>
                </div>
                <AppTable :columns="columnasVentas" :rows="props.ventasDetalle" dense empty-title="Sin ventas en el periodo">
                    <template #cell-id="{ row }"><b>#{{ row.id }}</b></template>
                    <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                    <template #cell-sucursal="{ row }">{{ row.sucursal }}</template>
                    <template #cell-cajero="{ row }">{{ row.cajero }}</template>
                    <template #cell-cliente="{ row }">{{ row.cliente || 'Público General' }}</template>
                    <template #cell-metodo="{ row }"><AppBadge tone="brand">{{ row.metodo_pago }}</AppBadge></template>
                    <template #cell-total="{ row }"><b class="num">{{ money(row.total) }}</b></template>
                    <template #cell-estado="{ row }"><AppBadge :tone="row.estado === 'completada' ? 'success' : 'danger'">{{ row.estado }}</AppBadge></template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton variant="secondary" size="sm" @click="verDetalle(row.id)">Detalle</AppButton>
                            <AppButton as="link" :href="`/facturas?ticket_print=${row.id}`" target="_blank" variant="secondary" size="sm" icon-only :icon="Printer" aria-label="Imprimir ticket" />
                        </span>
                    </template>
                </AppTable>
            </section>
        </template>

        <template v-else-if="props.tab === 'vendidos'">
            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Productos vendidos</h3>
                    <AppButton as="a" :href="urlExport('exportar-vendidos')" variant="success" size="sm" :icon="Download">Exportar</AppButton>
                </div>
                <AppTable :columns="columnasVendidos" :rows="props.vendidosDetalle" dense empty-title="Sin productos vendidos en el periodo">
                    <template #cell-codigo="{ row }">{{ row.codigo_barras || '—' }}</template>
                    <template #cell-producto="{ row }"><b>{{ row.descripcion }}</b></template>
                    <template #cell-cantidad="{ row }"><b class="num">{{ row.cant }}</b></template>
                    <template #cell-costo="{ row }"><span class="num">{{ money(row.costo) }}</span></template>
                    <template #cell-ganancia="{ row }">
                        <b class="num" :class="Number(row.importe) - Number(row.costo) < 0 ? 'text-danger-text' : 'text-success-text'">{{ money(Number(row.importe) - Number(row.costo)) }}</b>
                    </template>
                    <template #cell-total="{ row }"><b class="num">{{ money(row.importe) }}</b></template>
                </AppTable>
            </section>
        </template>

        <template v-else>
            <div class="kpi-grid mb-4">
                <StatCard v-for="s in props.qrStats" :key="s.estado" :label="`QR ${s.estado}`" :value="s.n" :hint="money(s.t)" :icon="Receipt" />
                <StatCard v-if="!props.qrStats.length" label="Sin movimientos QR" value="—" hint="No hay pagos QR en el periodo" :icon="Receipt" />
            </div>
            <section class="card">
                <h3 class="card-title">Pagos QR del periodo</h3>
                <AppTable :columns="columnasQr" :rows="props.qrDetalle" dense empty-title="Sin pagos QR en el periodo">
                    <template #cell-qr_id="{ row }"><span class="muted text-xs">{{ row.qr_id }}</span></template>
                    <template #cell-sucursal="{ row }">{{ row.sucursal }}</template>
                    <template #cell-tipo="{ row }">{{ row.tipo }}</template>
                    <template #cell-monto="{ row }"><b class="num">{{ money(row.monto) }}</b></template>
                    <template #cell-estado="{ row }"><AppBadge :tone="row.estado === 'pagado' ? 'success' : 'warning'">{{ row.estado }}</AppBadge></template>
                    <template #cell-creado="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                    <template #cell-pagado="{ row }">{{ row.paid_at ? new Date(row.paid_at).toLocaleString('es-BO') : '—' }}</template>
                </AppTable>
            </section>
        </template>

        <AppModal v-model="mostrarDetalle" :title="detalle ? `Detalle de ticket #${detalle.id}` : 'Detalle de ticket'" size="lg">
            <template v-if="detalle">
                <p class="muted text-sm">{{ detalle.cliente_nombre || 'Público General' }} · {{ detalle.metodo_pago }} · <b>{{ detalle.estado }}</b></p>
                <AppTable :columns="columnasDetalle" :rows="detalle.items" dense>
                    <template #cell-descripcion="{ row }">{{ row.descripcion }} <small v-if="row.pesaje_codigo">· Folio {{ row.pesaje_codigo }}</small></template>
                    <template #cell-cantidad="{ row }"><span class="num">{{ row.cantidad }}</span></template>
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
                <div class="total-neto"><span>Total neto</span><span class="num">{{ money(detalle.total_neto) }}</span></div>
            </template>
            <p v-else class="muted py-6 text-center">Cargando…</p>
            <template #footer>
                <AppButton v-if="detalle?.estado === 'completada'" variant="danger" @click="abrirCancelar">Cancelar venta completa</AppButton>
                <AppButton variant="secondary" @click="mostrarDetalle = false">Cerrar</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarDevolucion" title="Registrar devolución" size="sm">
            <p class="muted text-sm">Cantidad máxima a devolver: <b>{{ devMax }}</b></p>
            <AppField label="Cantidad" class="mb-3"><AppInput v-model="devCantidad" type="number" step="any" min="0" :max="devMax" /></AppField>
            <AppField label="Motivo"><AppInput v-model="devMotivo" type="text" placeholder="Motivo de la devolución" /></AppField>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarDevolucion = false">Cancelar</AppButton>
                <AppButton variant="danger" @click="confirmarDevolucion">Confirmar devolución</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarCancelar" title="Cancelar venta completa" size="sm">
            <p class="muted text-sm">Se repondrá el stock y se revertirán puntos/saldo. Los administradores no necesitan PIN.</p>
            <AppField label="PIN administrativo"><AppInput v-model="cancelPin" type="password" placeholder="PIN (si no eres Admin)" /></AppField>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarCancelar = false">Cancelar</AppButton>
                <AppButton variant="danger" @click="confirmarCancelacion">Sí, cancelar venta</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.kpi-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); margin-bottom: 16px; }
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 16px; box-shadow: var(--shadow-sm); min-width: 0; }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.card-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px; }
.card-head .card-title { margin: 0; }
.chart-box { position: relative; height: 280px; }
.chart-box--sm { height: 220px; }
.ticket-promedio { font-size: 26px; font-weight: 800; color: var(--fg); }
.filtro-sel { width: 175px; }
.filtro-fecha { width: 160px; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.total-neto { display: flex; justify-content: space-between; margin-top: 12px; border-top: 1px dashed var(--line); padding-top: 10px; font-size: 18px; font-weight: 800; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
</style>
