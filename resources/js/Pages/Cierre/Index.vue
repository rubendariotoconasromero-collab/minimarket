<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Banknote, Lock, Printer, Wallet } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatCard from '../../Components/ui/StatCard.vue';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'realizar' },
    turno: { type: Object, default: null },
    resumen: { type: Object, default: null },
    fondoConfigurado: { type: Number, default: 250 },
    historial: { type: Array, default: () => [] },
    filtros: { type: Object, required: true },
    usuarios: { type: Array, default: () => [] },
    turnoPrint: { type: Object, default: null },
    resumenPrint: { type: Object, default: null },
    nombreNegocio: { type: String, default: 'Minimarket' },
});

const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const { confirmar } = useConfirm();

const fUsuario = ref(props.filtros.usuario_id ?? 0);
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
function filtrarHistorial() {
    router.get('/cierre-caja', { tab: 'historial', usuario_id: fUsuario.value, desde: fDesde.value, hasta: fHasta.value }, { preserveState: true });
}

// Arqueo
const denominaciones = [200, 100, 50, 20, 10, 5, 2, 1];
const cantDen = ref(Object.fromEntries(denominaciones.map((d) => [d, 0])));
const monedas = ref(0);
const efectivoReal = ref('');
const totalDenominaciones = computed(() =>
    denominaciones.reduce((s, d) => s + (Number(cantDen.value[d]) || 0) * d, 0) + (parseFloat(monedas.value) || 0));
const diferencia = computed(() => {
    const real = parseFloat(efectivoReal.value);
    if (isNaN(real) || !props.resumen) return 0;
    return Math.round((real - props.resumen.efectivo_esperado) * 100) / 100;
});

const formAbrir = useForm({ fondo_inicial: props.fondoConfigurado });
const formCerrar = useForm({ efectivo_real: '' });

function imprimir() {
    window.print();
}

async function cerrarCaja() {
    const ok = await confirmar({
        titulo: 'Cerrar caja',
        mensaje: '¿Cerrar la caja del turno? Esta acción no se puede deshacer.',
        textoConfirmar: 'Sí, cerrar caja',
        tono: 'danger',
    });
    if (ok) {
        formCerrar.efectivo_real = efectivoReal.value;
        formCerrar.post('/cierre-caja/cerrar');
    }
}

const tabs = [
    { value: 'realizar', label: 'Realizar cierre', href: '/cierre-caja?tab=realizar' },
    { value: 'historial', label: 'Historial de cierres', href: '/cierre-caja?tab=historial' },
];

const columnasHistorial = [
    { key: 'apertura', label: 'Apertura' },
    { key: 'cierre', label: 'Cierre' },
    { key: 'usuario', label: 'Usuario' },
    { key: 'n_ventas', label: 'Nº ventas', align: 'right' },
    { key: 'inicial', label: 'Inicial', align: 'right' },
    { key: 'efectivo', label: 'Efectivo', align: 'right' },
    { key: 'qr', label: 'QR', align: 'right' },
    { key: 'tarjeta', label: 'Tarjeta', align: 'right' },
    { key: 'credito', label: 'Crédito', align: 'right' },
    { key: 'gastos', label: 'Gastos', align: 'right' },
    { key: 'esperado', label: 'Esperado', align: 'right' },
    { key: 'real', label: 'Real', align: 'right' },
    { key: 'total', label: 'Total ventas', align: 'right' },
    { key: 'diferencia', label: 'Diferencia', align: 'right' },
    { key: 'acciones', label: '', align: 'right' },
];
</script>

