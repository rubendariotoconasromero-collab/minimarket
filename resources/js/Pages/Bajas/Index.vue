<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { PackageX, Search, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppRadioGroup from '../../Components/ui/AppRadioGroup.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatCard from '../../Components/ui/StatCard.vue';
import { buscarProductos, money } from '../../lib/api';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    vencidos: { type: Array, required: true },
    excedenteDisponible: { type: Number, default: 0 },
    excedenteTotal: { type: Number, default: 0 },
    excedenteUsado: { type: Number, default: 0 },
    historial: { type: Array, required: true },
    filtros: { type: Object, required: true },
    cajeros: { type: Array, default: () => [] },
});

const { confirmar } = useConfirm();

const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fCajero = ref(props.filtros.cajero_id ?? 0);
function filtrar() {
    router.get('/bajas', { desde: fDesde.value, hasta: fHasta.value, cajero_id: fCajero.value }, { preserveState: true });
}

// Baja de lote vencido (por fila)
const cantVencido = ref({});
async function darBajaVencido(lote) {
    const cant = parseFloat(cantVencido.value[lote.id]) || 0;
    if (cant <= 0) return;
    const ok = await confirmar({ titulo: 'Dar de baja', mensaje: '¿Dar de baja el producto vencido?', textoConfirmar: 'Sí, dar de baja', tono: 'danger' });
    if (!ok) return;
    router.post('/bajas', {
        producto_id: lote.producto_id, stock_lote_id: lote.id, cantidad: cant,
        tipo_baja: 'vencido', basado_en: 'costo', motivo: 'Producto vencido',
    }, { preserveScroll: true });
}

// Baja comercial
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
const seleccionado = ref(null);
const formComercial = useForm({
    producto_id: '', cantidad: 1, basado_en: 'costo', motivo: '', tipo_baja: 'comercial',
});
let timer = null;
async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }
function seleccionar(p) {
    seleccionado.value = p;
    formComercial.producto_id = p.id;
    mostrarResultados.value = false;
    buscar.value = p.descripcion;
}
const montoComercial = computed(() => {
    if (!seleccionado.value) return 0;
    const precio = formComercial.basado_en === 'venta' ? Number(seleccionado.value.precio_venta) : Number(seleccionado.value.precio_costo);
    return (parseFloat(formComercial.cantidad) || 0) * precio;
});
const excedenteInsuficiente = computed(() => montoComercial.value > Number(props.excedenteDisponible) + 0.009);
const sinStockSuficiente = computed(() =>
    seleccionado.value && (parseFloat(formComercial.cantidad) || 0) > Number(seleccionado.value.existencia ?? 0));

// Modal baja genérica
const mostrarModalBaja = ref(false);
const formModal = useForm({ producto_id: '', cantidad: 1, motivo: '', tipo_baja: 'vencido', basado_en: 'costo' });
const buscarModal = ref('');
const resultadosModal = ref([]);
const selModal = ref(null);
let timerModal = null;
async function buscarModalProducto() {
    resultadosModal.value = await buscarProductos(buscarModal.value, { limit: 15 });
}
function onEscribirModal() { clearTimeout(timerModal); timerModal = setTimeout(buscarModalProducto, 220); }
function seleccionarModal(p) {
    selModal.value = p;
    formModal.producto_id = p.id;
    buscarModal.value = p.descripcion;
    resultadosModal.value = [];
}

const columnasVencidos = [
    { key: 'producto', label: 'Producto' }, { key: 'vence', label: 'Vencimiento' },
    { key: 'stock', label: 'Stock lote', align: 'right' }, { key: 'cantidad', label: 'Cant. baja' },
    { key: 'accion', label: 'Acción', align: 'right' },
];
const columnasHistorial = [
    { key: 'fecha', label: 'Fecha' }, { key: 'producto', label: 'Producto' },
    { key: 'motivo', label: 'Motivo' }, { key: 'cantidad', label: 'Cant.', align: 'right' },
    { key: 'excedente', label: 'Exc. usado', align: 'right' }, { key: 'usuario', label: 'Cajero' },
];
</script>

