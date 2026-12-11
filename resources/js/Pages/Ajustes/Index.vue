<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { useForm } from '@inertiajs/vue3';
import { ClipboardCheck, FileSpreadsheet, History, Plus, Search, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'conteo' },
    historial: { type: Array, default: () => [] },
    detalle: { type: Array, default: () => [] },
    ajusteVerId: { type: Number, default: 0 },
});

// ---------- Conteo físico por lote ----------
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
let timerBusqueda = null;

const filas = ref([]);
const formConteo = useForm({ motivo: 'Conteo físico', items_json: '[]' });

async function buscarProductos() {
    try {
        const r = await fetch('/api/buscar-productos?q=' + encodeURIComponent(buscar.value.trim()) + '&limit=15&no_packages=1', { headers: { Accept: 'application/json' } });
        resultados.value = r.ok ? await r.json() : [];
        mostrarResultados.value = true;
    } catch (_) {
        resultados.value = [];
    }
}

function alEscribir() {
    clearTimeout(timerBusqueda);
    timerBusqueda = setTimeout(buscarProductos, 220);
}

function agregarProducto(p) {
    mostrarResultados.value = false;
    buscar.value = '';
    if (!p.usa_vencimiento) {
        if (filas.value.some((f) => f.producto_id === p.id && !f.esNuevo)) return;
        filas.value.push({
            producto_id: p.id, descripcion: p.descripcion, codigo: p.codigo_barras,
            usa_vencimiento: false, loteId: null, fecha: null,
            actual: Number(p.existencia ?? 0), nuevo: Number(p.existencia ?? 0), esNuevo: false,
        });
        return;
    }
    (p.lotes ?? []).forEach((l) => {
        if (filas.value.some((f) => f.loteId === l.id)) return;
        filas.value.push({
            producto_id: p.id, descripcion: p.descripcion, codigo: p.codigo_barras,
            usa_vencimiento: true, loteId: l.id, fecha: l.fecha_vencimiento,
            actual: Number(l.cantidad), nuevo: Number(l.cantidad), esNuevo: false,
        });
    });
    if (!(p.lotes ?? []).length) {
        filas.value.push({
            producto_id: p.id, descripcion: p.descripcion, codigo: p.codigo_barras,
            usa_vencimiento: true, loteId: null, fecha: '', actual: 0, nuevo: 0, esNuevo: true,
        });
    }
}

async function onEnterBuscar() {
    await buscarProductos();
    if (resultados.value[0]) agregarProducto(resultados.value[0]);
}

function agregarLoteNuevo(productoId) {
    const base = filas.value.find((f) => f.producto_id === productoId);
    if (!base) return;
    filas.value.push({
        producto_id: base.producto_id, descripcion: base.descripcion, codigo: base.codigo,
        usa_vencimiento: true, loteId: null, fecha: '', actual: 0, nuevo: 0, esNuevo: true,
    });
}

function diferencia(f) { return Number(f.nuevo || 0) - Number(f.actual || 0); }

const itemsPayload = computed(() => filas.value.map((f) => f.esNuevo
    ? { producto_id: f.producto_id, stock_lote_id: null, fecha_vencimiento: f.fecha || null, stock_nuevo: Number(f.nuevo || 0) }
    : { producto_id: f.producto_id, stock_lote_id: f.loteId, stock_nuevo: Number(f.nuevo || 0) }));

function guardarConteo() {
    formConteo.items_json = JSON.stringify(itemsPayload.value);
    formConteo.post('/ajustes-inventario/conteo', {
        onSuccess: () => { filas.value = []; },
    });
}

// ---------- Excel ----------
const excelForm = useForm({ archivo: null, fecha_vencimiento: '' });
const { confirmar } = useConfirm();

async function procesarAjusteExcel() {
    const ok = await confirmar({
        titulo: 'Ajuste masivo',
        mensaje: '¿Procesar el ajuste masivo desde el archivo?',
        textoConfirmar: 'Sí, procesar',
        tono: 'danger',
    });
    if (ok) excelForm.post('/ajustes-inventario/excel', { forceFormData: true, preserveScroll: true });
}

const tabs = [
    { value: 'conteo', label: 'Conteo físico', href: '/ajustes-inventario?tab=conteo' },
    { value: 'excel', label: 'Ajuste por Excel', href: '/ajustes-inventario?tab=excel' },
    { value: 'historial', label: 'Historial de ajustes', href: '/ajustes-inventario?tab=historial' },
];

