<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, History, Package, Pencil, Plus, Power, Trash2, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { useConfirm } from '../../lib/useConfirm';
import { useUiStore } from '../../stores/ui';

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

const ui = useUiStore();
const { confirmar } = useConfirm();
const money = (n) => 'Bs ' + Number(n || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtCant = (n) => String(Number(n || 0));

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
        ui.error('No se pudo cargar el producto.');
    }
}

function guardarProducto() {
    const opts = { forceFormData: true, onSuccess: () => { mostrarProducto.value = false; } };
    if (form.id) {
        form.transform((d) => ({ ...d, _method: 'put' })).post(`/productos/${form.id}`, opts);
    } else {
        form.transform((d) => d).post('/productos', opts);
    }
}

async function eliminarProducto(id) {
    const ok = await confirmar({
        titulo: 'Desactivar producto',
        mensaje: '¿Desactivar este producto?',
        textoConfirmar: 'Sí, desactivar',
        tono: 'danger',
    });
    if (ok) router.delete(`/productos/${id}`);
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
async function eliminarVarios() {
    if (!seleccionados.value.length) return;
    const ok = await confirmar({
        titulo: 'Desactivar productos',
        mensaje: `¿Desactivar ${seleccionados.value.length} producto(s)?`,
        textoConfirmar: 'Sí, desactivar',
        tono: 'danger',
    });
    if (ok) router.post('/productos/eliminar-varios', { ids: seleccionados.value }, { preserveScroll: true });
}

// ---------- Importar / departamentos / proveedores / promos ----------
const importarForm = useForm({ archivo: null });
const deptoForm = useForm({ nombre: '' });
const provForm = useForm({ nombre: '', telefono: '', rfc: '', email: '', direccion: '', disponible_global: true });
const promoForm = useForm({
    producto_id: '', tipo: 'porcentaje', valor: '', fecha_inicio: '', fecha_fin: '', activa: true,
});

async function eliminarDepartamento(id) {
    const ok = await confirmar({ titulo: 'Eliminar departamento', mensaje: '¿Eliminar este departamento?', textoConfirmar: 'Sí, eliminar', tono: 'danger' });
    if (ok) router.delete(`/departamentos/${id}`);
}
async function eliminarPromocion(id) {
    const ok = await confirmar({ titulo: 'Eliminar promoción', mensaje: '¿Eliminar promoción?', textoConfirmar: 'Sí, eliminar', tono: 'danger' });
    if (ok) router.delete(`/promociones/${id}`);
}

const pag = computed(() => props.productos);
const linksPaginacion = computed(() => {
    const l = [];
    if (pag.value.prev_page_url) l.push({ url: pageUrl(pag.value.current_page - 1), label: 'Anterior' });
    l.push({ url: null, label: String(pag.value.current_page ?? 1), active: true });
    if (pag.value.next_page_url) l.push({ url: pageUrl(pag.value.current_page + 1), label: 'Siguiente' });
    return l;
});

const columnas = [
    { key: 'sel', label: '', width: '36px' },
    { key: 'codigo', label: 'Código' },
    { key: 'descripcion', label: 'Descripción' },
    { key: 'departamento', label: 'Departamento' },
    { key: 'proveedor', label: 'Proveedor' },
    { key: 'costo', label: 'Costo', align: 'right' },
    { key: 'venta', label: 'Venta', align: 'right' },
    { key: 'mayoreo', label: 'Mayoreo', align: 'right' },
    { key: 'paquete', label: 'P. paquete' },
    { key: 'stock', label: 'Stock' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];

function estadoStock(p) {
    if (!p.usa_inventario) return 'stock__dot--off';
    const s = Number(p.stock ?? 0);
    return s <= 0 || s <= Number(p.minimo ?? 0) ? 'stock__dot--danger' : 'stock__dot--ok';
}
</script>

<template>
    <div>
        <PageHeader
            title="Productos"
            :subtitle="`${props.totalActivos} productos registrados · ${pag.total} en el filtro`"
            :icon="Package"
        >
            <template #actions>
                <AppButton :icon="Plus" @click="abrirNuevo">Nuevo</AppButton>
                <AppButton as="a" href="/productos#departamentos" variant="secondary" :icon="FileSpreadsheet">Departamentos</AppButton>
                <AppButton as="a" href="/productos#promos" variant="secondary">Promociones</AppButton>
                <AppButton variant="secondary" :icon="Upload" @click="mostrarImportar = true">Importar</AppButton>
                <AppButton as="a" href="/productos/exportar" variant="secondary" :icon="Download">Exportar</AppButton>
                <AppButton as="a" href="/productos/plantilla" variant="ghost">Plantilla</AppButton>
            </template>
        </PageHeader>

        <FilterBar as-form @submit="aplicarFiltros">
            <AppInput v-model="fQ" type="text" aria-label="Buscar productos" placeholder="Buscar por código o descripción…" class="filtro-q" />
            <AppSelect v-model="fDepto" class="filtro-sel" aria-label="Departamento" @change="aplicarFiltros">
                <option :value="0">Todos los departamentos</option>
                <option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
            </AppSelect>
            <AppSelect v-model="fProv" class="filtro-sel" aria-label="Proveedor" @change="aplicarFiltros">
                <option :value="0">Todos los proveedores</option>
                <option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option>
            </AppSelect>
            <AppSelect v-model="fEstado" class="filtro-mini" aria-label="Estado" @change="aplicarFiltros">
                <option value="activos">Activos</option><option value="inactivos">Inactivos</option><option value="todos">Todos</option>
            </AppSelect>
            <AppSelect v-model="fLimit" class="filtro-mini" aria-label="Resultados por página" @change="aplicarFiltros">
                <option :value="10">10</option><option :value="25">25</option><option :value="50">50</option><option :value="100">100</option>
            </AppSelect>
            <AppButton type="submit">Buscar</AppButton>
        </FilterBar>

        <section class="card">
            <div class="card-head">
                <span class="muted">{{ seleccionados.length }} seleccionados</span>
                <AppButton variant="secondary" size="sm" @click="mostrarMasiva = !mostrarMasiva">Actualización masiva</AppButton>
                <AppButton variant="danger" size="sm" @click="eliminarVarios">Eliminar varios</AppButton>
            </div>

            <div v-if="mostrarMasiva" class="masiva">
                <form class="masiva__form" @submit.prevent="aplicarMasiva">
                    <AppField label="Costo"><AppInput v-model="masivaForm.precio_costo" type="number" step="any" min="0" class="w-28" /></AppField>
                    <AppField label="Venta"><AppInput v-model="masivaForm.precio_venta" type="number" step="any" min="0" class="w-28" /></AppField>
                    <AppField label="Mayoreo"><AppInput v-model="masivaForm.precio_mayoreo" type="number" step="any" min="0" class="w-28" /></AppField>
                    <AppField label="Departamento">
                        <AppSelect v-model="masivaForm.departamento_id">
                            <option value="">Sin cambio</option>
                            <option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option>
                        </AppSelect>
                    </AppField>
                    <AppButton type="submit">Aplicar</AppButton>
                </form>
            </div>

            <AppTable :columns="columnas" :rows="pag.data" row-key="id" dense empty-title="No se encontraron productos">
                <template #cell-sel="{ row }">
                    <input v-model="seleccionados" type="checkbox" :value="row.id" class="check" :aria-label="`Seleccionar ${row.descripcion}`">
                </template>
                <template #cell-codigo="{ row }"><span class="muted">{{ row.codigo_barras || '—' }}</span></template>
                <template #cell-descripcion="{ row }">
                    <div class="prod-cell">
                        <img v-if="row.imagen" :src="row.imagen" class="prod-cell__img" alt="" @error="$event.target.remove()">
                        <span class="prod-cell__name">{{ row.descripcion }}</span>
                        <AppBadge v-if="row.tipo_venta === 'granel'" tone="info">Granel</AppBadge>
                        <AppBadge v-if="row.tipo_venta === 'paquete'" tone="warning">Paquete</AppBadge>
                        <AppBadge v-if="Number(row.precio_vigente) < Number(row.precio_venta)" tone="danger">Promo</AppBadge>
                    </div>
                </template>
                <template #cell-departamento="{ row }">{{ row.departamento || 'Sin departamento' }}</template>
                <template #cell-proveedor="{ row }">{{ row.proveedor || 'Sin proveedor' }}</template>
                <template #cell-costo="{ row }"><span class="num">{{ money(row.precio_costo) }}</span></template>
                <template #cell-venta="{ row }"><b class="num">{{ money(row.precio_vigente) }}</b></template>
                <template #cell-mayoreo="{ row }"><span class="num">{{ Number(row.precio_mayoreo) > 0 ? money(row.precio_mayoreo) : '—' }}</span></template>
                <template #cell-paquete="{ row }">
                    <AppBadge v-if="row.n_componentes > 0" tone="brand">{{ row.n_componentes }} comp.</AppBadge>
                    <span v-else class="muted">—</span>
                </template>
                <template #cell-stock="{ row }">
                    <span class="stock">
                        <span class="stock__dot" :class="estadoStock(row)"></span>
                        <span class="num">{{ row.usa_inventario ? fmtCant(row.stock) : '—' }}</span>
                        <span v-if="row.stock_calculado" class="muted text-xs">(según componentes)</span>
                        <span class="muted text-xs">(mín {{ fmtCant(row.minimo) }} / máx {{ fmtCant(row.maximo) }})</span>
                    </span>
                </template>
                <template #cell-acciones="{ row }">
                    <span class="acciones">
                        <AppButton variant="secondary" size="sm" icon-only :icon="Pencil" :aria-label="`Editar ${row.descripcion}`" @click="abrirEdicion(row.id)" />
                        <AppButton as="link" :href="`/productos/${row.id}/kardex`" variant="secondary" size="sm" icon-only :icon="History" aria-label="Ver kardex" />
                        <AppButton v-if="row.activo" variant="danger" size="sm" icon-only :icon="Power" :aria-label="`Desactivar ${row.descripcion}`" @click="eliminarProducto(row.id)" />
                        <AppButton v-else variant="success" size="sm" @click="activarProducto(row.id)">Activar</AppButton>
                    </span>
                </template>
            </AppTable>

            <AppPagination :links="linksPaginacion" :from="pag.from ?? 0" :to="pag.to ?? 0" :total="pag.total ?? 0" />
        </section>

        <div class="grid gap-5 lg:grid-cols-2 mt-5">
            <section id="departamentos" class="card">
                <h3 class="card-title">Departamentos</h3>
                <form class="inline-form" @submit.prevent="deptoForm.post('/departamentos', { preserveScroll: true, onSuccess: () => deptoForm.reset() })">
                    <AppInput v-model="deptoForm.nombre" type="text" required aria-label="Nombre del departamento" placeholder="Nombre del departamento" />
                    <AppButton type="submit" :icon="Plus">Agregar</AppButton>
                </form>
                <ul class="simple-list">
                    <li v-for="d in props.departamentos" :key="d.id">
                        <span>{{ d.nombre }}</span>
                        <AppButton variant="danger" size="sm" icon-only :icon="Trash2" :aria-label="`Eliminar ${d.nombre}`" @click="eliminarDepartamento(d.id)" />
                    </li>
                </ul>

                <h3 class="card-title mt-4">Proveedores</h3>
                <form class="inline-form" @submit.prevent="provForm.post('/proveedores', { preserveScroll: true, onSuccess: () => provForm.reset() })" style="flex-wrap: wrap">
                    <AppInput v-model="provForm.nombre" type="text" required aria-label="Nombre del proveedor" placeholder="Nombre *" class="prov-input" />
                    <AppInput v-model="provForm.telefono" type="text" aria-label="Teléfono" placeholder="Teléfono" class="prov-input" />
                    <AppInput v-model="provForm.rfc" type="text" aria-label="NIT/CI" placeholder="NIT/CI" class="prov-input" />
                    <AppInput v-model="provForm.email" type="email" aria-label="Email" placeholder="Email" class="prov-input" />
                    <AppButton type="submit" variant="success" :icon="Plus">Agregar proveedor</AppButton>
                </form>
                <ul class="simple-list">
                    <li v-for="p in props.proveedores" :key="p.id">
                        <span>{{ p.nombre }}</span>
                        <Link :href="`/proveedores/${p.id}`" method="delete" as="button" class="link-danger">Desactivar</Link>
                    </li>
                </ul>
            </section>

            <section id="promos" class="card">
                <h3 class="card-title">Promociones</h3>
                <form @submit.prevent="promoForm.post('/promociones', { preserveScroll: true, onSuccess: () => promoForm.reset() })">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <AppField label="Producto" class="sm:col-span-2">
                            <AppSelect v-model="promoForm.producto_id" required>
                                <option value="">— Seleccionar —</option>
                                <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
                            </AppSelect>
                        </AppField>
                        <AppField label="Tipo">
                            <AppSelect v-model="promoForm.tipo"><option value="porcentaje">% descuento</option><option value="monto">Bs descuento</option></AppSelect>
                        </AppField>
                        <AppField label="Valor"><AppInput v-model="promoForm.valor" type="number" step="any" min="0" required /></AppField>
                        <AppField label="Desde"><AppInput v-model="promoForm.fecha_inicio" type="date" /></AppField>
                        <AppField label="Hasta"><AppInput v-model="promoForm.fecha_fin" type="date" /></AppField>
                    </div>
                    <AppCheckbox v-model="promoForm.activa" label="Promoción activa" class="mt-2" />
                    <AppButton type="submit" class="mt-3">Guardar promoción</AppButton>
                </form>
                <ul class="simple-list mt-4">
                    <li v-for="pr in props.promociones" :key="pr.id">
                        <span>
                            <b>{{ pr.producto }}</b>
                            <span class="muted text-xs"> · {{ pr.tipo === 'porcentaje' ? pr.valor + '%' : 'Bs ' + pr.valor }}</span>
                            <AppBadge v-if="!pr.activa" tone="gray">off</AppBadge>
                            <span class="block muted text-xs">{{ pr.fecha_inicio ?? '…' }} → {{ pr.fecha_fin ?? '…' }}</span>
                        </span>
                        <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Eliminar promoción" @click="eliminarPromocion(pr.id)" />
                    </li>
                </ul>
            </section>
        </div>

        <AppModal v-model="mostrarProducto" :title="form.id ? 'Editar producto' : 'Nuevo producto'" size="xl">
            <form id="producto-form" @submit.prevent="guardarProducto">
                <h4 class="seccion">Datos básicos</h4>
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Tipo de venta">
                        <AppSelect v-model="form.tipo_venta"><option value="unidad">Unidad</option><option value="granel">A granel</option><option value="paquete">Paquete</option></AppSelect>
                    </AppField>
                    <AppField label="Código de barras" :error="form.errors.codigo_barras">
                        <AppInput v-model="form.codigo_barras" type="text" placeholder="Escanear o escribir" />
                    </AppField>
                    <AppField label="Departamento">
                        <AppSelect v-model="form.departamento_id"><option value="">Sin departamento</option><option v-for="d in props.departamentos" :key="d.id" :value="d.id">{{ d.nombre }}</option></AppSelect>
                    </AppField>
                    <AppField label="Proveedor">
                        <AppSelect v-model="form.proveedor_id"><option value="">Sin proveedor</option><option v-for="p in props.proveedores" :key="p.id" :value="p.id">{{ p.nombre }}</option></AppSelect>
                    </AppField>
                    <AppField label="Descripción *" class="sm:col-span-2" :error="form.errors.descripcion">
                        <AppInput v-model="form.descripcion" type="text" required />
                    </AppField>
                </div>

                <h4 class="seccion">Precios y margen</h4>
                <div class="grid gap-3 sm:grid-cols-4">
                    <AppField label="Costo (Bs)"><AppInput v-model="form.precio_costo" type="number" step="any" min="0" @input="calcDesdeMargen" /></AppField>
                    <AppField label="Margen %"><AppInput v-model="gananciaPct" type="number" step="any" min="0" @input="calcDesdeMargen" /></AppField>
                    <AppField label="Precio venta (Bs)"><AppInput v-model="form.precio_venta" type="number" step="any" min="0" @input="calcDesdeVenta" /></AppField>
                    <AppField label="Mayoreo (Bs)"><AppInput v-model="form.precio_mayoreo" type="number" step="any" min="0" /></AppField>
                </div>

                <div v-if="form.tipo_venta === 'paquete'" class="sub-card">
                    <div class="sub-title">Estructura del paquete (componentes)</div>
                    <div v-for="(c, i) in form.componentes" :key="i" class="row-line">
                        <AppSelect v-model="c.componente_id">
                            <option value="">— Seleccionar producto —</option>
                            <option v-for="p in props.productosSelect" :key="p.id" :value="p.id">{{ p.descripcion }}</option>
                        </AppSelect>
                        <AppInput v-model="c.cantidad" type="number" step="any" min="0" class="w-28" aria-label="Cantidad del componente" placeholder="Cant." />
                        <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Quitar componente" @click="form.componentes.splice(i, 1)" />
                    </div>
                    <AppButton variant="secondary" size="sm" :icon="Plus" @click="form.componentes.push({ componente_id: '', cantidad: 1 })">Agregar componente</AppButton>
                </div>

                <h4 class="seccion">Precios adicionales</h4>
                <div v-for="(x, i) in form.precios_extra" :key="i" class="row-line">
                    <AppInput v-model="x.nombre" type="text" aria-label="Nombre del precio adicional" placeholder="Nombre (ej. Docena)" />
                    <AppInput v-model="x.multiplicador" type="number" step="any" min="0" class="w-28" aria-label="Multiplicador del precio adicional" placeholder="x Mult." />
                    <AppInput v-model="x.precio" type="number" step="any" min="0" class="w-32" aria-label="Precio adicional" placeholder="Bs" />
                    <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Quitar precio" @click="form.precios_extra.splice(i, 1)" />
                </div>
                <AppButton variant="secondary" size="sm" :icon="Plus" @click="form.precios_extra.push({ nombre: '', multiplicador: 1, precio: '' })">Agregar precio</AppButton>

                <h4 class="seccion">Imagen</h4>
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Imagen (archivo)" for-id="producto-imagen-file">
                        <input id="producto-imagen-file" type="file" accept="image/*" class="file-input" aria-label="Imagen del producto" @change="form.imagen_file = $event.target.files[0] ?? null">
                        <AppInput v-model="form.imagen_url" type="text" aria-label="URL de imagen" placeholder="…o URL de imagen" class="mt-2" />
                    </AppField>
                    <div class="preview-field">
                        <div class="preview-field__label">Vista previa</div>
                        <img v-if="form.imagen_actual" :src="form.imagen_actual" class="preview" alt="">
                        <span v-else class="muted text-sm">Sin imagen</span>
                    </div>
                </div>

                <h4 class="seccion">Inventario y vencimiento</h4>
                <AppCheckbox v-model="form.usa_inventario" label="Controlar inventario" />
                <AppCheckbox v-model="form.usa_vencimiento" label="Rastrear vencimiento (lotes)" class="mt-1" />
                <div class="grid gap-3 sm:grid-cols-2 mt-2">
                    <AppField v-if="!form.id" label="Existencia actual (solo al crear)">
                        <AppInput v-model="form.existencia" type="number" step="any" />
                    </AppField>
                    <AppField label="Vencimiento (lote / próximo)" :error="form.errors.fecha_vencimiento_inicial">
                        <AppInput v-model="form.fecha_vencimiento" type="date" />
                        <input v-model="form.fecha_vencimiento_inicial" type="hidden">
                    </AppField>
                    <AppField label="Stock mínimo"><AppInput v-model="form.minimo" type="number" step="any" min="0" /></AppField>
                    <AppField label="Stock máximo"><AppInput v-model="form.maximo" type="number" step="any" min="0" /></AppField>
                </div>
                <AppCheckbox v-if="!form.id" v-model="form.crear_en_todas" label="Crear en todas las sucursales (con la existencia indicada en cada una)" class="mt-2" />
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrarProducto = false">Cancelar</AppButton>
                <AppButton type="submit" form="producto-form" :loading="form.processing">Guardar producto</AppButton>
            </template>
        </AppModal>

        <AppModal v-model="mostrarImportar" title="Importar CSV" size="sm">
            <p class="muted text-sm">Formato: <code>codigo_barras,descripcion,precio_costo,precio_venta,precio_mayoreo,stock_inicial</code></p>
            <form id="importar-form" @submit.prevent="importarForm.post('/productos/importar', { forceFormData: true, onSuccess: () => { mostrarImportar = false; importarForm.reset(); } })">
                <input type="file" accept=".csv" required class="file-input" aria-label="Archivo CSV" @change="importarForm.archivo = $event.target.files[0] ?? null">
            </form>
            <template #footer>
                <AppButton as="a" href="/productos/plantilla" variant="secondary" :icon="Download">Plantilla</AppButton>
                <AppButton variant="ghost" @click="mostrarImportar = false">Cancelar</AppButton>
                <AppButton type="submit" form="importar-form">Importar</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); }