<template>
    <div>
        <div v-if="props.turnoPrint && props.resumenPrint" class="print-card">
            <div class="print-card__head">
                <h3 class="print-card__title">Resumen del turno #{{ props.turnoPrint.id }}</h3>
                <AppButton variant="success" size="sm" :icon="Printer" @click="imprimir">Imprimir ticket</AppButton>
                <AppButton as="link" href="/cierre-caja?tab=historial" variant="secondary" size="sm">← Historial</AppButton>
            </div>
            <div id="ticketPrint" class="mx-auto mt-4 w-[80mm] bg-white p-3 text-xs text-slate-900 print:block">
                <div class="text-center text-sm font-extrabold">{{ props.nombreNegocio }}</div>
                <div class="text-center">CIERRE DE CAJA #{{ props.turnoPrint.id }}</div>
                <div>Apertura: {{ new Date(props.turnoPrint.fecha_apertura).toLocaleString('es-BO') }}</div>
                <div>Cierre: {{ new Date(props.turnoPrint.fecha_cierre).toLocaleString('es-BO') }}</div>
                <hr class="my-2">
                <div class="flex justify-between"><span>Ventas (nº)</span><span>{{ props.resumenPrint.n_ventas }}</span></div>
                <div class="flex justify-between"><span>Total Ventas</span><span>{{ money(props.resumenPrint.total_ventas_bruto) }}</span></div>
                <div class="flex justify-between"><span>Efectivo</span><span>{{ money(props.resumenPrint.por_metodo?.efectivo) }}</span></div>
                <div class="flex justify-between"><span>QR</span><span>{{ money(props.resumenPrint.por_metodo?.qr) }}</span></div>
                <div class="flex justify-between"><span>Tarjeta</span><span>{{ money(props.resumenPrint.por_metodo?.tarjeta) }}</span></div>
                <div class="flex justify-between"><span>Crédito</span><span>{{ money(props.resumenPrint.por_metodo?.credito) }}</span></div>
                <div class="flex justify-between"><span>Gastos</span><span>- {{ money(props.resumenPrint.gastos) }}</span></div>
                <div class="flex justify-between"><span>Devoluciones</span><span>- {{ money(props.resumenPrint.total_devoluciones) }}</span></div>
                <hr class="my-2">
                <div class="flex justify-between"><span>Fondo inicial</span><span>{{ money(props.turnoPrint.fondo_inicial) }}</span></div>
                <div class="flex justify-between"><span>Esperado (efectivo)</span><span>{{ money(props.turnoPrint.efectivo_esperado) }}</span></div>
                <div class="flex justify-between"><span>Real contado</span><span>{{ money(props.turnoPrint.efectivo_real) }}</span></div>
                <div class="flex justify-between font-extrabold"><span>Diferencia</span><span>{{ money(props.turnoPrint.diferencia) }}</span></div>
            </div>
        </div>

        <PageHeader title="Cierre de caja" subtitle="Arqueo y cierre del turno de caja" :icon="Lock" />

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <template v-if="props.tab === 'historial'">
            <FilterBar as-form @submit="filtrarHistorial">
                <AppSelect v-model="fUsuario" aria-label="Usuario" class="filtro-usuario">
                    <option :value="0">Todos los usuarios</option>
                    <option v-for="u in props.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </AppSelect>
                <AppInput v-model="fDesde" type="date" aria-label="Desde" class="filtro-fecha" />
                <AppInput v-model="fHasta" type="date" aria-label="Hasta" class="filtro-fecha" />
                <AppButton type="submit">Filtrar</AppButton>
            </FilterBar>

            <div class="tabla-card">
                <AppTable :columns="columnasHistorial" :rows="props.historial" dense empty-title="No se encontraron cierres en este periodo" empty-hint="Por defecto se muestran los últimos 30 días">
                    <template #cell-apertura="{ row }">{{ new Date(row.fecha_apertura).toLocaleString('es-BO') }}</template>
                    <template #cell-cierre="{ row }">{{ new Date(row.fecha_cierre).toLocaleString('es-BO') }}</template>
                    <template #cell-usuario="{ row }">{{ row.usuario }}</template>
                    <template #cell-n_ventas="{ row }"><span class="num">{{ row.resumen_calculado?.n_ventas ?? 0 }}</span></template>
                    <template #cell-inicial="{ row }"><span class="num">{{ money(row.fondo_inicial) }}</span></template>
                    <template #cell-efectivo="{ row }"><span class="num">{{ money(row.resumen_calculado?.por_metodo?.efectivo) }}</span></template>
                    <template #cell-qr="{ row }"><span class="num">{{ money(row.resumen_calculado?.por_metodo?.qr) }}</span></template>
                    <template #cell-tarjeta="{ row }"><span class="num">{{ money(row.resumen_calculado?.por_metodo?.tarjeta) }}</span></template>
                    <template #cell-credito="{ row }"><span class="num">{{ money(row.resumen_calculado?.por_metodo?.credito) }}</span></template>
                    <template #cell-gastos="{ row }"><span class="num">{{ money(row.resumen_calculado?.gastos) }}</span></template>
                    <template #cell-esperado="{ row }"><b class="num">{{ money(row.efectivo_esperado) }}</b></template>
                    <template #cell-real="{ row }"><b class="num">{{ money(row.efectivo_real) }}</b></template>
                    <template #cell-total="{ row }"><span class="num">{{ money(row.total_ventas) }}</span></template>
                    <template #cell-diferencia="{ row }">
                        <b class="num" :class="Number(row.diferencia) < 0 ? 'text-danger-text' : 'text-success-text'">{{ money(row.diferencia) }}</b>
                    </template>
                    <template #cell-acciones="{ row }">
                        <AppButton as="link" :href="`/cierre-caja?cierre=${row.id}`" variant="secondary" size="sm" :icon="Printer" aria-label="Ver ticket" />
                    </template>
                </AppTable>
            </div>
        </template>

        <template v-else>
            <div v-if="!props.turno" class="sin-caja">
                <EmptyState title="No hay caja abierta" hint="Abre un turno para registrar ventas. El fondo inicial se toma de la configuración.">
                    <template #icon><Lock :size="24" /></template>
                </EmptyState>
                <form class="abrir-caja" @submit.prevent="formAbrir.post('/cierre-caja/abrir', { preserveScroll: true })">
                    <AppField label="Fondo inicial (Bs)">
                        <AppInput v-model="formAbrir.fondo_inicial" type="number" step="any" min="0" inputmode="decimal" class="fondo-input" aria-label="Fondo inicial" />
                    </AppField>
                    <AppButton type="submit" variant="success" size="lg" :loading="formAbrir.processing">Abrir caja</AppButton>
                </form>
            </div>

            <template v-else>
                <div class="arqueo-stats">
                    <StatCard label="Efectivo esperado" :value="money(props.resumen.efectivo_esperado)" hint="Fondo + ventas + abonos − gastos − devoluciones" :icon="Wallet" tone="brand" />
                    <StatCard label="Contado" :value="money(efectivoReal || 0)" hint="Según el arqueo de denominaciones" :icon="Banknote" />
                    <StatCard
                        label="Diferencia" :value="money(diferencia)"
                        :hint="diferencia === 0 ? 'Caja cuadrada' : diferencia > 0 ? 'Sobrante' : 'Faltante'"
                        :icon="Wallet" :tone="diferencia < 0 ? 'danger' : 'success'"
                    />
                </div>

                <div class="cierre-grid">
                    <section class="card">
                        <h3 class="card-title">Ventas del turno <span class="badge-brand">{{ props.resumen.n_ventas }}</span></h3>
                        <div class="row"><span>Total ventas</span><b class="num">{{ money(props.resumen.total_ventas_bruto) }}</b></div>
                        <div class="row"><span>Total devoluciones</span><span class="num text-danger-text">- {{ money(props.resumen.total_devoluciones) }}</span></div>
                        <div class="row"><span>Total gastos</span><span class="num text-danger-text">- {{ money(props.resumen.gastos) }}</span></div>
                        <hr class="divider">
                        <h4 class="sub-title">Ventas por método de pago</h4>
                        <div class="row"><span>Efectivo</span><span class="num">{{ money(props.resumen.por_metodo.efectivo) }}</span></div>
                        <div class="row"><span>Tarjeta</span><span class="num">{{ money(props.resumen.por_metodo.tarjeta) }}</span></div>
                        <div class="row"><span>QR</span><span class="num">{{ money(props.resumen.por_metodo.qr) }}</span></div>
                        <div class="row"><span>Crédito</span><span class="num">{{ money(props.resumen.por_metodo.credito) }}</span></div>
                        <hr class="divider">
                        <div class="row row--total"><span>Total neto</span><span class="num">{{ money(props.resumen.total_neto) }}</span></div>
                    </section>

                    <section class="card">
                        <h3 class="card-title">Otros movimientos del turno</h3>
                        <h4 class="sub-title">Abonos de créditos</h4>
                        <div class="row"><span>Abonos en efectivo</span><span class="num text-success-text">+ {{ money(props.resumen.abonos_efectivo) }}</span></div>
                        <div class="row"><span>Abonos en QR</span><span class="num">+ {{ money(props.resumen.abonos_qr) }}</span></div>
                        <hr class="divider">
                        <h4 class="sub-title">Devoluciones</h4>
                        <div class="row"><span>En efectivo</span><span class="num text-danger-text">- {{ money(props.resumen.devoluciones.efectivo) }}</span></div>
                        <div class="row"><span>En QR</span><span class="num">- {{ money(props.resumen.devoluciones.qr) }}</span></div>
                        <div class="row"><span>En tarjeta</span><span class="num">- {{ money(props.resumen.devoluciones.tarjeta) }}</span></div>
                    </section>

                    <section class="card">
                        <h3 class="card-title">Realizar cierre de caja</h3>
                        <h4 class="sub-title">Dinero en caja</h4>
                        <div class="row"><span>Fondo inicial</span><span class="num">{{ money(props.turno.fondo_inicial) }}</span></div>
                        <div class="row"><span>Ventas en efectivo</span><span class="num">+ {{ money(props.resumen.por_metodo.efectivo) }}</span></div>
                        <div class="row"><span>Abonos en efectivo</span><span class="num">+ {{ money(props.resumen.abonos_efectivo) }}</span></div>
                        <div class="row"><span>Gastos del turno</span><span class="num text-danger-text">- {{ money(props.resumen.gastos) }}</span></div>
                        <div class="row"><span>Devoluciones de efectivo</span><span class="num text-danger-text">- {{ money(props.resumen.devoluciones.efectivo) }}</span></div>
                        <div class="row row--total"><span>Efectivo esperado</span><span class="num">{{ money(props.resumen.efectivo_esperado) }}</span></div>

                        <form @submit.prevent="cerrarCaja">
                            <h4 class="sub-title mt-3">Arqueo de caja (bolivianos)</h4>
                            <div class="den-grid">
                                <div v-for="d in denominaciones" :key="d">
                                    <label class="den-label" :for="`den-${d}`">Bs {{ d }} ×</label>
                                    <AppInput
                                        :id="`den-${d}`" v-model="cantDen[d]" type="number" min="0" inputmode="numeric"
                                        @input="efectivoReal = totalDenominaciones.toFixed(2)"
                                    />
                                </div>
                                <div>
                                    <label class="den-label" for="den-monedas">Monedas Bs</label>
                                    <AppInput id="den-monedas" v-model="monedas" type="number" step="any" min="0" inputmode="decimal" @input="efectivoReal = totalDenominaciones.toFixed(2)" />
                                </div>
                            </div>
                            <AppField label="Efectivo real (contado)" class="mt-3" :error="formCerrar.errors.efectivo_real">
                                <AppInput
                                    v-model="efectivoReal" type="number" step="any" min="0" required inputmode="decimal"
                                    :invalid="!!formCerrar.errors.efectivo_real"
                                />
                            </AppField>
                            <div class="row"><span>Diferencia</span><b class="num" :class="diferencia < 0 ? 'text-danger-text' : 'text-success-text'">{{ money(diferencia) }}</b></div>
                            <AppButton type="submit" variant="danger" size="lg" block :loading="formCerrar.processing" class="mt-3">
                                Cerrar caja
                            </AppButton>
                        </form>
                    </section>
                </div>
            </template>
        </template>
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
.print-card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 16px; margin-bottom: 16px; box-shadow: var(--shadow-sm); }
.print-card__head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.print-card__title { margin: 0; font-size: 15px; font-weight: 700; color: var(--fg); flex: 1; }
.filtro-usuario { width: 190px; }
.filtro-fecha { width: 165px; }
.tabla-card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 8px; box-shadow: var(--shadow-sm); }
.sin-caja { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 24px; box-shadow: var(--shadow-sm); }
.abrir-caja { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: center; gap: 10px; margin-top: 8px; }
.fondo-input { width: 170px; }
.arqueo-stats { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 16px; }
.cierre-grid { display: grid; gap: 14px; }
@media (min-width: 1024px) { .cierre-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; color: var(--fg); display: flex; align-items: center; gap: 8px; }
.badge-brand { background: var(--brand-soft); color: var(--brand-text); border-radius: 999px; padding: 2px 9px; font-size: 11px; font-weight: 700; }
.sub-title { margin: 8px 0 4px; font-size: 13px; font-weight: 700; color: var(--fg-2); }
.row { display: flex; justify-content: space-between; gap: 10px; padding: 3px 0; font-size: 13.5px; color: var(--muted); }
.row--total { border-top: 1px solid var(--line); margin-top: 6px; padding-top: 8px; font-size: 16px; font-weight: 800; color: var(--fg); }
.divider { border: 0; border-top: 1px solid var(--line); margin: 8px 0; }
.den-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.den-label { display: block; margin-bottom: 3px; font-size: 11px; font-weight: 700; color: var(--muted); }
.num { font-variant-numeric: tabular-nums; }
</style>
