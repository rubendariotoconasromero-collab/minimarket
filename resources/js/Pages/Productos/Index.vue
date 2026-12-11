<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    productos: { type: Object, required: true },
    filtros: { type: Object, required: true },
    departamentos: { type: Array, default: () => [] },
    proveedores: { type: Array, default: () => [] },
    promociones: { type: Array, default: () => [] },
    productosSelect: { type: Array, default: () => [] },
    totalActivos: { type: Number, default: 0 },
    sucursalActualId: { type: Number, required: true },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const cardCls = 'rounded-2xl border border-slate-700 bg-slate-800 p-5';
const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtCant = (n) => { const v = Number(n || 0); return Number.isInteger(v) ? String(v) : String(v); };

const fQ = ref(props.filtros.q ?? '');
const fDepto = ref(props.filtros.departamento_id ?? 0);
const fProv = ref(props.filtros.proveedor_id ?? 0);
const fLimit = ref(props.filtros.limit ?? 10);
const fEstado = ref(props.filtros.estado ?? 'activos');
const seleccionados = ref([]);
const mostrarMasiva = ref(false);
const mostrarImportar = ref(false);
const mostrarProducto = ref(false);
const gananciaPct = ref('');

function aplicarFiltros() {
    router.get('/productos', {
        q: fQ.value, departamento_id: fDepto.value, proveedor_id: fProv.value,
        limit: fLimit.value, estado: fEstado.value,
    }, { preserveState: true, replace: true });
}

function pageUrl(n) {
    const params = new URLSearchParams({
        q: props.filtros.q ?? '', departamento_id: props.filtros.departamento_id ?? 0,
        proveedor_id: props.filtros.proveedor_id ?? 0, limit: props.filtros.limit ?? 10,
        estado: props.filtros.estado ?? 'activos', page: n,
    });
    return '/productos?' + params.toString();
}

// ---------- Formulario de producto ----------
function vacio() {
    return {
        id: null, descripcion: '', codigo_barras: '', departamento_id: '', proveedor_id: '',
        precio_costo: '', precio_venta: '', precio_mayoreo: '', tipo_venta: 'unidad',
        usa_inventario: true, usa_vencimiento: false,
        imagen_url: '', imagen_actual: '', imagen_file: null,
        existencia: 0, minimo: 0, maximo: 0,
        fecha_vencimiento: '', fecha_vencimiento_inicial: '', crear_en_todas: false,
        precios_extra: [{ nombre: '', multiplicador: 1, precio: '' }],
        componentes: [{ componente_id: '', cantidad: 1 }],
    };
}
const form = useForm(vacio());

function calcDesdeMargen() {
    const c = parseFloat(form.precio_costo || 0) || 0;
    const g = parseFloat(gananciaPct.value || 0) || 0;
    if (c > 0 && g > 0) form.precio_venta = (c * (1 + g / 100)).toFixed(2);
}
function calcDesdeVenta() {
    const c = parseFloat(form.precio_costo || 0) || 0;
    const v = parseFloat(form.precio_venta || 0) || 0;
    if (c > 0) gananciaPct.value = ((v - c) / c * 100).toFixed(1);
}

function abrirNuevo() {
    Object.assign(form, vacio());
    form.clearErrors();
    gananciaPct.value = '';
    mostrarProducto.value = true;
}

