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
import { computed, ref } from 'vue';
import { Bar, Doughnut, Line } from 'vue-chartjs';
import { apiGet, apiPost, money } from '../../lib/api';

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

const inputCls = 'rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-600';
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

const chartOpts = { responsive: true, plugins: { legend: { position: 'bottom' } } };
const chartMetodo = computed(() => ({
    labels: props.chart.metodoLabels,
    datasets: [{ data: props.chart.metodoData, backgroundColor: ['#3b82f6', '#10b981', '#8b5cf6', '#f59e0b'] }],
}));
const chartDepto = computed(() => ({
    labels: props.chart.deptoLabels,
    datasets: [{ label: 'Ventas Bs', data: props.chart.deptoData, backgroundColor: '#3b82f6' }],
}));
const chartGastos = computed(() => ({
    labels: props.chart.gastosLabels,
    datasets: [{ data: props.chart.gastosData, backgroundColor: ['#ef4444', '#f59e0b', '#06b6d4', '#8b5cf6', '#10b981', '#64748b'] }],
}));
const chartHora = computed(() => ({
    labels: [...Array(24).keys()].map((h) => h + ':00'),
    datasets: [{ label: 'Ventas Bs', data: props.chart.horaData, borderColor: '#3b82f6', backgroundColor: 'rgba(59,130,246,.18)', fill: true, tension: 0.35 }],
}));
const chartComparativa = computed(() => ({
    labels: ['Ventas', 'Costo', 'Gastos', 'Ganancia', 'Devoluciones'],
    datasets: [{ data: props.chart.comparativa, backgroundColor: ['#3b82f6', '#ef4444', '#f59e0b', '#10b981', '#8b5cf6'] }],
}));