const columnasConteo = [
    { key: 'producto', label: 'Producto' },
    { key: 'lote', label: 'Lote / vence' },
    { key: 'actual', label: 'Stock actual', align: 'right' },
    { key: 'nuevo', label: 'Nuevo stock (contado)' },
    { key: 'diferencia', label: 'Diferencia', align: 'right' },
    { key: 'acciones', label: '', align: 'right' },
];
const columnasDetalle = [
    { key: 'descripcion', label: 'Producto' },
    { key: 'codigo', label: 'Código' },
    { key: 'anterior', label: 'Anterior', align: 'right' },
    { key: 'nuevo', label: 'Nuevo', align: 'right' },
    { key: 'diferencia', label: 'Diferencia', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader title="Ajustes de inventario" subtitle="Realiza conteos físicos o carga ajustes por Excel/CSV" :icon="ClipboardCheck">
            <template #actions>
                <AppButton as="link" href="/inventario?view=ajustes" variant="secondary">Ajuste masivo →</AppButton>
            </template>
        </PageHeader>

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <section v-if="props.tab === 'conteo'" class="card">
            <h3 class="card-title">Realizar conteo físico (por lote)</h3>
            <div class="buscador">
                <AppField label="Escanea o busca productos para agregarlos al conteo físico">
                    <AppInput v-model="buscar" type="text" aria-label="Buscar producto" placeholder="Buscar producto o escanear código…" autocomplete="off" @input="alEscribir" @focus="buscarProductos" @keydown.enter.prevent="onEnterBuscar">
                        <template #prefix><Search :size="16" /></template>
                    </AppInput>
                </AppField>
                <div v-if="mostrarResultados" class="resultados">
                    <button v-for="p in resultados" :key="p.id" type="button" class="resultado" @click="agregarProducto(p)">
                        <span class="resultado__info">
                            <b>{{ p.descripcion }}</b>
                            <span class="muted text-xs">{{ p.codigo_barras || '' }} · Stock {{ p.existencia }}</span>
                        </span>
                        <AppBadge v-if="p.usa_vencimiento" tone="warning">por lotes</AppBadge>
                    </button>
                    <p v-if="!resultados.length" class="vacio">Sin resultados</p>
                </div>
            </div>

            <form @submit.prevent="guardarConteo">
                <AppField label="Motivo" class="max-w-sm mb-3">
                    <AppInput v-model="formConteo.motivo" type="text" />
                </AppField>
                <p v-if="formConteo.errors.items_json" class="error-text">{{ formConteo.errors.items_json }}</p>

                <AppTable :columns="columnasConteo" :rows="filas" dense empty-title="Busca productos para agregarlos al conteo físico">
                    <template #cell-producto="{ row }">
                        <b>{{ row.descripcion }}</b><br><span class="muted text-xs">{{ row.codigo || '' }}</span>
                    </template>
                    <template #cell-lote="{ row }">
                        <span v-if="!row.usa_vencimiento" class="muted">Sin vencimiento</span>
                        <span v-else-if="row.esNuevo" class="inline-flex items-center gap-2">
                            Nuevo lote <AppInput v-model="row.fecha" type="date" class="w-44" aria-label="Fecha del lote nuevo" />
                        </span>
                        <span v-else>{{ row.fecha ? new Date(row.fecha + 'T00:00:00').toLocaleDateString('es-BO') : '—' }}</span>
                    </template>
                    <template #cell-actual="{ row }"><span class="num">{{ row.actual }}</span></template>
                    <template #cell-nuevo="{ row }"><AppInput v-model="row.nuevo" type="number" step="any" min="0" class="w-32" :aria-label="`Nuevo stock de ${row.descripcion}`" /></template>
                    <template #cell-diferencia="{ row }">
                        <b class="num" :class="diferencia(row) > 0 ? 'text-success-text' : diferencia(row) < 0 ? 'text-danger-text' : ''">
                            {{ diferencia(row) > 0 ? '+' : '' }}{{ diferencia(row) }}
                        </b>
                    </template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton v-if="row.usa_vencimiento && !row.esNuevo" variant="secondary" size="sm" :icon="Plus" @click="agregarLoteNuevo(row.producto_id)">Lote nuevo</AppButton>
                            <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Quitar fila" @click="filas.splice(filas.indexOf(row), 1)" />
                        </span>
                    </template>
                </AppTable>
                <div class="mt-4 flex justify-end">
                    <AppButton type="submit" :disabled="!filas.length" :loading="formConteo.processing">Guardar ajuste físico</AppButton>
                </div>
            </form>
        </section>

        <section v-else-if="props.tab === 'excel'" class="card">
            <h3 class="card-title">Ajuste directo por Excel / CSV</h3>
            <div class="info-box">
                <b>Instrucciones de formato:</b> Sube un archivo .csv con solo dos columnas, sin encabezados (o con el encabezado en la fila 1).
                El sistema buscará coincidencias exactas del código de barras y dejará el <b>stock total</b> en la cantidad indicada.
                <pre class="info-pre">7751234567890, 50
7750987354321, 120
CÓDIGO_PERNO_1, 25.5</pre>
                <p class="mt-2">Para productos con vencimiento, las entradas usan la fecha de abajo (o el lote más próximo si existe).</p>
            </div>
            <form @submit.prevent="procesarAjusteExcel">
                <AppField label="Archivo .csv" class="max-w-md mb-3">
                    <input type="file" accept=".csv" required class="file-input" aria-label="Archivo CSV de ajustes" @change="excelForm.archivo = $event.target.files[0] ?? null">
                </AppField>
                <AppField label="Fecha de lote para entradas (opcional)" class="max-w-xs mb-4">
                    <AppInput v-model="excelForm.fecha_vencimiento" type="date" />
                </AppField>
                <AppButton type="submit" variant="danger" :loading="excelForm.processing">Procesar ajuste masivo</AppButton>
            </form>
        </section>

        <template v-else>
            <section v-if="props.ajusteVerId && props.detalle.length" class="card mb-4">
                <h3 class="card-title">Detalle del ajuste #{{ String(props.ajusteVerId).padStart(5, '0') }}</h3>
                <AppTable :columns="columnasDetalle" :rows="props.detalle" dense>
                    <template #cell-codigo="{ row }">{{ row.codigo_barras || '' }}</template>
                    <template #cell-anterior="{ row }"><span class="num">{{ row.stock_anterior }}</span></template>
                    <template #cell-nuevo="{ row }"><b class="num">{{ row.stock_nuevo }}</b></template>
                    <template #cell-diferencia="{ row }">
                        <b class="num" :class="Number(row.diferencia) < 0 ? 'text-danger-text' : 'text-success-text'">{{ Number(row.diferencia) > 0 ? '+' : '' }}{{ row.diferencia }}</b>
                    </template>
                </AppTable>
            </section>

            <section class="card">
                <h3 class="card-title">Historial de ajustes</h3>
                <p v-if="!props.historial.length" class="muted py-6 text-center">Sin ajustes registrados</p>
                <div v-for="a in props.historial" :key="a.id" class="hist-item">
                    <b>Ajuste #{{ a.folio || String(a.id).padStart(5, '0') }}</b>
                    <AppBadge tone="brand">{{ a.tipo }}</AppBadge>
                    <span class="muted text-xs">{{ new Date(a.created_at).toLocaleString('es-BO') }} · Cajero: {{ a.usuario }}</span>
                    <span class="muted text-xs">{{ a.motivo }} · {{ a.n_items }} prod.</span>
                    <AppButton as="link" :href="`/ajustes-inventario?tab=historial&id=${a.id}`" variant="secondary" size="sm" class="ml-auto">Ver detalle</AppButton>
                </div>
            </section>
        </template>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); }