async function abrirEdicion(id) {
    try {
        const r = await fetch(`/api/productos/${id}`, { headers: { Accept: 'application/json' } });
        const p = await r.json();
        const stockSuc = (p.stocks ?? []).find((s) => s.sucursal_id === props.sucursalActualId) ?? {};
        Object.assign(form, {
            ...vacio(),
            id: p.id, descripcion: p.descripcion ?? '', codigo_barras: p.codigo_barras ?? '',
            departamento_id: p.departamento_id ?? '', proveedor_id: p.proveedor_id ?? '',
            precio_costo: p.precio_costo, precio_venta: p.precio_venta, precio_mayoreo: p.precio_mayoreo,
            tipo_venta: p.tipo_venta, usa_inventario: !!p.usa_inventario, usa_vencimiento: !!p.usa_vencimiento,
            imagen_actual: p.imagen ?? '',
            minimo: stockSuc.minimo ?? 0, maximo: stockSuc.maximo ?? 0,
            fecha_vencimiento: stockSuc.fecha_vencimiento ?? '', fecha_vencimiento_inicial: stockSuc.fecha_vencimiento ?? '',
            existencia: stockSuc.stock ?? 0,
            precios_extra: (p.precios_extra?.length ? p.precios_extra.map((x) => ({ nombre: x.nombre, multiplicador: x.multiplicador, precio: x.precio })) : [{ nombre: '', multiplicador: 1, precio: '' }]),
            componentes: (p.componentes?.length ? p.componentes.map((x) => ({ componente_id: x.componente_id, cantidad: x.cantidad })) : [{ componente_id: '', cantidad: 1 }]),
        });
        calcDesdeVenta();
        mostrarProducto.value = true;
    } catch (_) {
        alert('No se pudo cargar el producto.');
    }
}

function guardarProducto() {
    const opts = { forceFormData: true, onSuccess: () => { mostrarProducto.value = false; } };
    if (form.id) form.put(`/productos/${form.id}`, opts);
    else form.post('/productos', opts);
}

function eliminarProducto(id) {
    if (confirm('¿Desactivar este producto?')) router.delete(`/productos/${id}`);
}
function activarProducto(id) {
    router.post(`/productos/${id}/activar`);
}

// ---------- Masiva / varios ----------
const masivaForm = useForm({ precio_costo: '', precio_venta: '', precio_mayoreo: '', departamento_id: '' });
function aplicarMasiva() {
    masivaForm.transform((d) => ({ ...d, ids: seleccionados.value }))
        .post('/productos/actualizacion-masiva', { preserveScroll: true });
}
function eliminarVarios() {
    if (!seleccionados.value.length) return;
    if (confirm(`¿Desactivar ${seleccionados.value.length} producto(s)?`)) {
        router.post('/productos/eliminar-varios', { ids: seleccionados.value }, { preserveScroll: true });
    }
}

// ---------- Importar / departamentos / proveedores / promos ----------
const importarForm = useForm({ archivo: null });
const deptoForm = useForm({ nombre: '' });
const provForm = useForm({ nombre: '', telefono: '', rfc: '', email: '', direccion: '', disponible_global: true });
const promoForm = useForm({
    producto_id: '', tipo: 'porcentaje', valor: '', fecha_inicio: '', fecha_fin: '', activa: true,
});

