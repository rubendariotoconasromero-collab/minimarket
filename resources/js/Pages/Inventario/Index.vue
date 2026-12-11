<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    existencias: { type: Object, required: true },
    lotesPorProducto: { type: Object, default: () => ({}) },
    valorTotalCosto: { type: Number, default: 0 },
    totalProductos: { type: Number, default: 0 },
    stockBajo: { type: Number, default: 0 },
    view: { type: String, default: 'principal' },
    filtros: { type: Object, required: true },
    departamentos: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    productosSelect: { type: Array, default: () => [] },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtCant = (n) => String(Number(n || 0));

const fQ = ref(props.filtros.q ?? '');
const fDepto = ref(props.filtros.departamento_id ?? 0);
const fProv = ref(props.filtros.proveedor_id ?? 0);
const fLimit = ref(props.filtros.limit ?? 10);

function aplicarFiltros() {
    router.get('/inventario', {
        view: props.view, filter: props.filtros.filter ?? '',
        q: fQ.value, departamento_id: fDepto.value, proveedor_id: fProv.value, limit: fLimit.value,
    }, { preserveState: true, replace: true });
}
function pageUrl(n) {
    const params = new URLSearchParams({
        view: props.view, filter: props.filtros.filter ?? '', q: props.filtros.q ?? '',
        departamento_id: props.filtros.departamento_id ?? 0, proveedor_id: props.filtros.proveedor_id ?? 0,
        limit: props.filtros.limit ?? 10, page: n,
    });
    return '/inventario?' + params.toString();
}

function estadoDe(p) {
    if (!p.usa_inventario) return ['Sin control', 'bg-slate-500'];
    const stock = Number(p.stock ?? 0);
    if (stock <= 0) return ['Agotado', 'bg-red-600'];
    if (stock <= Number(p.minimo ?? 0)) return ['Bajo', 'bg-red-600'];
    return ['Disponible', 'bg-emerald-600'];
}
function lotesDe(id) { return props.lotesPorProducto[id] ?? []; }

// ---------- Modal movimiento ----------
const mostrandoMovimiento = ref(false);
const movForm = useForm({ producto_id: '', tipo: 'entrada', cantidad: 1, fecha_vencimiento: '', motivo: '' });
const productoMov = computed(() => props.productosSelect.find((p) => p.id === Number(movForm.producto_id)));

function abrirMovimiento(producto) {
    movForm.clearErrors();
    movForm.producto_id = producto?.id ?? '';
    movForm.tipo = 'entrada';
    movForm.cantidad = 1;
    movForm.fecha_vencimiento = '';
    movForm.motivo = '';
    mostrandoMovimiento.value = true;
}
function guardarMovimiento() {
    movForm.post('/inventario/movimientos', { preserveScroll: true, onSuccess: () => { mostrandoMovimiento.value = false; } });
}