.card-head { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.filtro-q { min-width: 240px; flex: 1 1 260px; }
.filtro-sel { width: 190px; }
.filtro-mini { width: 110px; }
.masiva { border: 1px solid var(--line); border-radius: 12px; padding: 12px; margin-bottom: 14px; }
.masiva__form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
.check { width: 16px; height: 16px; accent-color: var(--brand); }
.prod-cell { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.prod-cell__img { width: 36px; height: 36px; border-radius: 8px; object-fit: cover; }
.prod-cell__name { font-weight: 650; }
.stock { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.stock__dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.num { font-variant-numeric: tabular-nums; }
.inline-form { display: flex; gap: 8px; align-items: center; margin-bottom: 10px; }
.prov-input { width: 150px; }
.simple-list { list-style: none; margin: 0; padding: 0; }
.simple-list li { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid var(--line); font-size: 13.5px; }
.simple-list li:last-child { border-bottom: 0; }
.link-danger { color: var(--danger-text); font-size: 12px; font-weight: 700; background: none; border: 0; cursor: pointer; }
.seccion { margin: 18px 0 8px; font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
.seccion:first-child { margin-top: 0; }
.sub-card { margin-top: 14px; border: 1px solid var(--line); border-radius: 12px; padding: 12px; }
.sub-title { font-size: 13px; font-weight: 700; margin-bottom: 8px; }
.row-line { display: flex; gap: 8px; margin-bottom: 8px; align-items: center; }
.file-input { width: 100%; font-size: 13px; color: var(--fg); }
.file-input::file-selector-button {
    margin-right: 10px; border: 1px solid var(--line-strong); border-radius: 9px;
    background: var(--surface); color: var(--fg); padding: 7px 10px; font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
.preview { max-height: 112px; border-radius: 10px; }
.preview-field__label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--muted);
    margin-bottom: 6px;
}
.stock__dot--off { background: var(--muted); }
.stock__dot--danger { background: var(--danger); }
.stock__dot--ok { background: var(--success); }
</style>