const pag = computed(() => props.productos);
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Productos</h1>
                <p class="text-sm text-blue-100">{{ props.totalActivos }} productos registrados · {{ pag.total }} en el filtro</p>
            </div>
            <div class="ml-auto flex flex-wrap gap-2">
                <button type="button" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold hover:brightness-110" @click="abrirNuevo">+ Nuevo</button>
                <a href="/productos#departamentos" class="rounded-lg bg-white/15 border border-slate-700 px-3 py-2 text-sm font-bold hover:bg-white/25">Departamentos</a>
                <a href="/productos#promos" class="rounded-lg bg-white/15 border border-slate-700 px-3 py-2 text-sm font-bold hover:bg-white/25">Promociones</a>
                <button type="button" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25" @click="mostrarImportar = true">⬆ Importar</button>
                <a href="/productos/exportar" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25">⬇ Exportar</a>
                <a href="/productos/plantilla" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-bold hover:bg-white/25">Plantilla</a>
            </div>
        </div>

        <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="aplicarFiltros">
            <input v-model="fQ" type="text" placeholder="Buscar por código o descripción…" class="min-w-[220px] flex-1 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500">
            <select v-model="fDepto" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option :value="0">Todos los Departamentos</option>
                <option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
            </select>
            <select v-model="fProv" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option :value="0">Todos los Proveedores</option>
                <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
            </select>
            <select v-model="fEstado" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option value="activos">Activos</option><option value="inactivos">Inactivos</option><option value="todos">Todos</option>
            </select>
            <select v-model="fLimit" :class="inputCls" style="width:auto" @change="aplicarFiltros">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </select>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white hover:bg-blue-500">Buscar</button>
        </form>

        <div :class="cardCls">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <span class="text-sm text-slate-400">{{ seleccionados.length }} seleccionados</span>
                <button type="button" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="mostrarMasiva = !mostrarMasiva">Actualización Masiva</button>
                <button type="button" class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-500" @click="eliminarVarios">Eliminar Varios</button>
            </div>

            <div v-if="mostrarMasiva" class="mb-4 rounded-xl border border-slate-600 p-3">
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="aplicarMasiva">
                    <div><label :class="lblCls">Costo</label><input v-model="masivaForm.precio_costo" type="number" step="any" min="0" class="w-28 rounded-lg border border-slate-600 bg-slate-900 px-2 py-2"></div>
                    <div><label :class="lblCls">Venta</label><input v-model="masivaForm.precio_venta" type="number" step="any" min="0" class="w-28 rounded-lg border border-slate-600 bg-slate-900 px-2 py-2"></div>
                    <div><label :class="lblCls">Mayoreo</label><input v-model="masivaForm.precio_mayoreo" type="number" step="any" min="0" class="w-28 rounded-lg border border-slate-600 bg-slate-900 px-2 py-2"></div>
                    <div><label :class="lblCls">Departamento</label>
                        <select v-model="masivaForm.departamento_id" class="rounded-lg border border-slate-600 bg-slate-900 px-2 py-2">
                            <option value="">Sin cambio</option>
                            <option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
                        </select></div>
                    <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white">Aplicar</button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-700 text-xs uppercase tracking-wide text-slate-400">
                            <th class="px-3 py-2"></th><th class="px-3 py-2">Código</th><th class="px-3 py-2">Descripción</th>
                            <th class="px-3 py-2">Departamento</th><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">Costo</th>
                            <th class="px-3 py-2">Venta</th><th class="px-3 py-2">Mayoreo</th><th class="px-3 py-2">P. Paquete</th>
                            <th class="px-3 py-2">Stock</th><th class="px-3 py-2">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in pag.data" :key="p.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                            <td class="px-3 py-2"><input v-model="seleccionados" type="checkbox" :value="p.id" class="h-4 w-4 accent-blue-500"></td>
                            <td class="px-3 py-2 text-slate-400">{{ p.codigo_barras || '—' }}</td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2">
                                    <img v-if="p.imagen" :src="p.imagen" class="h-9 w-9 rounded-lg object-cover" alt="" @error="$event.target.remove()">
                                    <span class="font-semibold">{{ p.descripcion }}</span>
                                    <span v-if="p.tipo_venta === 'granel'" class="rounded bg-cyan-600 px-1.5 py-0.5 text-[10px] font-bold text-white">Granel</span>
                                    <span v-if="p.tipo_venta === 'paquete'" class="rounded bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold">Paquete</span>
                                    <span v-if="p.precio_vigente < p.precio_venta" class="rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-bold text-white">Promo</span>
                                </div>
                            </td>
                            <td class="px-3 py-2">{{ p.departamento || 'Sin departamento' }}</td>
                            <td class="px-3 py-2">{{ p.proveedor || 'Sin proveedor' }}</td>
                            <td class="px-3 py-2">{{ money(p.precio_costo) }}</td>
                            <td class="px-3 py-2 font-semibold">{{ money(p.precio_vigente) }}</td>
                            <td class="px-3 py-2">{{ Number(p.precio_mayoreo) > 0 ? money(p.precio_mayoreo) : '—' }}</td>
                            <td class="px-3 py-2"><span v-if="p.n_componentes > 0" class="rounded bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">{{ p.n_componentes }} comp.</span><span v-else class="text-slate-400">—</span></td>
                            <td class="px-3 py-2">
                                <span class="mr-1 inline-block h-2.5 w-2.5 rounded-full" :class="!p.usa_inventario ? 'bg-slate-500' : (Number(p.stock ?? 0) <= 0 || Number(p.stock ?? 0) <= Number(p.minimo ?? 0) ? 'bg-red-500' : 'bg-emerald-500')"></span>
                                {{ p.usa_inventario ? fmtCant(p.stock) : '—' }}
                                <span class="text-xs text-slate-400">(mín {{ fmtCant(p.minimo) }} / máx {{ fmtCant(p.maximo) }})</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="abrirEdicion(p.id)">✏️</button>
                                <Link :href="`/productos/${p.id}/kardex`" class="ml-1 rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold">📜</Link>
                                <button v-if="p.activo" type="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="eliminarProducto(p.id)">✕</button>
                                <button v-else type="button" class="ml-1 rounded-lg bg-emerald-600 px-2 py-1 text-xs font-bold text-white" @click="activarProducto(p.id)">Activar</button>
                            </td>
                        </tr>
                        <tr v-if="!pag.data?.length"><td colspan="11" class="px-3 py-8 text-center text-slate-400">No se encontraron productos</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="mt-3 flex items-center justify-end gap-2 text-sm text-slate-400">
                <span>Total {{ pag.total }} · Página {{ pag.current_page }} de {{ pag.last_page }}</span>
                <Link v-if="pag.prev_page_url" :href="pageUrl(pag.current_page - 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">Anterior</Link>
                <Link v-if="pag.next_page_url" :href="pageUrl(pag.current_page + 1)" class="rounded-lg border border-slate-600 px-3 py-1.5 font-bold">Siguiente</Link>
            </div>
        </div>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <div id="departamentos" :class="cardCls">
                <h3 class="mb-3 font-semibold">Departamentos</h3>
                <form class="mb-3 flex gap-2" @submit.prevent="deptoForm.post('/departamentos', { preserveScroll: true, onSuccess: () => deptoForm.reset() })">
                    <input v-model="deptoForm.nombre" type="text" required placeholder="Nombre del departamento" :class="inputCls">
                    <button class="rounded-xl bg-blue-600 px-4 font-bold text-white">+ Agregar</button>
                </form>
                <table class="w-full text-sm">
                    <tbody>
                        <tr v-for="d in props.departamentos" :key="d.id" class="border-b border-slate-700">
                            <td class="py-2 font-semibold">{{ d.nombre }}</td>
                            <td class="py-2 text-right"><Link :href="`/departamentos/${d.id}`" method="delete" as="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Eliminar este departamento?') || $event.preventDefault()">✕</Link></td>
                        </tr>
                    </tbody>
                </table>
                <h3 class="mb-3 mt-5 font-semibold">Proveedores</h3>
                <form class="mb-3 grid gap-2 sm:grid-cols-2" @submit.prevent="provForm.post('/proveedores', { preserveScroll: true, onSuccess: () => provForm.reset() })">
                    <input v-model="provForm.nombre" type="text" required placeholder="Nombre *" :class="inputCls">
                    <input v-model="provForm.telefono" type="text" placeholder="Teléfono" :class="inputCls">
                    <input v-model="provForm.rfc" type="text" placeholder="NIT/CI" :class="inputCls">
                    <input v-model="provForm.email" type="email" placeholder="Email" :class="inputCls">
                    <button class="rounded-xl bg-emerald-600 px-4 py-2.5 font-bold text-white">+ Agregar Proveedor</button>
                </form>
                <table class="w-full text-sm">
                    <tbody>
                        <tr v-for="p in props.proveedores" :key="p.id" class="border-b border-slate-700">
                            <td class="py-2 font-semibold">{{ p.nombre }}</td>
                            <td class="py-2 text-right"><Link :href="`/proveedores/${p.id}`" method="delete" as="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white">Desactivar</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div id="promos" :class="cardCls">
                <h3 class="mb-3 font-semibold">Promociones</h3>
                <form @submit.prevent="promoForm.post('/promociones', { preserveScroll: true, onSuccess: () => promoForm.reset() })">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2"><label :class="lblCls">Producto</label>
                            <select v-model="promoForm.producto_id" required :class="inputCls">
                                <option value="">— Seleccionar —</option>
                                <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
                            </select></div>
                        <div><label :class="lblCls">Tipo</label><select v-model="promoForm.tipo" :class="inputCls"><option value="porcentaje">% Descuento</option><option value="monto">Bs Descuento</option></select></div>
                        <div><label :class="lblCls">Valor</label><input v-model="promoForm.valor" type="number" step="any" min="0" required :class="inputCls"></div>
                        <div><label :class="lblCls">Desde</label><input v-model="promoForm.fecha_inicio" type="date" :class="inputCls"></div>
                        <div><label :class="lblCls">Hasta</label><input v-model="promoForm.fecha_fin" type="date" :class="inputCls"></div>
                    </div>
                    <label class="mt-2 flex items-center gap-2 text-sm"><input v-model="promoForm.activa" type="checkbox" class="h-4 w-4 accent-blue-500"> Promoción activa</label>
                    <button class="mt-3 rounded-xl bg-blue-600 px-4 py-2 font-bold text-white">Guardar Promoción</button>
                </form>
                <table class="mt-4 w-full text-sm">
                    <tbody>
                        <tr v-for="pr in props.promociones" :key="pr.id" class="border-b border-slate-700">
                            <td class="py-2">{{ pr.producto }}</td>
                            <td class="py-2 font-bold">{{ pr.tipo === 'porcentaje' ? pr.valor + '%' : 'Bs ' + pr.valor }} <span v-if="!pr.activa" class="rounded bg-slate-600 px-1 text-[10px]">off</span></td>
                            <td class="py-2 text-slate-400">{{ pr.fecha_inicio ?? '…' }} → {{ pr.fecha_fin ?? '…' }}</td>
                            <td class="py-2 text-right"><Link :href="`/promociones/${pr.id}`" method="delete" as="button" class="rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Eliminar promoción?') || $event.preventDefault()">✕</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal producto -->
        <div v-if="mostrarProducto" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarProducto = false">
            <div class="my-6 w-full max-w-4xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-4 text-lg font-semibold">{{ form.id ? 'Editar Producto' : 'Nuevo Producto' }}</h3>
                <form @submit.prevent="guardarProducto">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">Tipo de venta</label>
                            <select v-model="form.tipo_venta" :class="inputCls"><option value="unidad">Unidad</option><option value="granel">A Granel</option><option value="paquete">Paquete</option></select></div>
                        <div><label :class="lblCls">Código de barras</label><input v-model="form.codigo_barras" type="text" :class="inputCls" placeholder="Escanear o escribir"><p v-if="form.errors.codigo_barras" class="mt-1 text-sm text-red-400">{{ form.errors.codigo_barras }}</p></div>
                        <div><label :class="lblCls">Departamento</label>
                            <select v-model="form.departamento_id" :class="inputCls"><option value="">Sin departamento</option><option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option></select></div>
                        <div><label :class="lblCls">Proveedor</label>
                            <select v-model="form.proveedor_id" :class="inputCls"><option value="">Sin proveedor</option><option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option></select></div>
                        <div class="sm:col-span-2"><label :class="lblCls">Descripción *</label><input v-model="form.descripcion" type="text" required :class="inputCls"><p v-if="form.errors.descripcion" class="mt-1 text-sm text-red-400">{{ form.errors.descripcion }}</p></div>
                        <div><label :class="lblCls">Costo Bs</label><input v-model="form.precio_costo" type="number" step="any" min="0" :class="inputCls" @input="calcDesdeMargen"></div>
                        <div><label :class="lblCls">Margen %</label><input v-model="gananciaPct" type="number" step="any" min="0" :class="inputCls" @input="calcDesdeMargen"></div>
                        <div><label :class="lblCls">Precio Venta Bs</label><input v-model="form.precio_venta" type="number" step="any" min="0" :class="inputCls" @input="calcDesdeVenta"></div>
                        <div><label :class="lblCls">Mayoreo Bs</label><input v-model="form.precio_mayoreo" type="number" step="any" min="0" :class="inputCls"></div>
                    </div>

                    <div v-if="form.tipo_venta === 'paquete'" class="mt-4 rounded-xl border border-slate-600 p-3">
                        <div class="mb-2 text-sm font-bold">Estructura del Paquete (componentes)</div>
                        <div v-for="(c, i) in form.componentes" :key="i" class="mb-2 flex gap-2">
                            <select v-model="c.componente_id" :class="inputCls">
                                <option value="">— Seleccionar producto —</option>
                                <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
                            </select>
                            <input v-model="c.cantidad" type="number" step="any" min="0" class="w-28 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5" placeholder="Cant.">
                            <button type="button" class="rounded-lg bg-red-600 px-2 font-bold text-white" @click="form.componentes.splice(i, 1)">✕</button>
                        </div>
                        <button type="button" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="form.componentes.push({ componente_id: '', cantidad: 1 })">+ Agregar componente</button>
                    </div>

                    <h4 class="mb-2 mt-4 font-semibold">Precios Diferentes (adicionales)</h4>
                    <div v-for="(x, i) in form.precios_extra" :key="i" class="mb-2 flex gap-2">
                        <input v-model="x.nombre" type="text" placeholder="Nombre (ej. Docena)" :class="inputCls">
                        <input v-model="x.multiplicador" type="number" step="any" min="0" class="w-28 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5" placeholder="x Mult.">
                        <input v-model="x.precio" type="number" step="any" min="0" class="w-32 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5" placeholder="Bs">
                        <button type="button" class="rounded-lg bg-red-600 px-2 font-bold text-white" @click="form.precios_extra.splice(i, 1)">✕</button>
                    </div>
                    <button type="button" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold" @click="form.precios_extra.push({ nombre: '', multiplicador: 1, precio: '' })">+ AGREGAR PRECIO</button>

                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">Imagen (archivo)</label>
                            <input type="file" accept="image/*" :class="inputCls" @change="form.imagen_file = $event.target.files[0] ?? null">
                            <input v-model="form.imagen_url" type="text" placeholder="…o URL de imagen" class="mt-2 w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5"></div>
                        <div><label :class="lblCls">Vista previa</label>
                            <img v-if="form.imagen_actual" :src="form.imagen_actual" class="max-h-28 rounded-lg" alt="">
                            <span v-else class="text-sm text-slate-400">Sin imagen</span></div>
                    </div>

                    <label class="mt-3 flex items-center justify-between gap-4 border-b border-slate-700 py-2"><span><b>Controlar Inventario</b></span><input v-model="form.usa_inventario" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                    <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2"><span><b>Rastrear Vencimiento (lotes)</b></span><input v-model="form.usa_vencimiento" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>

                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div v-if="!form.id"><label :class="lblCls">Existencia Actual (solo al crear)</label><input v-model="form.existencia" type="number" step="any" :class="inputCls"></div>
                        <div><label :class="lblCls">Vencimiento (lote / próximo)</label><input v-model="form.fecha_vencimiento" type="date" :class="inputCls"><input v-model="form.fecha_vencimiento_inicial" type="hidden"></div>
                        <div><label :class="lblCls">Stock Mínimo</label><input v-model="form.minimo" type="number" step="any" min="0" :class="inputCls"></div>
                        <div><label :class="lblCls">Stock Máximo</label><input v-model="form.maximo" type="number" step="any" min="0" :class="inputCls"></div>
                    </div>
                    <p v-if="form.errors.fecha_vencimiento_inicial" class="mt-1 text-sm text-red-400">{{ form.errors.fecha_vencimiento_inicial }}</p>
                    <label v-if="!form.id" class="mt-2 flex items-center gap-2 text-sm"><input v-model="form.crear_en_todas" type="checkbox" class="h-4 w-4 accent-blue-500"> Crear en todas las sucursales (con la existencia indicada en cada una)</label>

                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarProducto = false">Cancelar</button>
                        <button type="submit" :disabled="form.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Guardar Producto</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal importar -->
        <div v-if="mostrarImportar" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/70 p-4" @click.self="mostrarImportar = false">
            <div class="mt-16 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-2 text-lg font-semibold">Importar CSV</h3>
                <p class="mb-3 text-sm text-slate-400">Formato: <code>codigo_barras,descripcion,precio_costo,precio_venta,precio_mayoreo,stock_inicial</code></p>
                <form @submit.prevent="importarForm.post('/productos/importar', { forceFormData: true, onSuccess: () => { mostrarImportar = false; importarForm.reset(); } })">
                    <input type="file" accept=".csv" required :class="inputCls" @change="importarForm.archivo = $event.target.files[0] ?? null">
                    <div class="mt-4 flex justify-end gap-2">
                        <a href="/productos/plantilla" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold">⬇ Plantilla</a>
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarImportar = false">Cancelar</button>
                        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white">Importar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
