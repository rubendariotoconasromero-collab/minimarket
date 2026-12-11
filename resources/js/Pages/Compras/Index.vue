<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import ItemsCompraModal from '../../Components/compras/ItemsCompraModal.vue';
import { apiGet, money } from '../../lib/api';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'recibidas' },
    compras: { type: Array, required: true },
    ordenes: { type: Array, required: true },
    sugeridas: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    sucursales: { type: Array, default: () => [] },
    usuarios: { type: Array, default: () => [] },
    esAdmin: { type: Boolean, default: false },
    filtros: { type: Object, required: true },
    ordenRecibir: { type: Object, default: null },
    ordenRecibirItems: { type: Array, default: () => [] },
});

const inputCls = 'rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const fmtCant = (n) => String(Number(n || 0));

// Filtros recibidas
const fDesde = ref(props.filtros.desde ?? '');
const fHasta = ref(props.filtros.hasta ?? '');
const fSucursal = ref(props.filtros.sucursal_id ?? 0);
const fCajero = ref(props.filtros.cajero_id ?? 0);
function filtrar() {
    router.get('/compras', {
        tab: 'recibidas', desde: fDesde.value, hasta: fHasta.value,
        sucursal_id: fSucursal.value, cajero_id: fCajero.value,
    }, { preserveState: true });
}

// Modales
const mostrarCompraDirecta = ref(false);
const mostrarOrdenManual = ref(false);
const mostrarDetalle = ref(false);
const detalle = ref(null);
const detalleTitulo = ref('Detalle');

async function verCompra(id) {
    mostrarDetalle.value = true;
    detalleTitulo.value = 'Compra';
    try { detalle.value = await apiGet(`/api/compras/${id}`); } catch (_) { detalle.value = null; }
}
async function verOrden(id) {
    mostrarDetalle.value = true;
    detalleTitulo.value = 'Orden de compra';
    try { detalle.value = await apiGet(`/api/ordenes/${id}`); } catch (_) { detalle.value = null; }
}

// Sugeridas
const selSugeridas = ref([]);
const cantSugeridas = ref({});
const proveedorSugeridas = ref('');
function cantidadSugerida(p) {
    const su = Number(p.maximo || 0) > Number(p.stock || 0)
        ? Number(p.maximo) - Number(p.stock)
        : Number(p.minimo || 0) * 2 || Number(p.minimo || 0);
    return su > 0 ? su : Number(p.minimo || 0);
}
watch(() => props.sugeridas, (rows) => {
    const c = {};
    rows.forEach((p) => { c[p.id] = cantidadSugerida(p); });
    cantSugeridas.value = c;
}, { immediate: true });

const totalSugeridas = computed(() => props.sugeridas
    .filter((p) => selSugeridas.value.includes(p.id))
    .reduce((s, p) => s + (Number(cantSugeridas.value[p.id]) || 0) * Number(p.precio_costo || 0), 0));

function generarOrdenSugeridas() {
    const payload = { proveedor_id: proveedorSugerido(), sel: selSugeridas.value };
    selSugeridas.value.forEach((pid) => { payload['cantidad_' + pid] = cantSugeridas.value[pid]; });
    router.post('/compras/generar-orden', payload);
}
function proveedorSugerido() { return proveedorSugeridas.value; }

// Recibir orden
const recibirForm = useForm({});
const { confirmar } = useConfirm();

async function recibirOrden() {
    const ok = await confirmar({
        titulo: 'Recibir orden',
        mensaje: '¿Confirmar recepción de esta orden?',
        textoConfirmar: 'Sí, recibir',
        tono: 'danger',
    });
    if (ok) recibirForm.post(`/compras/${props.ordenRecibir.id}/recibir`, { preserveScroll: true });
}
function inicializarRecibir() {
    const data = {};
    (props.ordenRecibirItems ?? []).forEach((it) => {
        data['rec_' + it.id] = it.cantidad;
        data['fecha_' + it.id] = it.fecha_vencimiento ?? '';
    });
    Object.assign(recibirForm, data);
}
onMounted(inicializarRecibir);
watch(() => props.ordenRecibir, inicializarRecibir);

