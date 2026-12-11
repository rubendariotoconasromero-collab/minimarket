<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { buscarProductos, money } from '../../lib/api';

const props = defineProps({
    vencidos: { type: Array, required: true },
    excedenteDisponible: { type: Number, default: 0 },
    excedenteTotal: { type: Number, default: 0 },
    excedenteUsado: { type: Number, default: 0 },
    historial: { type: Array, required: true },
    filtros: { type: Object, required: true },
    cajeros: { type: Array, default: () => [] },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fCajero = ref(props.filtros.cajero_id ?? 0);
function filtrar() {
    router.get('/bajas', { desde: fDesde.value, hasta: fHasta.value, cajero_id: fCajero.value }, { preserveState: true });
}

// Baja de lote vencido (por fila)
const cantVencido = ref({});
function darBajaVencido(lote) {
    const cant = parseFloat(cantVencido.value[lote.id]) || 0;
    if (cant <= 0) return;
    if (!confirm('¿Dar de baja el producto vencido?')) return;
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
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Bajas</h1>
                <p class="text-sm text-blue-100">Productos vencidos y bajas comerciales contra excedente de caja</p>
            </div>
            <button type="button" class="ml-auto rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold hover:bg-orange-500" @click="mostrarModalBaja = true">+ Nueva Baja</button>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-2xl border border-slate-700 bg-white/15 p-5">
                <h3 class="mb-3 font-semibold">Productos Vencidos Activos <span class="rounded-full bg-red-600 px-2 py-0.5 text-xs font-bold text-white">{{ props.vencidos.length }}</span></h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Vencimiento</th><th class="px-2 py-2">Stock Lote</th><th class="px-2 py-2">Cant. Baja</th><th class="px-2 py-2">Acción</th></tr></thead>
                        <tbody>
                            <tr v-for="v in props.vencidos" :key="v.id" class="border-b border-slate-700">
                                <td class="px-2 py-2"><b>{{ v.descripcion }}</b><br><span class="text-xs text-slate-400">{{ v.codigo_barras || '' }}</span></td>
                                <td class="px-2 py-2 font-bold text-red-400">{{ new Date(v.fecha_vencimiento + 'T00:00:00').toLocaleDateString('es-BO') }}</td>
                                <td class="px-2 py-2">{{ v.cantidad }}</td>
                                <td class="px-2 py-2"><input v-model="cantVencido[v.id]" type="number" step="any" min="0" :max="v.cantidad" class="w-24 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5" :placeholder="v.cantidad"></td>
                                <td class="px-2 py-2"><button type="button" class="rounded-lg bg-orange-600 px-2 py-1 text-xs font-bold text-white" @click="darBajaVencido(v)">Dar Baja</button></td>
                            </tr>
                            <tr v-if="!props.vencidos.length"><td colspan="5" class="px-2 py-8 text-center text-slate-400">No hay productos vencidos en inventario ✔</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <h3 class="mb-1 font-semibold">Excedente Total Acumulado (Cierres)</h3>
                <p class="text-sm text-slate-400">Dinero disponible de sobrantes de caja para respaldar bajas comerciales.</p>
                <div class="my-2 text-3xl font-extrabold text-emerald-400">{{ money(props.excedenteDisponible) }}</div>
                <p class="text-xs text-slate-400">Excedente acumulado: {{ money(props.excedenteTotal) }} · Ya usado en bajas: {{ money(props.excedenteUsado) }}</p>
                <hr class="my-3 border-slate-700">

                <div class="relative mb-3">
                    <label :class="lblCls">Buscar Producto (baja comercial)</label>
                    <input v-model="buscar" type="text" placeholder="Buscar producto…" :class="inputCls" autocomplete="off" @input="onEscribir">
                    <div v-if="mostrarResultados" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-60 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                        <div v-for="p in resultados" :key="p.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="seleccionar(p)">
                            <b>{{ p.descripcion }}</b> <span class="text-xs text-slate-400">{{ p.codigo_barras || '' }} · Stock {{ p.existencia }}</span>
                        </div>
                        <div v-if="!resultados.length" class="px-3 py-3 text-slate-400">Sin resultados</div>
                    </div>
                </div>
                <p class="mb-2 text-sm">Seleccione un producto del buscador<span v-if="seleccionado">: <b>{{ seleccionado.descripcion }}</b></span></p>

                <form @submit.prevent="formComercial.post('/bajas', { preserveScroll: true })">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label :class="lblCls">Costo / Venta</label>
                            <p class="text-sm">{{ seleccionado ? `Costo ${money(seleccionado.precio_costo)} · Venta ${money(seleccionado.precio_venta)}` : '—' }}</p>
                        </div>
                        <div><label :class="lblCls">Stock</label><p class="text-sm">{{ seleccionado ? seleccionado.existencia : '—' }}</p></div>
                        <div><label :class="lblCls">Cantidad a retirar</label><input v-model="formComercial.cantidad" type="number" step="any" min="0" required :class="inputCls"></div>
                        <div><label :class="lblCls">Deducir excedente según</label>
                            <div class="flex gap-4 pt-2 text-sm">
                                <label><input v-model="formComercial.basado_en" type="radio" value="costo" class="accent-blue-500"> Al Costo</label>
                                <label><input v-model="formComercial.basado_en" type="radio" value="venta" class="accent-blue-500"> Al P. Venta</label>
                            </div></div>
                    </div>
                    <div v-if="excedenteInsuficiente" class="mt-3 rounded-xl border border-red-500 bg-red-500/10 p-3 text-sm font-semibold text-red-400">¡Excedente insuficiente para esta operación! (disp. {{ money(props.excedenteDisponible) }})</div>
                    <div class="mt-3"><label :class="lblCls">Motivo</label><input v-model="formComercial.motivo" type="text" placeholder="Motivo de la baja comercial" :class="inputCls"></div>
                    <button type="submit" :disabled="formComercial.processing || !seleccionado || excedenteInsuficiente || sinStockSuficiente" class="mt-3 w-full rounded-xl bg-orange-600 py-2.5 font-bold text-white disabled:opacity-50">
                        Confirmar Baja Comercial · {{ money(montoComercial) }}
                    </button>
                </form>
            </div>
        </div>

        <div class="mt-5 rounded-2xl border border-slate-700 bg-slate-800 p-5">
            <h3 class="mb-3 font-semibold">Historial de Bajas</h3>
            <form class="mb-3 flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
                <input v-model="fDesde" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                <input v-model="fHasta" type="date" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                <select v-model="fCajero" class="w-auto rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                    <option :value="0">Todos los cajeros</option>
                    <option v-for="u in props.cajeros" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </select>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Filtrar</button>
            </form>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Fecha</th><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Motivo</th><th class="px-2 py-2">Cant</th><th class="px-2 py-2">Exc. Usado</th><th class="px-2 py-2">Cajero</th></tr></thead>
                    <tbody>
                        <tr v-for="b in props.historial" :key="b.id" class="border-b border-slate-700">
                            <td class="px-2 py-2">{{ new Date(b.created_at).toLocaleString('es-BO') }}</td>
                            <td class="px-2 py-2 font-semibold">{{ b.descripcion }}</td>
                            <td class="px-2 py-2">{{ b.motivo || '—' }}</td>
                            <td class="px-2 py-2">{{ b.cantidad }}</td>
                            <td class="px-2 py-2">{{ Number(b.monto_excedente_usado) > 0 ? money(b.monto_excedente_usado) : '—' }}</td>
                            <td class="px-2 py-2">{{ b.usuario || '' }}</td>
                        </tr>
                        <tr v-if="!props.historial.length"><td colspan="6" class="px-2 py-8 text-center text-slate-400">No hay registros de bajas.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="mostrarModalBaja" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarModalBaja = false">
            <div class="mt-16 w-full max-w-md rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">Registrar Nueva Baja</h3>
                <form @submit.prevent="formModal.post('/bajas', { preserveScroll: true, onSuccess: () => { mostrarModalBaja = false; } })">
                    <div class="relative mb-3">
                        <label :class="lblCls">Buscar Producto</label>
                        <input v-model="buscarModal" type="text" placeholder="Buscar producto…" :class="inputCls" autocomplete="off" @input="onEscribirModal">
                        <div v-if="resultadosModal.length" class="absolute left-0 right-0 top-full z-30 mt-1 max-h-56 overflow-auto rounded-xl border border-slate-600 bg-slate-900 shadow-2xl">
                            <div v-for="p in resultadosModal" :key="p.id" class="cursor-pointer border-b border-slate-700 px-3 py-2 hover:bg-blue-500/10" @click="seleccionarModal(p)">
                                <b>{{ p.descripcion }}</b> <span class="text-xs text-slate-400">Stock {{ p.existencia }}</span>
                            </div>
                        </div>
                    </div>
                    <p class="mb-3 text-sm">Producto a dar de baja: <b>{{ selModal?.descripcion ?? '—' }}</b><br><span class="text-slate-400">Stock actual: {{ selModal?.existencia ?? '—' }} · Costo: {{ selModal ? money(selModal.precio_costo) : '—' }}</span></p>
                    <div class="mb-3"><label :class="lblCls">Cantidad</label><input v-model="formModal.cantidad" type="number" step="any" min="0" required :class="inputCls"><p v-if="formModal.errors.cantidad" class="mt-1 text-sm text-red-400">{{ formModal.errors.cantidad }}</p></div>
                    <div class="mb-3"><label :class="lblCls">Motivo</label><input v-model="formModal.motivo" type="text" required placeholder="Motivo de la baja" :class="inputCls"></div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarModalBaja = false">Cancelar</button>
                        <button type="submit" :disabled="formModal.processing || !selModal" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50">Confirmar Baja</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
