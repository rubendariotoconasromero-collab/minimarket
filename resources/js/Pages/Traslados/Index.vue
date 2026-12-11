<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { apiGet, buscarProductos } from '../../lib/api';

const props = defineProps({
    tab: { type: String, default: 'nuevo' },
    historial: { type: Array, required: true },
    destinos: { type: Array, default: () => [] },
    sucursalActualId: { type: Number, required: true },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const fmtCant = (n) => String(Number(n || 0));

// Nuevo traslado
const form = useForm({
    sucursal_destino_id: '', enviar_ahora: true, auto_recibir: false, comentarios: '', items_json: '[]',
});
const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
const items = ref([]);
let timer = null;

async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }
function agregar(p) {
    const ex = items.value.find((i) => i.producto_id === p.id);
    if (ex) ex.cantidad += 1;
    else items.value.push({ producto_id: p.id, descripcion: p.descripcion, codigo_barras: p.codigo_barras, existencia: p.existencia, cantidad: 1 });
    mostrarResultados.value = false;
    buscar.value = '';
}
function cambiarCant(idx, delta) {
    const it = items.value[idx];
    it.cantidad = Math.max(0, Math.round(((Number(it.cantidad) + delta) + Number.EPSILON) * 1000) / 1000);
    if (it.cantidad <= 0) items.value.splice(idx, 1);
}
const totalUnidades = computed(() => items.value.reduce((s, i) => s + Number(i.cantidad || 0), 0));
function guardar() {
    form.items_json = JSON.stringify(items.value.map((i) => ({ producto_id: i.producto_id, cantidad: i.cantidad })));
    form.post('/traslados', { preserveScroll: true });
}

// Detalle / recepción
const mostrarDetalle = ref(false);
const detalle = ref(null);
const mostrarRecepcion = ref(false);
const recForm = useForm({});
const recItems = ref([]);

async function verDetalle(id) {
    mostrarDetalle.value = true;
    try { detalle.value = await apiGet(`/api/traslados/${id}`); } catch (_) { detalle.value = null; }
}
async function abrirRecepcion(id) {
    try {
        const t = await apiGet(`/api/traslados/${id}`);
        recItems.value = t.items || [];
        const data = { _id: t.id };
        recItems.value.forEach((i) => { data['rec_' + i.id] = i.cantidad_enviada; data['fecha_' + i.id] = ''; });
        Object.assign(recForm, data);
        mostrarRecepcion.value = true;
    } catch (_) {}
}
function confirmarRecepcion() {
    recForm.post(`/traslados/${recForm._id}/recibir`, { preserveScroll: true, onSuccess: () => { mostrarRecepcion.value = false; } });
}
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Traslados</h1>
            <p class="text-sm text-blue-100">Movimientos de stock entre sucursales (lotes con su vencimiento)</p>
        </div>

        <div class="mb-4 flex gap-2">
            <Link href="/traslados?tab=nuevo" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'nuevo' ? 'bg-blue-600 text-white' : 'text-slate-300'">+ Nuevo Traslado</Link>
            <Link href="/traslados?tab=historial" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'historial' ? 'bg-blue-600 text-white' : 'text-slate-300'">Historial</Link>
        </div>

        <template v-if="props.tab === 'nuevo'">
            <form @submit.prevent="guardar" class="rounded-2xl border border-slate-700 bg-white/15 p-5">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label :class="lblCls">Sucursal Origen</label><input type="text" :value="props.destinos.length ? 'Esta sucursal' : 'Esta sucursal'" disabled :class="inputCls"></div>
                    <div><label :class="lblCls">Sucursal Destino</label>
                        <select v-model="form.sucursal_destino_id" required :class="inputCls">
                            <option value="">Seleccionar Sucursal…</option>
                            <option v-for="d in props.destinos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
                        </select>
                        <p v-if="form.errors.sucursal_destino_id" class="mt-1 text-sm text-red-400">{{ form.errors.sucursal_destino_id }}</p>
                    </div>
                </div>

                <label class="mt-3 flex items-center justify-between gap-4 border-b border-slate-700 py-2.5">
                    <span><b>Enviar inmediatamente</b><br><span class="text-sm text-slate-400">Deduce stock del origen al guardar (FEFO por lotes)</span></span>
                    <input v-model="form.enviar_ahora" type="checkbox" class="h-5 w-5 accent-emerald-500">
                </label>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5">
                    <span><b>Traslado Directo (Auto-recibir)</b><br><span class="text-sm text-slate-400">Aumenta stock en destino automáticamente, conservando lotes</span></span>
                    <input v-model="form.auto_recibir" type="checkbox" class="h-5 w-5 accent-emerald-500">
                </label>

                <div class="relative mt-4 max-w-xl">
                    <label :class="lblCls">Agregar Productos</label>
                    <input v-model="buscar" type="text" placeholder="Buscar producto…" :class="inputCls" autocomplete="off" @input="onEscribir">
                    <div v-if="mostrarResultados" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-64 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                        <div v-for="p in resultados" :key="p.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="agregar(p)">
                            <b>{{ p.descripcion }}</b> <span class="text-xs text-slate-400">{{ p.codigo_barras || '' }} · Stock origen: {{ p.existencia }}</span>
                        </div>
                        <div v-if="!resultados.length" class="px-3 py-3 text-slate-400">Sin resultados</div>
                    </div>
                </div>

                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Cantidad</th><th class="px-2 py-2"></th></tr></thead>
                        <tbody>
                            <tr v-for="(it, i) in items" :key="i" class="border-b border-slate-700">
                                <td class="px-2 py-2"><b>{{ it.descripcion }}</b><br><span class="text-xs text-slate-400">{{ it.codigo_barras || '' }} · Stock origen: {{ it.existencia ?? 0 }}</span></td>
                                <td class="px-2 py-2 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1">
                                        <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 font-bold" @click="cambiarCant(i, -1)">−</button>
                                        <input v-model="it.cantidad" type="number" step="any" min="0" class="w-20 rounded-lg border border-slate-600 bg-slate-900 px-1 py-1 text-center">
                                        <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 font-bold" @click="cambiarCant(i, 1)">+</button>
                                    </span>
                                </td>
                                <td class="px-2 py-2"><button type="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="items.splice(i, 1)">✕</button></td>
                            </tr>
                            <tr v-if="!items.length"><td colspan="3" class="px-2 py-6 text-center text-slate-400">No has agregado productos al traslado</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-sm text-slate-400">Total: <b class="text-slate-100">{{ totalUnidades }} unidades</b></p>
                <p v-if="form.errors.items_json" class="mt-1 text-sm text-red-400">{{ form.errors.items_json }}</p>

                <div class="mt-3"><label :class="lblCls">Comentarios / Observaciones</label><input v-model="form.comentarios" type="text" placeholder="Sin comentarios" :class="inputCls"></div>
                <button type="submit" :disabled="form.processing || !items.length" class="mt-4 rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-50">GUARDAR TRASLADO</button>
            </form>
        </template>

        <template v-else>
            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
                <div class="flex items-center gap-2 p-4 pb-0">
                    <h3 class="font-semibold">Historial</h3><span class="flex-1"></span>
                    <Link href="/traslados?tab=nuevo" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">+ Nuevo Traslado</Link>
                </div>
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Folio / Fecha</th><th class="px-3 py-2">Ruta</th><th class="px-3 py-2">Comentarios</th><th class="px-3 py-2">Env./Rec.</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Responsable</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="t in props.historial" :key="t.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2"><b>{{ t.folio || ('TR-' + t.id) }}</b><br><span class="text-xs text-slate-400">{{ new Date(t.created_at).toLocaleString('es-BO') }}</span></td>
                            <td class="px-3 py-2">{{ t.origen }} → {{ t.destino }}</td>
                            <td class="px-3 py-2">{{ t.comentarios || 'Sin comentarios' }}</td>
                            <td class="px-3 py-2">{{ fmtCant(t.cant_env) }} / {{ fmtCant(t.cant_rec) }}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="t.estado === 'recibido' ? 'bg-emerald-600' : t.estado === 'enviado' ? 'bg-amber-500 text-slate-900' : 'bg-slate-500'">{{ t.estado }}</span></td>
                            <td class="px-3 py-2">{{ t.usuario }}</td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="verDetalle(t.id)">Detalle</button>
                                <button v-if="t.estado === 'enviado' && Number(t.sucursal_destino_id) === Number(props.sucursalActualId)" type="button" class="ml-1 rounded-lg bg-emerald-600 px-2 py-1 text-xs font-bold text-white" @click="abrirRecepcion(t.id)">Verificar Recepción</button>
                                <Link v-if="t.estado === 'enviado'" :href="`/traslados/${t.id}/cancelar`" method="post" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Cancelar este traslado?') || $event.preventDefault()">✕</Link>
                            </td>
                        </tr>
                        <tr v-if="!props.historial.length"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Sin traslados</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <div v-if="mostrarDetalle" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarDetalle = false">
            <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-2 text-lg font-semibold">Detalle de Traslado {{ detalle?.folio || '' }}</h3>
                <template v-if="detalle">
                    <p class="mb-3 text-sm text-slate-300"><b>Estado:</b> {{ detalle.estado }} · <b>Fecha:</b> {{ detalle.created_at }}</p>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Cantidad Enviada</th><th class="px-2 py-2">Recibida</th><th class="px-2 py-2">Pérdida</th></tr></thead>
                        <tbody>
                            <tr v-for="i in detalle.items" :key="i.id" class="border-b border-slate-700">
                                <td class="px-2 py-2">{{ i.descripcion }}</td><td class="px-2 py-2">{{ i.cantidad_enviada }}</td>
                                <td class="px-2 py-2">{{ i.cantidad_recibida ?? '—' }}</td>
                                <td class="px-2 py-2" :class="i.cantidad_recibida !== null && Number(i.cantidad_recibida) < Number(i.cantidad_enviada) ? 'font-bold text-red-400' : ''">{{ i.cantidad_recibida !== null ? (Number(i.cantidad_enviada) - Number(i.cantidad_recibida)) : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </template>
                <p v-else class="py-6 text-center text-slate-400">Cargando…</p>
                <div class="mt-4 flex justify-end"><button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarDetalle = false">Cerrar</button></div>
            </div>
        </div>

        <div v-if="mostrarRecepcion" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarRecepcion = false">
            <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-1 text-lg font-semibold">Verificar Recepción</h3>
                <p class="mb-3 text-sm text-slate-400">Instrucciones: Revisa físicamente los productos recibidos e ingresa la cantidad real. La diferencia se registra como pérdida. Los lotes conservan su vencimiento.</p>
                <form @submit.prevent="confirmarRecepcion">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Enviado</th><th class="px-2 py-2">Recibido (real)</th></tr></thead>
                        <tbody>
                            <tr v-for="i in recItems" :key="i.id" class="border-b border-slate-700">
                                <td class="px-2 py-2 font-semibold">{{ i.descripcion }}</td>
                                <td class="px-2 py-2">{{ i.cantidad_enviada }}</td>
                                <td class="px-2 py-2"><input v-model="recForm['rec_' + i.id]" type="number" step="any" min="0" class="w-36 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarRecepcion = false">Cancelar</button>
                        <button type="submit" :disabled="recForm.processing" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">CONFIRMAR RECEPCIÓN</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