<template>
    <div>
        <PageHeader title="Bajas" subtitle="Productos vencidos y bajas comerciales contra excedente de caja" :icon="PackageX">
            <template #actions>
                <AppButton variant="danger" @click="mostrarModalBaja = true">+ Nueva baja</AppButton>
            </template>
        </PageHeader>

        <div class="grid min-w-0 gap-4 lg:grid-cols-2">
            <section class="card">
                <div class="card-head">
                    <h3 class="card-title">Productos vencidos activos</h3>
                    <AppBadge tone="danger">{{ props.vencidos.length }}</AppBadge>
                </div>
                <AppTable :columns="columnasVencidos" :rows="props.vencidos" dense empty-title="No hay productos vencidos en inventario">
                    <template #cell-producto="{ row }">
                        <b>{{ row.descripcion }}</b><br>
                        <span class="muted text-xs">{{ row.codigo_barras || '' }}</span>
                    </template>
                    <template #cell-vence="{ row }">
                        <b class="text-danger-text">{{ new Date(row.fecha_vencimiento + 'T00:00:00').toLocaleDateString('es-BO') }}</b>
                    </template>
                    <template #cell-stock="{ row }"><span class="num">{{ row.cantidad }}</span></template>
                    <template #cell-cantidad="{ row }">
                        <AppInput v-model="cantVencido[row.id]" type="number" step="any" min="0" :max="row.cantidad" :placeholder="String(row.cantidad)" class="w-24" :aria-label="`Cantidad a dar de baja de ${row.descripcion}`" />
                    </template>
                    <template #cell-accion="{ row }">
                        <AppButton variant="danger" size="sm" @click="darBajaVencido(row)">Dar de baja</AppButton>
                    </template>
                </AppTable>
            </section>

            <section class="card">
                <StatCard label="Excedente disponible" :value="money(props.excedenteDisponible)" hint="Sobrantes de caja para respaldar bajas comerciales" :icon="PackageX" tone="success" />
                <p class="muted text-xs mt-2">Excedente acumulado: {{ money(props.excedenteTotal) }} · Ya usado: {{ money(props.excedenteUsado) }}</p>

                <div class="buscador mt-3">
                    <AppField label="Buscar producto (baja comercial)">
                        <AppInput v-model="buscar" type="text" placeholder="Buscar producto…" autocomplete="off" @input="onEscribir">
                            <template #prefix><Search :size="16" /></template>
                        </AppInput>
                    </AppField>
                    <div v-if="mostrarResultados" class="resultados">
                        <button v-for="p in resultados" :key="p.id" type="button" class="resultado" @click="seleccionar(p)">
                            <b>{{ p.descripcion }}</b>
                            <span class="muted text-xs">{{ p.codigo_barras || '' }} · Stock {{ p.existencia }}</span>
                        </button>
                        <p v-if="!resultados.length" class="vacio">Sin resultados</p>
                    </div>
                </div>
                <p class="text-sm mt-2">Producto: <b>{{ seleccionado?.descripcion ?? '—' }}</b></p>

                <form @submit.prevent="formComercial.post('/bajas', { preserveScroll: true })">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <AppField label="Costo / venta">
                            <span class="text-sm">{{ seleccionado ? `Costo ${money(seleccionado.precio_costo)} · Venta ${money(seleccionado.precio_venta)}` : '—' }}</span>
                        </AppField>
                        <AppField label="Stock">
                            <span class="text-sm">{{ seleccionado ? seleccionado.existencia : '—' }}</span>
                        </AppField>
                        <AppField label="Cantidad a retirar">
                            <AppInput v-model="formComercial.cantidad" type="number" step="any" min="0" required />
                        </AppField>
                        <AppField label="Deducir excedente según">
                            <AppRadioGroup
                                v-model="formComercial.basado_en" name="basado-en"
                                :options="[{ value: 'costo', label: 'Al costo' }, { value: 'venta', label: 'Al precio venta' }]"
                            />
                        </AppField>
                    </div>
                    <div v-if="excedenteInsuficiente" class="warn-box">¡Excedente insuficiente para esta operación! (disp. {{ money(props.excedenteDisponible) }})</div>
                    <AppField label="Motivo" class="mt-3">
                        <AppInput v-model="formComercial.motivo" type="text" placeholder="Motivo de la baja comercial" />
                    </AppField>
                    <AppButton
                        type="submit" variant="danger" block class="mt-3"
                        :disabled="!seleccionado || excedenteInsuficiente || sinStockSuficiente" :loading="formComercial.processing"
                    >Confirmar baja comercial · {{ money(montoComercial) }}</AppButton>
                </form>
            </section>
        </div>

        <section class="card mt-5">
            <h3 class="card-title">Historial de bajas</h3>
            <FilterBar as-form @submit="filtrar">
                <AppInput v-model="fDesde" type="date" class="filtro-fecha" aria-label="Desde" />
                <AppInput v-model="fHasta" type="date" class="filtro-fecha" aria-label="Hasta" />
                <AppSelect v-model="fCajero" class="filtro-sel" aria-label="Usuario">
                    <option :value="0">Todos los cajeros</option>
                    <option v-for="u in props.cajeros" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </AppSelect>
                <AppButton type="submit">Filtrar</AppButton>
            </FilterBar>
            <AppTable :columns="columnasHistorial" :rows="props.historial" dense empty-title="No hay registros de bajas">
                <template #cell-fecha="{ row }">{{ new Date(row.created_at).toLocaleString('es-BO') }}</template>
                <template #cell-producto="{ row }"><b>{{ row.descripcion }}</b></template>
                <template #cell-motivo="{ row }">{{ row.motivo || '—' }}</template>
                <template #cell-cantidad="{ row }"><span class="num">{{ row.cantidad }}</span></template>
                <template #cell-excedente="{ row }"><span class="num">{{ Number(row.monto_excedente_usado) > 0 ? money(row.monto_excedente_usado) : '—' }}</span></template>
                <template #cell-usuario="{ row }">{{ row.usuario || '' }}</template>
            </AppTable>
        </section>

        <AppModal v-model="mostrarModalBaja" title="Registrar nueva baja" size="sm">
            <form id="baja-form" @submit.prevent="formModal.post('/bajas', { preserveScroll: true, onSuccess: () => { mostrarModalBaja = false; } })">
                <div class="buscador mb-3">
                    <AppField label="Buscar producto">
                        <AppInput v-model="buscarModal" type="text" placeholder="Buscar producto…" autocomplete="off" @input="onEscribirModal">
                            <template #prefix><Search :size="16" /></template>
                        </AppInput>
                    </AppField>
                    <div v-if="resultadosModal.length" class="resultados">
                        <button v-for="p in resultadosModal" :key="p.id" type="button" class="resultado" @click="seleccionarModal(p)">
                            <b>{{ p.descripcion }}</b>
                            <span class="muted text-xs">Stock {{ p.existencia }}</span>
                        </button>
                    </div>
                </div>
                <p class="text-sm">Producto: <b>{{ selModal?.descripcion ?? '—' }}</b><br>
                    <span class="muted text-xs">Stock: {{ selModal?.existencia ?? '—' }} · Costo: {{ selModal ? money(selModal.precio_costo) : '—' }}</span>
                </p>
                <AppField label="Cantidad" class="mt-3" :error="formModal.errors.cantidad">
                    <AppInput v-model="formModal.cantidad" type="number" step="any" min="0" required />
                </AppField>
                <AppField label="Motivo" class="mt-3">
                    <AppInput v-model="formModal.motivo" type="text" required placeholder="Motivo de la baja" />
                </AppField>
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarModalBaja = false">Cancelar</AppButton>
                <AppButton type="submit" form="baja-form" variant="danger" :disabled="!selModal" :loading="formModal.processing">Confirmar baja</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); min-width: 0; }
.card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.buscador { position: relative; }
.resultados {
    position: absolute; left: 0; right: 0; top: 100%; z-index: 30; margin-top: 4px; max-height: 240px; overflow-y: auto;
    background: var(--surface); border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow-lg); padding: 6px;
}
.resultado {
    display: flex; flex-direction: column; align-items: flex-start; gap: 2px; width: 100%;
    text-align: left; padding: 9px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--fg); font: inherit; font-size: 13px; cursor: pointer;
}
.resultado:hover { background: var(--surface-2); }
.vacio { margin: 0; padding: 10px; color: var(--muted); font-size: 13px; }
.warn-box { margin-top: 12px; border: 1px solid var(--danger); background: var(--danger-soft); color: var(--danger-text); border-radius: 12px; padding: 10px 12px; font-size: 13px; font-weight: 700; }
.filtro-fecha { width: 160px; }
.filtro-sel { width: 200px; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.text-sm { font-size: 13px; }
.num { font-variant-numeric: tabular-nums; }
</style>