// Detalle de venta (pestaña Ventas): devolver/cancelar simples
const mostrarDetalle = ref(false);
const detalle = ref(null);
async function verDetalle(id) {
    mostrarDetalle.value = true;
    try { detalle.value = await apiGet(`/api/ventas/${id}`); } catch (_) { detalle.value = null; }
}
async function devolver(itemId, maximo) {
    const cantTxt = prompt('Cantidad a devolver (máx ' + maximo + '):', String(maximo));
    if (cantTxt === null) return;
    const motivo = prompt('Motivo de la devolución:', '') || '';
    try {
        const d = await apiPost(`/api/ventas/${detalle.value.id}/devoluciones`, {
            venta_item_id: itemId, cantidad: parseFloat(cantTxt) || 0, motivo,
        });
        alert('Devolución registrada: ' + money(d.monto));
        mostrarDetalle.value = false;
        router.reload();
    } catch (e) { alert(e.message); }
}
async function cancelarVenta(id) {
    if (!confirm('¿Cancelar la venta completa?')) return;
    const pin = prompt('PIN administrativo (vacío si eres Admin):', '') || '';
    try {
        await apiPost(`/api/ventas/${id}/cancelar`, { pin: pin || null });
        alert('Venta cancelada');
        mostrarDetalle.value = false;
        router.reload();
    } catch (e) { alert(e.message); }
}
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Reportes</h1>
            <p class="text-sm text-blue-100">Periodo: {{ props.desde }} → {{ props.hasta }}</p>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
            <select v-model="fPeriodo" :class="inputCls" style="width:auto" @change="filtrar">
                <option value="hoy">Hoy</option><option value="semana">Semana</option>
                <option value="mes">Mes</option><option value="custom">📅 Personalizado</option>
            </select>
            <input v-model="fDesde" type="date" :class="inputCls" style="width:auto">
            <input v-model="fHasta" type="date" :class="inputCls" style="width:auto">
            <select v-if="props.esAdmin" v-model="fSucursal" :class="inputCls" style="width:auto" @change="filtrar">
                <option :value="0">Todas las sucursales</option>
                <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
            </select>
            <select v-model="fCajero" :class="inputCls" style="width:auto" @change="filtrar">
                <option :value="0">Todos los usuarios</option>
                <option v-for="u in props.cajeros" :key="u.id" :value="u.id">{{ u.nombre }}</option>
            </select>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Filtrar</button>
        </form>

        <div class="mb-4 flex flex-wrap gap-2">
            <Link v-for="[k, label] in [['resumen', 'Resumen General'], ['ventas', 'Reporte de Ventas'], ['vendidos', 'Productos Vendidos'], ['qr', 'Pagos QR']]" :key="k"
                :href="urlTab(k)" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold"
                :class="props.tab === k ? 'border-blue-600 bg-blue-600 text-white' : 'text-slate-300 hover:bg-blue-500/5'">{{ label }}</Link>
        </div>

        <template v-if="props.tab === 'resumen'">
            <div class="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4"><div class="text-xs font-bold uppercase text-slate-400">Total Ventas</div><div class="mt-1 text-2xl font-bold">{{ money(props.kpis.total_ventas) }}</div><div class="text-xs text-slate-400">{{ props.kpis.n_ventas }} tickets en el periodo</div></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4"><div class="text-xs font-bold uppercase text-slate-400">Costo de Productos</div><div class="mt-1 text-2xl font-bold text-red-400">{{ money(props.kpis.costo_vendido) }}</div><div class="text-xs text-slate-400">según costo actual</div></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4"><div class="text-xs font-bold uppercase text-slate-400">Total Gastos</div><div class="mt-1 text-2xl font-bold text-red-400">{{ money(props.kpis.total_gastos) }}</div></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4"><div class="text-xs font-bold uppercase text-slate-400">Ganancia Neta</div><div class="mt-1 text-2xl font-bold" :class="props.kpis.ganancia_neta >= 0 ? 'text-emerald-400' : 'text-red-400'">{{ money(props.kpis.ganancia_neta) }}</div><div class="text-xs text-slate-400">Ventas − Costos − Gastos − Devoluciones</div></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4"><div class="text-xs font-bold uppercase text-slate-400">Valor Inventario (Costo)</div><div class="mt-1 text-2xl font-bold">{{ money(props.kpis.valor_inventario_costo) }}</div></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-4"><div class="text-xs font-bold uppercase text-slate-400">Valor Inventario (Venta)</div><div class="mt-1 text-2xl font-bold">{{ money(props.kpis.valor_inventario_venta) }}</div><div class="text-xs text-slate-400">Margen Potencial {{ money(props.kpis.margen_potencial) }}</div></div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5 shadow-sm"><h3 class="mb-3 font-semibold">Ventas por Método de Pago</h3><Doughnut :data="chartMetodo" :options="chartOpts" /></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5 shadow-sm"><h3 class="mb-3 font-semibold">Ventas por Departamento</h3><Bar :data="chartDepto" :options="chartOpts" /></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-3 font-semibold">Ganancia por Departamento</h3>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="py-2">Departamento</th><th class="py-2">Ganancia</th></tr></thead>
                        <tbody>
                            <tr v-for="r in props.gananciaDepto" :key="r.nombre" class="border-b border-slate-700"><td class="py-2">{{ r.nombre }}</td><td class="py-2 font-bold" :class="Number(r.t) < 0 ? 'text-red-400' : 'text-emerald-400'">{{ money(r.t) }}</td></tr>
                            <tr v-if="!props.gananciaDepto.length"><td colspan="2" class="py-4 text-center text-slate-400">Sin datos</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5 shadow-sm"><h3 class="mb-3 font-semibold">Gastos por Categoría</h3><Doughnut :data="chartGastos" :options="chartOpts" /></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-2 font-semibold">Rotación de Inventarios (por Depto)</h3>
                    <p class="mb-2 text-xs text-slate-400">Rotación = Costo Ventas / Valor Stock. &gt; 1: alta rotación. &lt; 1: rotación lenta.</p>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="py-2">Depto</th><th class="py-2">Rotación</th></tr></thead>
                        <tbody>
                            <tr v-for="r in props.rotacion" :key="r.nombre" class="border-b border-slate-700"><td class="py-2">{{ r.nombre }}</td><td class="py-2 font-bold">{{ r.rotacion }}</td></tr>
                            <tr v-if="!props.rotacion.length"><td colspan="2" class="py-4 text-center text-slate-400">Sin datos</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5 shadow-sm"><h3 class="mb-3 font-semibold">Ventas por Hora (Pico de Tráfico)</h3><Line :data="chartHora" :options="chartOpts" /></div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-1 font-semibold">Ticket Promedio</h3>
                    <div class="text-2xl font-bold">{{ money(props.kpis.ticket_promedio) }}</div>
                    <p class="text-xs text-slate-400">Promedio por venta · sobre {{ props.kpis.n_ventas }} ventas</p>
                    <h3 class="mb-2 mt-4 font-semibold">Comparativa Financiera</h3>
                    <Bar :data="chartComparativa" :options="chartOpts" />
                </div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-3 font-semibold">Ventas por Usuario</h3>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="py-2">Usuario</th><th class="py-2">Ventas</th><th class="py-2">Total</th></tr></thead>
                        <tbody>
                            <tr v-for="r in props.porUsuario" :key="r.nombre" class="border-b border-slate-700"><td class="py-2 font-semibold">{{ r.nombre }}</td><td class="py-2">{{ r.n }}</td><td class="py-2">{{ money(r.t) }}</td></tr>
                            <tr v-if="!props.porUsuario.length"><td colspan="3" class="py-4 text-center text-slate-400">Sin datos</td></tr>
                        </tbody>
                    </table>
                    <h3 class="mb-1 mt-4 font-semibold">Tendencias y Proyección Mensual</h3>
                    <p class="text-sm">Proyección: <b>{{ money(props.kpis.proyeccion_mensual) }}</b> / mes<br><span class="text-xs text-slate-400">* Promedio diario del periodo: {{ money(props.kpis.promedio_diario) }}/día ({{ props.kpis.dias_periodo }} días).</span></p>
                </div>
                <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                    <h3 class="mb-3 font-semibold">Productos más vendidos</h3>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="py-2">#</th><th class="py-2">Producto</th><th class="py-2">Cantidad</th><th class="py-2">Total</th></tr></thead>
                        <tbody>
                            <tr v-for="(r, i) in props.masVendidos" :key="r.descripcion" class="border-b border-slate-700"><td class="py-2">{{ i + 1 }}</td><td class="py-2">{{ r.descripcion }}</td><td class="py-2 font-bold">{{ r.cant }}</td><td class="py-2">{{ money(r.t) }}</td></tr>
                            <tr v-if="!props.masVendidos.length"><td colspan="4" class="py-4 text-center text-slate-400">Sin ventas en el periodo</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>

        <template v-else-if="props.tab === 'ventas'">
            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <h3 class="font-semibold">Reporte de Ventas</h3>
                    <span class="flex-1"></span>
                    <span class="text-xs text-slate-300">Ef: <b>{{ money(props.sumMetodo.efectivo) }}</b> · QR: {{ money(props.sumMetodo.qr) }} · Tarj: {{ money(props.sumMetodo.tarjeta) }} · Créd: {{ money(props.sumMetodo.credito) }} · <span class="text-red-400">Devoluciones: -{{ money(props.kpis.total_devoluciones) }}</span></span>
                    <a :href="urlExport('exportar-ventas')" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">⬇ Exportar CSV</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Ticket</th><th class="px-2 py-2">Fecha</th><th class="px-2 py-2">Sucursal</th><th class="px-2 py-2">Cajero</th><th class="px-2 py-2">Cliente</th><th class="px-2 py-2">Método</th><th class="px-2 py-2">Total</th><th class="px-2 py-2">Estado</th><th class="px-2 py-2">Acciones</th></tr></thead>
                        <tbody>
                            <tr v-for="v in props.ventasDetalle" :key="v.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                                <td class="px-2 py-2 font-bold">#{{ v.id }}</td>
                                <td class="px-2 py-2">{{ new Date(v.created_at).toLocaleString('es-BO') }}</td>
                                <td class="px-2 py-2">{{ v.sucursal }}</td><td class="px-2 py-2">{{ v.cajero }}</td>
                                <td class="px-2 py-2">{{ v.cliente || 'Público General' }}</td>
                                <td class="px-2 py-2"><span class="rounded bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">{{ v.metodo_pago }}</span></td>
                                <td class="px-2 py-2 font-bold">{{ money(v.total) }}</td>
                                <td class="px-2 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="v.estado === 'completada' ? 'bg-emerald-600' : 'bg-red-600'">{{ v.estado }}</span></td>
                                <td class="whitespace-nowrap px-2 py-2">
                                    <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="verDetalle(v.id)">Detalle</button>
                                    <Link :href="`/facturas?ticket_print=${v.id}`" target="_blank" class="ml-1 rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold">🖨</Link>
                                </td>
                            </tr>
                            <tr v-if="!props.ventasDetalle.length"><td colspan="9" class="px-2 py-8 text-center text-slate-400">Sin ventas en el periodo</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>

        <template v-else-if="props.tab === 'vendidos'">
            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <div class="mb-3 flex items-center gap-2">
                    <h3 class="font-semibold">Productos Vendidos</h3>
                    <span class="flex-1"></span>
                    <a :href="urlExport('exportar-vendidos')" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">⬇ Exportar</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Código</th><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Cantidad</th><th class="px-2 py-2">Costo</th><th class="px-2 py-2">Ganancia</th><th class="px-2 py-2">Total</th></tr></thead>
                        <tbody>
                            <tr v-for="r in props.vendidosDetalle" :key="r.descripcion" class="border-b border-slate-700">
                                <td class="px-2 py-2">{{ r.codigo_barras || '—' }}</td>
                                <td class="px-2 py-2 font-semibold">{{ r.descripcion }}</td>
                                <td class="px-2 py-2 font-bold">{{ r.cant }}</td>
                                <td class="px-2 py-2">{{ money(r.costo) }}</td>
                                <td class="px-2 py-2 font-bold" :class="Number(r.importe) - Number(r.costo) < 0 ? 'text-red-400' : 'text-emerald-400'">{{ money(Number(r.importe) - Number(r.costo)) }}</td>
                                <td class="px-2 py-2 font-bold">{{ money(r.importe) }}</td>
                            </tr>
                            <tr v-if="!props.vendidosDetalle.length"><td colspan="6" class="px-2 py-8 text-center text-slate-400">Sin productos vendidos en el periodo</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>

        <template v-else>
            <div class="mb-4 grid gap-4 sm:grid-cols-3">
                <div v-for="s in props.qrStats" :key="s.estado" class="rounded-2xl border border-slate-700 bg-slate-800 p-4">
                    <div class="text-xs font-bold uppercase text-slate-400">QR {{ s.estado }}</div>
                    <div class="mt-1 text-2xl font-bold">{{ s.n }}</div>
                    <div class="text-xs text-slate-400">{{ money(s.t) }}</div>
                </div>
                <div v-if="!props.qrStats.length" class="rounded-2xl border border-slate-700 bg-slate-800 p-4 text-slate-400">Sin movimientos QR en el periodo</div>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <h3 class="mb-3 font-semibold">Pagos QR del periodo</h3>
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">QR ID</th><th class="px-2 py-2">Sucursal</th><th class="px-2 py-2">Tipo</th><th class="px-2 py-2">Monto</th><th class="px-2 py-2">Estado</th><th class="px-2 py-2">Creado</th><th class="px-2 py-2">Pagado</th></tr></thead>
                    <tbody>
                        <tr v-for="q in props.qrDetalle" :key="q.id" class="border-b border-slate-700">
                            <td class="px-2 py-2 text-xs text-slate-400">{{ q.qr_id }}</td>
                            <td class="px-2 py-2">{{ q.sucursal }}</td><td class="px-2 py-2">{{ q.tipo }}</td>
                            <td class="px-2 py-2 font-bold">{{ money(q.monto) }}</td>
                            <td class="px-2 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="q.estado === 'pagado' ? 'bg-emerald-600' : 'bg-amber-500 text-black'">{{ q.estado }}</span></td>
                            <td class="px-2 py-2">{{ new Date(q.created_at).toLocaleString('es-BO') }}</td>
                            <td class="px-2 py-2">{{ q.paid_at ? new Date(q.paid_at).toLocaleString('es-BO') : '—' }}</td>
                        </tr>
                        <tr v-if="!props.qrDetalle.length"><td colspan="7" class="px-2 py-8 text-center text-slate-400">Sin pagos QR en el periodo</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <div v-if="mostrarDetalle" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarDetalle = false">
            <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <template v-if="detalle">
                    <h3 class="mb-2 text-lg font-semibold">Detalle de Ticket #{{ detalle.id }}</h3>
                    <p class="mb-3 text-sm text-slate-300">{{ detalle.cliente_nombre || 'Público General' }} · {{ detalle.metodo_pago }} · <b>{{ detalle.estado }}</b></p>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Cant.</th><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Precio</th><th class="px-2 py-2">Importe</th><th class="px-2 py-2">Devuelto</th><th class="px-2 py-2"></th></tr></thead>
                        <tbody>
                            <tr v-for="i in detalle.items" :key="i.id" class="border-b border-slate-700">
                                <td class="px-2 py-2">{{ i.cantidad }}</td><td class="px-2 py-2">{{ i.descripcion }}</td>
                                <td class="px-2 py-2">{{ money(i.precio_unitario) }}</td><td class="px-2 py-2">{{ money(i.importe) }}</td>
                                <td class="px-2 py-2">{{ i.devuelto || 0 }}</td>
                                <td class="px-2 py-2"><button v-if="detalle.estado === 'completada' && Number(i.cantidad) > Number(i.devuelto || 0)" type="button" class="rounded-lg bg-orange-600 px-2 py-1 text-xs font-bold text-white" @click="devolver(i.id, Number(i.cantidad) - Number(i.devuelto || 0))">Devolver</button></td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="mt-3 flex justify-between text-base font-bold"><span>TOTAL NETO:</span><span>{{ money(detalle.total_neto) }}</span></div>
                    <div class="mt-4 flex justify-end gap-2">
                        <button v-if="detalle.estado === 'completada'" type="button" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white" @click="cancelarVenta(detalle.id)">Cancelar Venta Completa</button>
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarDetalle = false">Cerrar</button>
                    </div>
                </template>
                <p v-else class="py-6 text-center text-slate-400">Cargando…</p>
            </div>
        </div>
    </div>
</template>