// Proveedores
const mostrandoProveedor = ref(false);
const provForm = useForm({ id: null, nombre: '', telefono: '', rfc: '', email: '', direccion: '', disponible_global: true });
function abrirNuevoProveedor() {
    provForm.reset();
    provForm.id = null;
    provForm.disponible_global = true;
    mostrandoProveedor.value = true;
}
function abrirEdicionProveedor(p) {
    Object.assign(provForm, { id: p.id, nombre: p.nombre, telefono: p.telefono ?? '', rfc: p.rfc ?? '', email: p.email ?? '', direccion: p.direccion ?? '', disponible_global: !!Number(p.disponible_global) });
    mostrandoProveedor.value = true;
}
function guardarProveedor() {
    const opts = { preserveScroll: true, onSuccess: () => { mostrandoProveedor.value = false; } };
    if (provForm.id) provForm.put(`/proveedores/${provForm.id}`, opts);
    else provForm.post('/proveedores', opts);
}
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Compras</h1>
                <p class="text-sm text-blue-100">Compras recibidas, órdenes de compra, sugerencias y proveedores</p>
            </div>
            <span class="ml-auto rounded-full bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-900">Sugeridas: {{ props.sugeridas.length }}</span>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            <Link href="/compras?tab=recibidas" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'recibidas' ? 'bg-blue-600 text-white' : 'text-slate-300'">🚚 Compras Recibidas</Link>
            <Link href="/compras?tab=ordenes" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'ordenes' ? 'bg-blue-600 text-white' : 'text-slate-300'">📋 Órdenes de Compra</Link>
            <Link href="/compras?tab=sugeridas" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'sugeridas' ? 'bg-blue-600 text-white' : 'text-slate-300'">💡 Sugeridas ({{ props.sugeridas.length }})</Link>
            <Link href="/compras?tab=proveedores" class="rounded-xl border border-slate-600 px-4 py-2 text-sm font-bold" :class="props.tab === 'proveedores' ? 'bg-blue-600 text-white' : 'text-slate-300'">🏭 Proveedores</Link>
        </div>

        <!-- RECIBIDAS -->
        <template v-if="props.tab === 'recibidas'">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <button type="button" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white" @click="mostrarCompraDirecta = true">+ Nueva Compra Directa</button>
                <form class="flex flex-wrap items-center gap-2" @submit.prevent="filtrar">
                    <input v-model="fDesde" type="date" :class="inputCls" style="width:auto">
                    <input v-model="fHasta" type="date" :class="inputCls" style="width:auto">
                    <select v-if="props.esAdmin" v-model="fSucursal" :class="inputCls" style="width:auto">
                        <option :value="0">Todas las Sucursales</option>
                        <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                    </select>
                    <select v-model="fCajero" :class="inputCls" style="width:auto">
                        <option :value="0">Todos los Usuarios</option>
                        <option v-for="u in props.usuarios" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                    </select>
                    <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">Filtrar</button>
                </form>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
                <div class="p-4 pb-0"><h3 class="font-semibold">Compras Recibidas</h3></div>
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Folio</th><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">Usuario</th><th class="px-3 py-2">Sucursal</th><th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Artículos</th><th class="px-3 py-2">Total</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="c in props.compras" :key="c.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2 font-bold">{{ c.folio || ('C-' + c.id) }}</td>
                            <td class="px-3 py-2">{{ c.proveedor || '—' }}</td><td class="px-3 py-2">{{ c.usuario }}</td>
                            <td class="px-3 py-2">{{ c.sucursal }}</td>
                            <td class="px-3 py-2">{{ new Date(c.created_at).toLocaleString('es-BO') }}</td>
                            <td class="px-3 py-2">{{ fmtCant(c.cant_total) }} u. ({{ c.n_items }} ítems)</td>
                            <td class="px-3 py-2 font-bold">{{ money(c.total) }}</td>
                            <td class="px-3 py-2"><button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="verCompra(c.id)">Detalle</button></td>
                        </tr>
                        <tr v-if="!props.compras.length"><td colspan="8" class="px-3 py-8 text-center text-slate-400">No hay compras registradas</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- ÓRDENES -->
        <template v-else-if="props.tab === 'ordenes'">
            <div v-if="props.ordenRecibir" class="mb-4 rounded-2xl border border-emerald-600 bg-slate-800 p-5">
                <h3 class="mb-3 font-semibold">Recibir Orden {{ props.ordenRecibir.folio || '' }} — {{ props.ordenRecibir.proveedor }}</h3>
                <form @submit.prevent="recibirOrden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Producto</th><th class="px-3 py-2">Cantidad Ordenada</th><th class="px-3 py-2">Cantidad Recibida</th><th class="px-3 py-2">Vence (lote)</th><th class="px-3 py-2">Costo</th></tr></thead>
                            <tbody>
                                <tr v-for="it in props.ordenRecibirItems" :key="it.id" class="border-b border-slate-700">
                                    <td class="px-3 py-2 font-semibold">{{ it.descripcion }}</td>
                                    <td class="px-3 py-2">{{ fmtCant(it.cantidad) }}</td>
                                    <td class="px-3 py-2"><input v-model="recibirForm['rec_' + it.id]" type="number" step="any" min="0" class="w-32 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                    <td class="px-3 py-2">
                                        <input v-if="Number(it.usa_vencimiento)" v-model="recibirForm['fecha_' + it.id]" type="date" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5">
                                        <span v-else class="text-slate-400">—</span>
                                    </td>
                                    <td class="px-3 py-2">{{ money(it.costo) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex gap-2">
                        <button type="submit" :disabled="recibirForm.processing" class="rounded-xl bg-emerald-600 px-4 py-2.5 font-bold text-white disabled:opacity-60">✓ Recibir Compra</button>
                        <Link href="/compras?tab=ordenes" class="rounded-xl border border-slate-600 px-4 py-2.5 font-bold">Cancelar</Link>
                    </div>
                </form>
            </div>

            <div class="mb-4 flex flex-wrap gap-2">
                <button type="button" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white" @click="mostrarOrdenManual = true">+ Nueva Orden de Compra</button>
                <Link href="/compras?tab=sugeridas" class="rounded-xl border border-slate-600 px-4 py-2.5 text-sm font-bold">💡 Generar desde Sugeridas ({{ props.sugeridas.length }})</Link>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
                <div class="p-4 pb-0"><h3 class="font-semibold">Órdenes de Compra</h3></div>
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Folio</th><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">Usuario</th><th class="px-3 py-2">Sucursal</th><th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Artículos</th><th class="px-3 py-2">Total</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="o in props.ordenes" :key="o.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2 font-bold">{{ o.folio || ('OC-' + o.id) }}</td>
                            <td class="px-3 py-2">{{ o.proveedor }}</td><td class="px-3 py-2">{{ o.usuario }}</td>
                            <td class="px-3 py-2">{{ o.sucursal }}</td>
                            <td class="px-3 py-2">{{ new Date(o.created_at).toLocaleString('es-BO') }}</td>
                            <td class="px-3 py-2">{{ o.n_items }}</td>
                            <td class="px-3 py-2 font-bold">{{ money(o.total) }}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="o.estado === 'pendiente' ? 'bg-amber-500 text-slate-900' : o.estado === 'recibida' ? 'bg-emerald-600' : 'bg-slate-500'">{{ o.estado }}</span></td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="verOrden(o.id)">Detalle</button>
                                <a :href="`/compras/${o.id}/exportar`" class="ml-1 rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold">⬇ Exportar</a>
                                <Link v-if="o.estado === 'pendiente'" :href="`/compras?tab=ordenes&recibir=${o.id}`" class="ml-1 rounded-lg bg-emerald-600 px-2 py-1 text-xs font-bold text-white">Recibir</Link>
                                <Link v-if="o.estado === 'pendiente'" :href="`/compras/${o.id}/cancelar-orden`" method="post" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Cancelar esta orden?') || $event.preventDefault()">✕</Link>
                            </td>
                        </tr>
                        <tr v-if="!props.ordenes.length"><td colspan="9" class="px-3 py-8 text-center text-slate-400">No hay órdenes de compra</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- SUGERIDAS -->
        <template v-else-if="props.tab === 'sugeridas'">
            <div class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
                <h3 class="font-semibold">Reabastecimiento Recomendado</h3>
                <p class="text-sm text-slate-400">Productos con stock bajo o agotados en esta sucursal.</p>
                <form @submit.prevent="generarOrdenSugeridas">
                    <div class="my-3 flex flex-wrap items-center gap-2">
                        <select v-model="proveedorSugeridas" required class="w-auto max-w-xs rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                            <option value="">-- Elige qué proveedor surtirá --</option>
                            <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
                        </select>
                        <span class="text-xs text-slate-400">Total de Selección: <b class="text-slate-100">{{ money(totalSugeridas) }}</b></span>
                        <span class="flex-1"></span>
                        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white">Crear Orden →</button>
                    </div>
                    <p v-if="!props.sugeridas.length" class="py-8 text-center text-slate-400">Todos los productos tienen stock suficiente ✔</p>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2"></th><th class="px-3 py-2">Producto / Estado</th><th class="px-3 py-2">Stock / Mín / Máx</th><th class="px-3 py-2">Para Pedir</th><th class="px-3 py-2">Costo (U.)</th><th class="px-3 py-2">Venta (U.)</th><th class="px-3 py-2">Subtotal</th></tr></thead>
                            <tbody>
                                <tr v-for="p in props.sugeridas" :key="p.id" class="border-b border-slate-700">
                                    <td class="px-3 py-2"><input v-model="selSugeridas" type="checkbox" :value="p.id" class="h-4 w-4 accent-blue-500"></td>
                                    <td class="px-3 py-2"><b>{{ p.descripcion }}</b> <span class="rounded px-1.5 py-0.5 text-[10px] font-bold text-white" :class="Number(p.stock) <= 0 ? 'bg-red-600' : 'bg-amber-500 text-slate-900'">{{ Number(p.stock) <= 0 ? 'Agotado' : 'Bajo' }}</span><br><span class="text-xs text-slate-400">{{ p.codigo_barras || '' }}</span></td>
                                    <td class="px-3 py-2">{{ fmtCant(p.stock) }} / {{ fmtCant(p.minimo) }} / {{ fmtCant(p.maximo) }}</td>
                                    <td class="px-3 py-2"><input v-model="cantSugeridas[p.id]" type="number" step="any" min="0" class="w-28 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5"></td>
                                    <td class="px-3 py-2">{{ money(p.precio_costo) }}</td>
                                    <td class="px-3 py-2">{{ money(p.precio_venta) }}</td>
                                    <td class="px-3 py-2 font-bold">{{ money((Number(cantSugeridas[p.id]) || 0) * Number(p.precio_costo || 0)) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
        </template>

        <!-- PROVEEDORES -->
        <template v-else>
            <div class="mb-4">
                <button type="button" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white" @click="abrirNuevoProveedor">+ Nuevo Proveedor</button>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
                <div class="p-4 pb-0"><h3 class="font-semibold">Administración de Proveedores</h3></div>
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Nombre</th><th class="px-3 py-2">Teléfono</th><th class="px-3 py-2">NIT/CI</th><th class="px-3 py-2">Email</th><th class="px-3 py-2">Dirección</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="p in props.proveedores" :key="p.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2 font-semibold">{{ p.nombre }}</td>
                            <td class="px-3 py-2">{{ p.telefono || '—' }}</td><td class="px-3 py-2">{{ p.rfc || '—' }}</td>
                            <td class="px-3 py-2">{{ p.email || '—' }}</td><td class="px-3 py-2">{{ p.direccion || '—' }}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="p.activo ? 'bg-emerald-600' : 'bg-slate-500'">{{ p.activo ? 'Activo' : 'Inactivo' }}</span></td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="abrirEdicionProveedor(p)">✏️</button>
                                <Link v-if="p.activo" :href="`/proveedores/${p.id}`" method="delete" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Desactivar este proveedor?') || $event.preventDefault()">Desactivar</Link>
                            </td>
                        </tr>
                        <tr v-if="!props.proveedores.length"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Sin proveedores</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <ItemsCompraModal v-model="mostrarCompraDirecta" titulo="Nueva Compra Directa" url="/compras/directa" :proveedores="props.proveedores" con-vencimiento mostrar-notas />
        <ItemsCompraModal v-model="mostrarOrdenManual" titulo="Nueva Orden de Compra" url="/compras/orden-manual" :proveedores="props.proveedores" proveedor-requerido />

        <div v-if="mostrandoProveedor" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrandoProveedor = false">
            <div class="mt-16 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-3 text-lg font-semibold">{{ provForm.id ? 'Editar Proveedor' : 'Nuevo Proveedor' }}</h3>
                <form @submit.prevent="guardarProveedor">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">Nombre *</label><input v-model="provForm.nombre" type="text" required :class="inputCls" style="width:100%"></div>
                        <div><label :class="lblCls">Teléfono</label><input v-model="provForm.telefono" type="text" :class="inputCls" style="width:100%"></div>
                        <div><label :class="lblCls">NIT/CI</label><input v-model="provForm.rfc" type="text" :class="inputCls" style="width:100%"></div>
                        <div><label :class="lblCls">Email</label><input v-model="provForm.email" type="email" :class="inputCls" style="width:100%"></div>
                        <div class="sm:col-span-2"><label :class="lblCls">Dirección</label><input v-model="provForm.direccion" type="text" :class="inputCls" style="width:100%"></div>
                    </div>
                    <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="provForm.disponible_global" type="checkbox" class="h-4 w-4 accent-blue-500"> Disponible global (visible en todas las sucursales)</label>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrandoProveedor = false">Cancelar</button>
                        <button type="submit" :disabled="provForm.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Guardar</button>
                    </div>
                </form>
            </div>
        </div>

        <div v-if="mostrarDetalle" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarDetalle = false">
            <div class="my-6 w-full max-w-3xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-2 text-lg font-semibold">{{ detalleTitulo }} {{ detalle?.folio || '' }}</h3>
                <template v-if="detalle">
                    <p class="mb-3 text-sm text-slate-300"><b>Proveedor:</b> {{ detalle.proveedor || '—' }} · <b>Fecha:</b> {{ detalle.created_at }}</p>
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">Producto</th><th class="px-2 py-2">Cantidad</th><th class="px-2 py-2">Costo</th><th class="px-2 py-2">Subtotal</th></tr></thead>
                        <tbody>
                            <tr v-for="i in detalle.items" :key="i.id" class="border-b border-slate-700">
                                <td class="px-2 py-2">{{ i.descripcion }}</td><td class="px-2 py-2">{{ fmtCant(i.cantidad) }}</td>
                                <td class="px-2 py-2">{{ money(i.costo) }}</td><td class="px-2 py-2">{{ money(i.subtotal) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="mt-3 font-bold">Total: {{ money(detalle.total) }}</p>
                </template>
                <p v-else class="py-6 text-center text-slate-400">Cargando…</p>
                <div class="mt-4 flex justify-end"><button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarDetalle = false">Cerrar</button></div>
            </div>
        </div>
    </div>
</template>
