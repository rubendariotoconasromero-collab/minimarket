<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'conteo' },
    historial: { type: Array, default: () => [] },
    detalle: { type: Array, default: () => [] },
    ajusteVerId: { type: Number, default: 0 },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

// ---------- Conteo físico por lote ----------
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
let timerBusqueda = null;

const filas = ref([]); // {producto_id, descripcion, codigo, usa_vencimiento, loteId|null, fecha, actual, nuevo, esNuevo}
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
    // Si no tiene lotes, ofrecer fila de lote nuevo.
    if (!(p.lotes ?? []).length) {
        filas.value.push({
            producto_id: p.id, descripcion: p.descripcion, codigo: p.codigo_barras,
            usa_vencimiento: true, loteId: null, fecha: '', actual: 0, nuevo: 0, esNuevo: true,
        });
    }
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
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Ajustes de Inventario</h1>
                <p class="text-sm text-blue-100">Realiza conteos físicos o carga ajustes por Excel/CSV</p>
            </div>
            <Link href="/inventario?view=ajustes" class="ml-auto rounded-lg bg-white/15 border border-slate-700 px-3 py-2 text-sm font-bold hover:bg-white/25">Ajuste Masivo →</Link>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            <Link href="/ajustes-inventario?tab=conteo" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'conteo' ? 'bg-blue-600 text-white' : 'text-slate-300'">🔢 Conteo Físico</Link>
            <Link href="/ajustes-inventario?tab=excel" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'excel' ? 'bg-blue-600 text-white' : 'text-slate-300'">📊 Ajuste por Excel</Link>
            <Link href="/ajustes-inventario?tab=historial" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'historial' ? 'bg-blue-600 text-white' : 'text-slate-300'">📜 Historial de Ajustes</Link>
        </div>

        <div v-if="props.tab === 'conteo'" class="rounded-2xl border border-slate-700 bg-white/15 p-5">
            <h3 class="mb-3 font-semibold">Realizar Conteo Físico (por lote)</h3>
            <div class="relative mb-4 max-w-xl">
                <label :class="lblCls">Escanea o busca productos para agregarlos al conteo físico</label>
                <input v-model="buscar" type="text" placeholder="Buscar producto o escanear código…" :class="inputCls" autocomplete="off" @input="alEscribir" @focus="buscarProductos" @keydown.enter.prevent="async () => { await buscarProductos(); if (resultados[0]) agregarProducto(resultados[0]); }">
                <div v-if="mostrarResultados" class="absolute left-0 right-0 top-full z-20 mt-1 max-h-72 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                    <div v-for="p in resultados" :key="p.id" class="flex cursor-pointer items-center justify-between border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="agregarProducto(p)">
                        <span><b>{{ p.descripcion }}</b><br><span class="text-xs text-slate-400">{{ p.codigo_barras || '' }} · Stock {{ p.existencia }}</span></span>
                        <span v-if="p.usa_vencimiento" class="rounded bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-slate-900">por lotes</span>
                    </div>
                    <div v-if="!resultados.length" class="px-3 py-3 text-slate-400">Sin resultados</div>
                </div>
            </div>

            <form @submit.prevent="guardarConteo">
                <div class="mb-3 max-w-sm"><label :class="lblCls">Motivo</label><input v-model="formConteo.motivo" type="text" :class="inputCls"></div>
                <p v-if="formConteo.errors.items_json" class="mb-2 text-sm text-red-400">{{ formConteo.errors.items_json }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Producto</th><th class="px-3 py-2">Lote / Vence</th><th class="px-3 py-2">Stock Actual</th><th class="px-3 py-2">Nuevo Stock (contado)</th><th class="px-3 py-2">Diferencia</th><th class="px-3 py-2"></th></tr></thead>
                        <tbody>
                            <tr v-for="(f, i) in filas" :key="i" class="border-b border-slate-700">
                                <td class="px-3 py-2"><b>{{ f.descripcion }}</b><br><span class="text-xs text-slate-400">{{ f.codigo || '' }}</span></td>
                                <td class="px-3 py-2">
                                    <span v-if="!f.usa_vencimiento" class="text-slate-400">Sin vencimiento</span>
                                    <span v-else-if="f.esNuevo" class="inline-flex items-center gap-2">Nuevo lote <input v-model="f.fecha" type="date" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-1"></span>
                                    <span v-else>{{ f.fecha ? new Date(f.fecha + 'T00:00:00').toLocaleDateString('es-BO') : '—' }}</span>
                                </td>
                                <td class="px-3 py-2">{{ f.actual }}</td>
                                <td class="px-3 py-2"><input v-model="f.nuevo" type="number" step="any" min="0" class="w-32 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                <td class="px-3 py-2 font-bold" :class="diferencia(f) > 0 ? 'text-emerald-400' : diferencia(f) < 0 ? 'text-red-400' : ''">{{ diferencia(f) > 0 ? '+' : '' }}{{ diferencia(f) }}</td>
                                <td class="px-3 py-2">
                                    <button v-if="f.usa_vencimiento && !f.esNuevo" type="button" class="mr-1 rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="agregarLoteNuevo(f.producto_id)">+ Lote nuevo</button>
                                    <button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="filas.splice(i, 1)">✕</button>
                                </td>
                            </tr>
                            <tr v-if="!filas.length"><td colspan="6" class="px-3 py-6 text-center text-slate-400">Busca productos para agregarlos al conteo físico.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex justify-end">
                    <button type="submit" :disabled="formConteo.processing || !filas.length" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar Ajuste Físico</button>
                </div>
            </form>
        </div>

        <div v-else-if="props.tab === 'excel'" class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
            <h3 class="mb-3 font-semibold">Ajuste Directo por Excel / CSV</h3>
            <div class="mb-4 rounded-xl border border-blue-500 bg-blue-500/10 p-4 text-sm text-blue-200">
                <b>Instrucciones de formato:</b> Sube un archivo .csv con solo dos columnas, sin encabezados (o con el encabezado en la fila 1).
                El sistema buscará coincidencias exactas del código de barras y dejará el **stock total** en la cantidad indicada.
                <pre class="mt-2">7751234567890, 50
7750987354321, 120
CÓDIGO_PERNO_1, 25.5</pre>
                <p class="mt-2">Para productos con vencimiento, las entradas usan la fecha de abajo (o el lote más próximo si existe).</p>
            </div>
            <form @submit.prevent="procesarAjusteExcel">
                <div class="mb-3 max-w-md"><label :class="lblCls">Archivo .csv</label><input type="file" accept=".csv" required :class="inputCls" @change="excelForm.archivo = $event.target.files[0] ?? null"></div>
                <div class="mb-4 max-w-xs"><label :class="lblCls">Fecha de lote para entradas (opcional)</label><input v-model="excelForm.fecha_vencimiento" type="date" :class="inputCls"></div>
                <button type="submit" class="rounded-xl bg-orange-600 px-5 py-2.5 font-bold text-white">Procesar Ajuste Masivo</button>
            </form>
        </div>

        <div v-else>
            <div v-if="props.ajusteVerId && props.detalle.length" class="mb-4 rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <h3 class="mb-3 font-semibold">Detalle del Ajuste #{{ String(props.ajusteVerId).padStart(5, '0') }}</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Producto</th><th class="px-3 py-2">Código</th><th class="px-3 py-2">Anterior</th><th class="px-3 py-2">Nuevo</th><th class="px-3 py-2">Diferencia</th></tr></thead>
                        <tbody>
                            <tr v-for="it in props.detalle" :key="it.id" class="border-b border-slate-700">
                                <td class="px-3 py-2 font-semibold">{{ it.descripcion }}</td>
                                <td class="px-3 py-2">{{ it.codigo_barras || '' }}</td>
                                <td class="px-3 py-2">{{ it.stock_anterior }}</td>
                                <td class="px-3 py-2 font-bold">{{ it.stock_nuevo }}</td>
                                <td class="px-3 py-2 font-bold" :class="Number(it.diferencia) < 0 ? 'text-red-400' : 'text-emerald-400'">{{ Number(it.diferencia) > 0 ? '+' : '' }}{{ it.diferencia }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <h3 class="mb-3 font-semibold">Historial de Ajustes</h3>
                <div v-if="!props.historial.length" class="py-6 text-center text-slate-400">Sin ajustes registrados</div>
                <div v-for="a in props.historial" :key="a.id" class="mb-2 flex flex-wrap items-center gap-2 rounded-xl border border-slate-700 p-3">
                    <b>Ajuste #{{ a.folio || String(a.id).padStart(5, '0') }}</b>
                    <span class="rounded bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">{{ a.tipo }}</span>
                    <span class="text-xs text-slate-400">{{ new Date(a.created_at).toLocaleString('es-BO') }} | Cajero: {{ a.usuario }}</span>
                    <span class="flex-1"></span>
                    <span class="text-xs text-slate-400">{{ a.motivo }} · {{ a.n_items }} Prod.</span>
                    <Link :href="`/ajustes-inventario?tab=historial&id=${a.id}`" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold">Ver detalle</Link>
                </div>
            </div>
        </div>
    </div>
</template>