.card-title { margin: 0 0 12px; font-size: 15px; font-weight: 700; }
.buscador { position: relative; max-width: 560px; margin-bottom: 14px; }
.resultados {
    position: absolute; left: 0; right: 0; top: 100%; z-index: 20; margin-top: 4px;
    max-height: 288px; overflow-y: auto; background: var(--surface);
    border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow-lg); padding: 6px;
}
.resultado {
    display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%;
    text-align: left; padding: 9px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--fg); font: inherit; font-size: 13px; cursor: pointer;
}
.resultado:hover { background: var(--surface-2); }
.resultado__info { display: flex; flex-direction: column; gap: 2px; }
.vacio { margin: 0; padding: 10px; color: var(--muted); font-size: 13px; }
.info-box { border: 1px solid var(--info); background: var(--info-soft); color: var(--info); border-radius: 12px; padding: 14px; font-size: 13px; margin-bottom: 16px; }
.info-pre { margin: 8px 0 0; font-size: 12px; white-space: pre-wrap; }
.file-input { width: 100%; font-size: 13px; color: var(--fg); }
.file-input::file-selector-button {
    margin-right: 10px; border: 1px solid var(--line-strong); border-radius: 9px;
    background: var(--surface); color: var(--fg); padding: 7px 10px; font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
.hist-item { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; border: 1px solid var(--line); border-radius: 12px; padding: 10px 12px; margin-bottom: 8px; font-size: 13.5px; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.error-text { color: var(--danger-text); font-size: 13px; font-weight: 700; }
</style>