// ---------- Ajuste masivo ----------
const ajusteForm = useForm({ cantidades: {}, fecha_vencimiento: '' });
function inicializarCantidades() {
    const c = {};
    (props.existencias.data ?? []).forEach((p) => { c[p.id] = p.stock; });
    ajusteForm.cantidades = c;
}
watch(() => props.existencias, inicializarCantidades, { immediate: true });
function dejarEnCero() {
    Object.keys(ajusteForm.cantidades).forEach((k) => { ajusteForm.cantidades[k] = 0; });
}
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Inventario</h1>
                <p class="text-sm text-blue-100">Valor Total Costo <b>{{ money(props.valorTotalCosto) }}</b> · {{ props.totalProductos }} productos · {{ props.stockBajo }} bajo mínimo</p>
            </div>
            <div class="ml-auto flex flex-wrap gap-2">
                <Link href="/inventario?filter=low_stock" class="rounded-lg bg-white/15 border border-slate-700 px-3 py-2 text-sm font-bold hover:bg-white/25">Ver Bajos</Link>
                <button type="button" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-bold hover:brightness-110" @click="abrirMovimiento()">+ Agregar Inventario</button>
                <Link href="/ajustes-inventario" class="rounded-lg bg-white/15 border border-slate-700 px-3 py-2 text-sm font-bold hover:bg-white/25">Gestionar Ajustes</Link>
                <Link href="/inventario/historial" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25">Historial</Link>
                <a href="/inventario/exportar" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25">⬇ Excel</a>
            </div>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            <Link href="/inventario" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.view === 'principal' ? 'bg-blue-600 text-white' : 'text-slate-300'">📋 Existencias</Link>
            <Link href="/inventario?view=ajustes" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.view === 'ajustes' ? 'bg-blue-600 text-white' : 'text-slate-300'">🔢 Ajuste Masivo</Link>
            <Link href="/inventario/historial" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold text-slate-300">📜 Historial</Link>
            <span v-if="props.filtros.filter" class="self-center rounded bg-amber-500 px-2 py-1 text-xs font-bold text-slate-900">Filtro: {{ props.filtros.filter }}</span>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="aplicarFiltros">
            <input v-model="fQ" type="text" placeholder="Buscar código o producto…" class="min-w-[200px] flex-1 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500">
            <select v-model="fDepto" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option :value="0">Todos los Deptos.</option>
                <option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
            </select>
            <select v-model="fProv" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option :value="0">Todos los Provs.</option>
                <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
            </select>
            <select v-model="fLimit" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </select>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Buscar</button>
        </form>

        <form v-if="props.view === 'ajustes'" @submit.prevent="ajusteForm.post('/inventario/ajuste-masivo', { preserveScroll: true })">
            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <h3 class="font-semibold">Ajuste Masivo de Productos</h3>
                    <span class="flex-1"></span>
                    <input v-model="ajusteForm.fecha_vencimiento" type="date" class="w-44 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5 text-sm" title="Fecha de lote para entradas sin lote previo">
                    <button type="button" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="dejarEnCero">Dejar en 0</button>
                    <button type="submit" class="rounded-lg bg-orange-600 px-3 py-1.5 text-xs font-bold text-white">Procesar Ajuste</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Código</th><th class="px-3 py-2">Descripción</th><th class="px-3 py-2">Stock Actual</th><th class="px-3 py-2">Nuevo Stock</th></tr></thead>
                        <tbody>
                            <tr v-for="p in props.existencias.data" :key="p.id" class="border-b border-slate-700">
                                <td class="px-3 py-2">{{ p.codigo_barras || '—' }}</td>
                                <td class="px-3 py-2 font-semibold">{{ p.descripcion }}</td>
                                <td class="px-3 py-2">{{ fmtCant(p.stock) }}</td>
                                <td class="px-3 py-2"><input v-model="ajusteForm.cantidades[p.id]" type="number" step="any" min="0" class="w-32 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-xs text-slate-400">Edita el nuevo stock total (se ajusta FEFO por lotes si el producto vence). Los sin cambio se ignoran.</p>
            </div>
        </form>

        <div v-else class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase tracking-wide text-slate-400">
                        <th class="px-3 py-2">Código</th><th class="px-3 py-2">Descripción</th><th class="px-3 py-2">Stock</th>
                        <th class="px-3 py-2">Próx. Vence</th><th class="px-3 py-2">Mínimo</th><th class="px-3 py-2">Máximo</th>
                        <th class="px-3 py-2">Estado</th><th class="px-3 py-2">P. Costo</th><th class="px-3 py-2">Valor Total</th><th class="px-3 py-2">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="p in props.existencias.data" :key="p.id">
                        <tr class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2">{{ p.codigo_barras || '—' }}</td>
                            <td class="px-3 py-2 font-semibold">
                                {{ p.descripcion }}
                                <span v-if="p.tipo_venta === 'granel'" class="rounded bg-cyan-600 px-1.5 py-0.5 text-[10px] font-bold text-white">kg</span>
                                <span v-if="p.tipo_venta === 'paquete'" class="rounded bg-blue-600 px-1.5 py-0.5 text-[10px] font-bold text-white">Paquete</span>
                            </td>
                            <td class="px-3 py-2 font-bold">{{ fmtCant(p.stock) }}</td>
                            <td class="px-3 py-2" :class="{ 'font-bold text-red-400': p.proximo_vencimiento && p.proximo_vencimiento < new Date().toISOString().slice(0,10) }">
                                {{ p.proximo_vencimiento ? new Date(p.proximo_vencimiento + 'T00:00:00').toLocaleDateString('es-BO') : '—' }}
                            </td>
                            <td class="px-3 py-2">{{ fmtCant(p.minimo) }}</td>
                            <td class="px-3 py-2">{{ fmtCant(p.maximo) }}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="estadoDe(p)[1]">{{ estadoDe(p)[0] }}</span></td>
                            <td class="px-3 py-2">{{ money(p.precio_costo) }}</td>
                            <td class="px-3 py-2 font-bold">{{ money(Number(p.stock ?? 0) * Number(p.precio_costo ?? 0)) }}</td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="abrirMovimiento(p)">Ajustar Stock</button>
                                <Link :href="`/inventario/historial?producto_id=${p.id}`" class="ml-1 rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold">Ver Historial</Link>
                            </td>
                        </tr>
                        <tr v-if="lotesDe(p.id).length" class="border-b border-slate-700 bg-slate-900/40">
                            <td colspan="10" class="px-6 py-2 text-xs text-slate-300">
                                <b>Lotes:</b>
                                <span v-for="l in lotesDe(p.id)" :key="l.id" class="mr-3 inline-block rounded bg-slate-800 px-2 py-0.5">
                                    {{ new Date(l.fecha_vencimiento + 'T00:00:00').toLocaleDateString('es-BO') }}: {{ fmtCant(l.cantidad) }}
                                </span>
                            </td>
                        </tr>
                    </template>
                    <tr v-if="!props.existencias.data?.length"><td colspan="10" class="px-3 py-8 text-center text-slate-400">Sin productos para el filtro</td></tr>
                </tbody>
            </table>
            <div class="flex items-center justify-end gap-2 px-4 py-3 text-sm text-slate-400">
                <span>Total {{ props.existencias.total }} · Página {{ props.existencias.current_page }} de {{ props.existencias.last_page }}</span>
                <Link v-if="props.existencias.prev_page_url" :href="pageUrl(props.existencias.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">«</Link>
                <Link v-if="props.existencias.next_page_url" :href="pageUrl(props.existencias.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">»</Link>
            </div>
        </div>

        <div v-if="mostrandoMovimiento" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrandoMovimiento = false">
            <div class="mt-16 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-4 text-lg font-semibold">Gestionar Movimientos — Ajustar Stock</h3>
                <form @submit.prevent="guardarMovimiento">
                    <div class="mb-3"><label :class="lblCls">Producto</label>
                        <select v-model="movForm.producto_id" required :class="inputCls">
                            <option value="">— Seleccionar —</option>
                            <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
                        </select>
                        <p v-if="movForm.errors.producto_id" class="mt-1 text-sm text-red-400">{{ movForm.errors.producto_id }}</p>
                    </div>
                    <div class="mb-3"><label :class="lblCls">Operación</label>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2 text-sm"><input v-model="movForm.tipo" type="radio" value="entrada" class="accent-emerald-500"> Entrada (+)</label>
                            <label class="flex items-center gap-2 text-sm"><input v-model="movForm.tipo" type="radio" value="salida" class="accent-red-500"> Salida (−)</label>
                        </div></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">Cantidad</label><input v-model="movForm.cantidad" type="number" step="any" min="0" required :class="inputCls"><p v-if="movForm.errors.cantidad" class="mt-1 text-sm text-red-400">{{ movForm.errors.cantidad }}</p></div>
                        <div><label :class="lblCls">Fecha Vencimiento (lote)</label><input v-model="movForm.fecha_vencimiento" type="date" :class="inputCls">
                            <p v-if="productoMov?.usa_vencimiento && movForm.tipo === 'entrada'" class="mt-1 text-xs text-amber-400">Obligatoria: este producto controla vencimiento por lotes.</p>
                            <p v-if="movForm.errors.fecha_vencimiento" class="mt-1 text-sm text-red-400">{{ movForm.errors.fecha_vencimiento }}</p></div>
                    </div>
                    <div class="mt-3"><label :class="lblCls">Motivo del Ajuste</label><input v-model="movForm.motivo" type="text" :class="inputCls" placeholder="Motivo"></div>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrandoMovimiento = false">Cancelar</button>
                        <button type="submit" :disabled="movForm.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">PROCESAR AJUSTE</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
