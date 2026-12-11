<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, onMounted, ref, watch } from 'vue';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    tab: { type: String, default: 'general' },
    config: { type: Object, required: true },
    sucursalActual: { type: String, default: null },
    sucursalActualId: { type: Number, required: true },
    usuarios: { type: Array, default: () => [] },
    sucursales: { type: Array, default: () => [] },
    categoriasGasto: { type: Array, default: () => [] },
    permisosCatalogo: { type: Object, default: () => ({}) },
});

const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';
const cardCls = 'rounded-2xl border border-slate-700 bg-slate-800 p-5';
const bool = (v) => v === '1' || v === true || v === 'on';
const str = (k, def = '') => props.config[k] ?? def;
const tabCls = (k) => props.tab === k ? 'bg-blue-600 text-white' : 'text-slate-300';

const tabs = [
    ['general', 'General'], ['impresora', 'Impresora'], ['cajeros', 'Cajeros'],
    ['sucursales', 'Sucursales'], ['pagos_qr', 'Pagos QR'], ['puntos', 'Sistema de Puntos'],
    ['gastos', 'Cat. Gastos'], ['bascula', 'Báscula'], ['datos', 'Datos'], ['facturacion', 'Facturación'],
];

// ---------- General ----------
const formGeneral = useForm({
    nombre_negocio: str('nombre_negocio', 'Minimarket'),
    rfc_negocio: str('rfc_negocio'), telefono_negocio: str('telefono_negocio'), direccion_negocio: str('direccion_negocio'),
    moneda_simbolo: str('moneda_simbolo', 'Bs'), moneda_posicion: str('moneda_posicion', 'antes'),
    moneda_decimales: Number(str('moneda_decimales', '2')),
    metodo_costeo: str('metodo_costeo', 'ultimo_costo'),
    alerta_vencimiento_meses: Number(str('alerta_vencimiento_meses', '1')),
    pantalla_cliente_fit_mode: str('pantalla_cliente_fit_mode', 'cover'),
    pantalla_cliente_panel_pos_h: str('pantalla_cliente_panel_pos_h', 'derecha'),
    pantalla_cliente_panel_pos_v: str('pantalla_cliente_panel_pos_v', 'abajo'),
    pin_administrativo: str('pin_administrativo'),
    habilitar_vencimientos: bool(str('habilitar_vencimientos', '1')),
    habilitar_proveedores: bool(str('habilitar_proveedores', '1')),
    permitir_venta_sin_stock: bool(str('permitir_venta_sin_stock')),
    visor_imagen_habilitado: bool(str('visor_imagen_habilitado', '1')),
    pantalla_cliente_media_h: str('pantalla_cliente_media_h'),
    pantalla_cliente_media_v: str('pantalla_cliente_media_v'),
    media_h_file: null, media_v_file: null,
});
function guardarGeneral() {
    formGeneral.transform((d) => ({
        ...d,
        habilitar_vencimientos: d.habilitar_vencimientos ? '1' : '0',
        habilitar_proveedores: d.habilitar_proveedores ? '1' : '0',
        permitir_venta_sin_stock: d.permitir_venta_sin_stock ? '1' : '0',
        visor_imagen_habilitado: d.visor_imagen_habilitado ? '1' : '0',
    })).put('/configuracion/general', { forceFormData: true, preserveScroll: true });
}

// ---------- Impresora ----------
const formImpresora = useForm({
    ticket_ancho: str('ticket_ancho', '80'), ticket_encabezado: str('ticket_encabezado', 'Minimarket'),
    ticket_pie: str('ticket_pie', '¡Gracias por su compra!'), ticket_logo: str('ticket_logo'),
    mostrar_logo_ticket: bool(str('mostrar_logo_ticket', '1')),
    imprimir_cierre_auto: bool(str('imprimir_cierre_auto')),
    logo_file: null,
});
function guardarImpresora() {
    formImpresora.transform((d) => ({
        ...d,
        mostrar_logo_ticket: d.mostrar_logo_ticket ? '1' : '0',
        imprimir_cierre_auto: d.imprimir_cierre_auto ? '1' : '0',
    })).put('/configuracion/impresora', { forceFormData: true, preserveScroll: true });
}

// ---------- Cajeros ----------
const mostrarCajero = ref(false);
const formCajero = useForm({ id: null, nombre: '', usuario: '', password: '', rol: 'cajero', sucursal_id: '', permisos: [] });
function parsePermisos(raw) {
    if (Array.isArray(raw)) return raw;
    try { const p = JSON.parse(raw || '[]'); return Array.isArray(p) ? p : []; } catch (_) { return []; }
}
function abrirNuevoCajero() {
    formCajero.reset();
    Object.assign(formCajero, { id: null, rol: 'cajero', sucursal_id: '', permisos: [] });
    mostrarCajero.value = true;
}
function abrirEdicionCajero(u) {
    Object.assign(formCajero, {
        id: u.id, nombre: u.nombre, usuario: u.usuario, password: '', rol: u.rol,
        sucursal_id: u.sucursal_id ?? '', permisos: parsePermisos(u.permisos),
    });
    mostrarCajero.value = true;
}
function guardarCajero() {
    const opts = { preserveScroll: true, onSuccess: () => { mostrarCajero.value = false; } };
    if (formCajero.id) formCajero.put(`/configuracion/cajeros/${formCajero.id}`, opts);
    else formCajero.post('/configuracion/cajeros', opts);
}

// ---------- Pagos QR ----------
const formQr = useForm({
    qr_habilitado: bool(str('qr_habilitado', '1')),
    qr_simulado: bool(str('qr_simulado', '1')),
    qr_voz_alerta: bool(str('qr_voz_alerta', '1')),
    qr_bip_alerta: bool(str('qr_bip_alerta', '1')),
    qr_tipo_preferido: str('qr_tipo_preferido', 'dinamico'),
    qr_username: str('qr_username'), qr_password: str('qr_password'),
    qr_cuenta: str('qr_cuenta'), qr_apikey: str('qr_apikey'),
    qr_moneda: str('qr_moneda', 'BOB'), qr_branch_code: str('qr_branch_code'),
});
function guardarQr() {
    formQr.transform((d) => ({
        ...d,
        qr_habilitado: d.qr_habilitado ? '1' : '0', qr_simulado: d.qr_simulado ? '1' : '0',
        qr_voz_alerta: d.qr_voz_alerta ? '1' : '0', qr_bip_alerta: d.qr_bip_alerta ? '1' : '0',
    })).put('/configuracion/pagos-qr', { preserveScroll: true });
}
const qrEstaticoImg = ref('');
watch(() => props.config.qr_estatico_payload, async (payload) => {
    if (payload) {
        try { qrEstaticoImg.value = await QRCode.toDataURL(payload, { width: 320, margin: 1 }); } catch (_) {}
    }
}, { immediate: true });

// ---------- Puntos / Facturación / Báscula / Datos ----------
const formPuntos = useForm({
    habilitar_puntos: bool(str('habilitar_puntos', '1')),
    puntos_por_monto: str('puntos_por_monto', '100'), puntos_otorgados: str('puntos_otorgados', '1'),
    valor_punto: str('valor_punto', '1'), tipo_descuento_punto: str('tipo_descuento_punto', 'monto'),
});
const formFacturacion = useForm({ iva_porcentaje: str('iva_porcentaje', '13') });
const formBascula = useForm({
    bascula_habilitada: bool(str('bascula_habilitada')),
    bascula_modelo: str('bascula_modelo'), bascula_puerto: str('bascula_puerto', 'usb'),
    bascula_etiquetas_prefijo: str('bascula_etiquetas_prefijo', '20'),
    bascula_etiquetas_tipo: str('bascula_etiquetas_tipo', 'precio'),
});
const formDatos = useForm({
    mostrar_todo_el_catalogo: bool(str('mostrar_todo_el_catalogo', '1')),
    sincronizar_productos_nuevas_sucursales: bool(str('sincronizar_productos_nuevas_sucursales', '1')),
});
const formReiniciar = useForm({ motivo_reset: '' });
const formLimpiar = useForm({ pin_confirmacion: '' });
const formBorrar = useForm({ pin_confirmacion: '', confirm_text: '' });
const { confirmar } = useConfirm();

async function sincronizarCatalogo() {
    const ok = await confirmar({
        titulo: 'Sincronizar catálogo',
        mensaje: '¿Sincronizar el catálogo a todas las sucursales ahora?',
        textoConfirmar: 'Sí, sincronizar',
        tono: 'danger',
    });
    if (ok) router.post('/configuracion/sincronizar', {}, { preserveScroll: true });
}

async function reiniciarInventario() {
    const ok = await confirmar({
        titulo: 'Reiniciar inventario',
        mensaje: '¿Reiniciar el inventario a 0 en esta sucursal?',
        textoConfirmar: 'Sí, reiniciar',
        tono: 'danger',
    });
    if (ok) formReiniciar.post('/configuracion/reiniciar-inventario', { preserveScroll: true });
}

async function limpiarSistema() {
    const ok = await confirmar({
        titulo: 'Limpiar sistema',
        mensaje: '¿Limpiar el sistema conservando el catálogo? Se eliminan ventas, compras, caja e historial.',
        textoConfirmar: 'Sí, limpiar sistema',
        tono: 'danger',
    });
    if (ok) formLimpiar.post('/configuracion/limpiar');
}

async function borrarTodo() {
    const ok = await confirmar({
        titulo: 'Borrar todos los datos',
        mensaje: '¿BORRAR TODOS LOS DATOS? Esta acción es irreversible.',
        textoConfirmar: 'Sí, borrar todo',
        tono: 'danger',
    });
    if (ok) formBorrar.post('/configuracion/borrar-todo');
}

// ---------- Categorías de gasto ----------
const nuevaCategoria = useForm({ nombre: '' });
const editCategoria = ref({});
onMounted(() => {
    props.categoriasGasto.forEach((c) => { editCategoria.value[c.id] = c.nombre; });
});
</script>

<template>
    <div>
        <div class="mb-5 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <h1 class="text-xl font-bold uppercase tracking-wide">Configuración</h1>
            <p class="text-sm text-blue-100">Configurando sucursal: {{ props.sucursalActual ?? '—' }}</p>
        </div>

        <div class="mb-4 flex flex-wrap gap-2">
            <Link v-for="[k, label] in tabs" :key="k" :href="`/configuracion?tab=${k}`"
                class="rounded-xl border border-slate-600 px-3 py-2 text-sm font-bold" :class="tabCls(k)">{{ label }}</Link>
        </div>

        <!-- GENERAL -->
        <form v-if="props.tab === 'general'" @submit.prevent="guardarGeneral" class="space-y-5">
            <section :class="cardCls">
                <h3 class="mb-3 font-semibold">Datos del Negocio</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label :class="lblCls">Nombre del negocio</label><input v-model="formGeneral.nombre_negocio" type="text" :class="inputCls"></div>
                    <div><label :class="lblCls">NIT/CI</label><input v-model="formGeneral.rfc_negocio" type="text" :class="inputCls"></div>
                    <div><label :class="lblCls">Celular</label><input v-model="formGeneral.telefono_negocio" type="text" :class="inputCls"></div>
                    <div><label :class="lblCls">Dirección</label><input v-model="formGeneral.direccion_negocio" type="text" :class="inputCls"></div>
                </div>
                <h3 class="mb-3 mt-5 font-semibold">Moneda</h3>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label :class="lblCls">Símbolo</label><input v-model="formGeneral.moneda_simbolo" type="text" :class="inputCls"></div>
                    <div><label :class="lblCls">Posición</label><select v-model="formGeneral.moneda_posicion" :class="inputCls"><option value="antes">Antes ($100)</option><option value="despues">Después (100$)</option></select></div>
                    <div><label :class="lblCls">Decimales</label><input v-model="formGeneral.moneda_decimales" type="number" min="0" max="4" :class="inputCls"></div>
                </div>
            </section>

            <section :class="cardCls">
                <h3 class="mb-2 font-semibold">Inventario y Productos</h3>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Rastreo de Vencimiento (lotes)</b><br><span class="text-sm text-slate-400">Controla lotes y fechas de caducidad (FEFO).</span></span><input v-model="formGeneral.habilitar_vencimientos" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Habilitar Proveedores y Órdenes de Compra</b></span><input v-model="formGeneral.habilitar_proveedores" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div><label :class="lblCls">Método de Costeo</label><select v-model="formGeneral.metodo_costeo" :class="inputCls"><option value="ultimo_costo">Último Costo</option><option value="costo_promedio">Costo Promedio</option></select></div>
                    <div><label :class="lblCls">Alerta Próximos a Vencer</label><select v-model="formGeneral.alerta_vencimiento_meses" :class="inputCls"><option :value="1">1 Mes (30 días)</option><option :value="3">3 Meses (90 días)</option><option :value="6">6 Meses (180 días)</option></select></div>
                </div>
                <label class="flex items-center justify-between gap-4 py-2.5"><span><b>Permitir Ventas sin Stock</b><br><span class="text-sm text-slate-400">Si se desactiva, no se podrá vender productos con stock cero.</span></span><input v-model="formGeneral.permitir_venta_sin_stock" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
            </section>

            <section :class="cardCls">
                <h3 class="mb-2 font-semibold">Interfaz de Venta y Pantalla del Cliente</h3>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Habilitar Visor de Imagen</b></span><input v-model="formGeneral.visor_imagen_habilitado" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div><label :class="lblCls">Media Horizontal (Monitor)</label><input type="file" accept="image/*" :class="inputCls" @change="formGeneral.media_h_file = $event.target.files[0] ?? null"><img v-if="formGeneral.pantalla_cliente_media_h" :src="formGeneral.pantalla_cliente_media_h" class="mt-2 max-h-16 rounded-lg" alt=""></div>
                    <div><label :class="lblCls">Media Vertical (Tablet)</label><input type="file" accept="image/*" :class="inputCls" @change="formGeneral.media_v_file = $event.target.files[0] ?? null"><img v-if="formGeneral.pantalla_cliente_media_v" :src="formGeneral.pantalla_cliente_media_v" class="mt-2 max-h-16 rounded-lg" alt=""></div>
                    <div><label :class="lblCls">Ajuste de Media (Fit)</label><select v-model="formGeneral.pantalla_cliente_fit_mode" :class="inputCls"><option value="cover">Cover</option><option value="contain">Contain</option><option value="fill">Fill</option></select></div>
                    <div><label :class="lblCls">Panel Horizontal (POS)</label><select v-model="formGeneral.pantalla_cliente_panel_pos_h" :class="inputCls"><option value="izquierda">Izquierda</option><option value="derecha">Derecha</option></select></div>
                    <div><label :class="lblCls">Panel Vertical (POS)</label><select v-model="formGeneral.pantalla_cliente_panel_pos_v" :class="inputCls"><option value="abajo">Abajo</option><option value="arriba">Arriba</option></select></div>
                </div>
            </section>

            <section :class="cardCls">
                <h3 class="mb-3 font-semibold">Seguridad</h3>
                <div class="max-w-xs"><label :class="lblCls">PIN Administrativo</label><input v-model="formGeneral.pin_administrativo" type="text" :class="inputCls">
                <p class="mt-1 text-xs text-slate-400">Autoriza operaciones sensibles (cancelar ventas, limpieza). Demo: 1234 — cámbialo.</p></div>
                <button type="submit" :disabled="formGeneral.processing" class="mt-4 rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar Configuración</button>
            </section>
        </form>

        <!-- IMPRESORA -->
        <form v-else-if="props.tab === 'impresora'" @submit.prevent="guardarImpresora" :class="cardCls">
            <h3 class="mb-3 font-semibold">Configuración de Tickets</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label :class="lblCls">Ancho de ticket (mm)</label><select v-model="formImpresora.ticket_ancho" :class="inputCls"><option value="58">58mm</option><option value="80">80mm</option></select></div>
                <div><label :class="lblCls">Encabezado del ticket</label><input v-model="formImpresora.ticket_encabezado" type="text" :class="inputCls"></div>
                <div><label :class="lblCls">Pie del ticket</label><input v-model="formImpresora.ticket_pie" type="text" :class="inputCls"></div>
                <div><label :class="lblCls">Logo del Ticket</label>
                    <input type="file" accept="image/*" :class="inputCls" @change="formImpresora.logo_file = $event.target.files[0] ?? null">
                    <span class="text-xs text-slate-400">Recomendado: 600×200px. Máx 800px.</span>
                    <img v-if="formImpresora.ticket_logo" :src="formImpresora.ticket_logo" class="mt-2 max-h-16 rounded-lg bg-white p-1" alt="">
                </div>
            </div>
            <label class="mt-3 flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Mostrar logo en el ticket</b></span><input v-model="formImpresora.mostrar_logo_ticket" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
            <label class="flex items-center justify-between gap-4 py-2.5"><span><b>Imprimir cierre de caja automáticamente</b><br><span class="text-sm text-slate-400">Genera la impresión de 80mm al cerrar el turno.</span></span><input v-model="formImpresora.imprimir_cierre_auto" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
            <button type="submit" :disabled="formImpresora.processing" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar</button>
        </form>

        <!-- CAJEROS -->
        <div v-else-if="props.tab === 'cajeros'">
            <div class="mb-3"><button type="button" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white" @click="abrirNuevoCajero">+ Nuevo Cajero</button></div>
            <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-slate-800">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-3 py-2">Nombre</th><th class="px-3 py-2">Usuario</th><th class="px-3 py-2">Rol</th><th class="px-3 py-2">Sucursal</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody>
                        <tr v-for="u in props.usuarios" :key="u.id" class="border-b border-slate-700">
                            <td class="px-3 py-2 font-semibold">{{ u.nombre }}</td><td class="px-3 py-2">{{ u.usuario }}</td>
                            <td class="px-3 py-2"><span class="rounded px-2 py-0.5 text-xs font-bold text-white" :class="u.rol === 'admin' ? 'bg-blue-600' : 'bg-slate-500'">{{ u.rol === 'admin' ? 'Admin' : 'Cajero' }}</span></td>
                            <td class="px-3 py-2">{{ u.sucursal_nombre || 'Todas' }}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="Number(u.activo) ? 'bg-emerald-600' : 'bg-slate-500'">{{ Number(u.activo) ? 'Activo' : 'Inactivo' }}</span></td>
                            <td class="whitespace-nowrap px-3 py-2">
                                <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="abrirEdicionCajero(u)">✏️</button>
                                <Link v-if="Number(u.activo)" :href="`/configuracion/cajeros/${u.id}`" method="delete" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Desactivar este usuario?') || $event.preventDefault()">✕</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="mostrarCajero" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrarCajero = false">
                <div class="my-6 w-full max-w-2xl rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                    <h3 class="mb-3 text-lg font-semibold">{{ formCajero.id ? 'Editar Usuario' : 'Nuevo Cajero' }}</h3>
                    <form @submit.prevent="guardarCajero">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label :class="lblCls">Nombre *</label><input v-model="formCajero.nombre" type="text" required :class="inputCls"></div>
                            <div><label :class="lblCls">Usuario *</label><input v-model="formCajero.usuario" type="text" required :class="inputCls"></div>
                            <div><label :class="lblCls">Contraseña <span class="normal-case text-slate-400">(vacío = mantener al editar)</span></label><input v-model="formCajero.password" type="password" :class="inputCls"></div>
                            <div><label :class="lblCls">Rol</label><select v-model="formCajero.rol" :class="inputCls"><option value="cajero">Cajero</option><option value="admin">Administrador</option></select></div>
                            <div><label :class="lblCls">Sucursal</label>
                                <select v-model="formCajero.sucursal_id" :class="inputCls"><option value="">Ninguna (todas)</option><option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option></select></div>
                        </div>
                        <div v-if="formCajero.rol !== 'admin'" class="mt-4">
                            <h4 class="mb-1 font-semibold">Permisos Detallados</h4>
                            <p class="mb-2 text-xs text-slate-400">Los administradores tienen acceso total automáticamente.</p>
                            <div class="grid gap-1.5 sm:grid-cols-3">
                                <label v-for="(label, k) in props.permisosCatalogo" :key="k" class="flex items-center gap-2 text-sm">
                                    <input v-model="formCajero.permisos" type="checkbox" :value="k" class="h-4 w-4 accent-blue-500"> {{ label }}
                                </label>
                            </div>
                        </div>
                        <div class="mt-4 flex justify-end gap-2">
                            <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrarCajero = false">Cancelar</button>
                            <button type="submit" :disabled="formCajero.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- SUCURSALES -->
        <div v-else-if="props.tab === 'sucursales'" class="rounded-2xl border border-slate-700 bg-slate-800 p-5">
            <p class="text-slate-300">La gestión de sucursales vive en su propio módulo:</p>
            <Link href="/sucursales" class="mt-3 inline-block rounded-xl bg-blue-600 px-4 py-2.5 font-bold text-white">🏢 Ir a Sucursales →</Link>
        </div>

        <!-- PAGOS QR -->
        <div v-else-if="props.tab === 'pagos_qr'" class="space-y-5">
            <form @submit.prevent="guardarQr" :class="cardCls">
                <h3 class="mb-1 font-semibold">Pagos QR - Banco Económico</h3>
                <p class="mb-3 text-sm text-slate-400">Credenciales, modalidades y alertas para cobros con QR. En local funciona en <b>modo simulado</b> salvo credenciales reales.</p>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Habilitar pagos con código QR en esta sucursal</b></span><input v-model="formQr.qr_habilitado" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Modo simulado local (demo)</b><br><span class="text-sm text-slate-400">Permite aprobar QR sin banco para pruebas</span></span><input v-model="formQr.qr_simulado" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <div class="mt-3 flex flex-col gap-2 text-sm">
                    <label><input v-model="formQr.qr_tipo_preferido" type="radio" value="dinamico" class="accent-blue-500"> <b>QR Dinámico</b> — único por venta con el monto exacto. Expiración inmediata.</label>
                    <label><input v-model="formQr.qr_tipo_preferido" type="radio" value="estatico" class="accent-blue-500"> <b>QR Estático</b> — fijo de sucursal, reutilizable (1 año).</label>
                </div>
                <h3 class="mb-2 mt-4 font-semibold">Alertas y Notificaciones Sonoras</h3>
                <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Alerta de Voz (Text-to-Speech)</b><br><span class="text-sm text-slate-400">Anuncia el monto recibido al confirmar el pago.</span></span><input v-model="formQr.qr_voz_alerta" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <label class="flex items-center justify-between gap-4 py-2.5"><span><b>Alarma Sonora (Bip)</b></span><input v-model="formQr.qr_bip_alerta" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                <h3 class="mb-2 mt-3 font-semibold">Credenciales de la API</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label :class="lblCls">Usuario del banco</label><input v-model="formQr.qr_username" type="text" autocomplete="off" :class="inputCls"></div>
                    <div><label :class="lblCls">Contraseña del banco</label><input v-model="formQr.qr_password" type="password" autocomplete="off" :class="inputCls"></div>
                    <div><label :class="lblCls">Número de cuenta</label><input v-model="formQr.qr_cuenta" type="text" :class="inputCls"></div>
                    <div><label :class="lblCls">API Key</label><input v-model="formQr.qr_apikey" type="text" autocomplete="off" :class="inputCls"></div>
                    <div><label :class="lblCls">Moneda</label><select v-model="formQr.qr_moneda" :class="inputCls"><option value="BOB">BOB (Bolivianos)</option><option value="USD">USD (Dólares)</option></select></div>
                    <div><label :class="lblCls">Código de sucursal (opcional)</label><input v-model="formQr.qr_branch_code" type="text" :class="inputCls"></div>
                </div>
                <button type="submit" :disabled="formQr.processing" class="mt-4 rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar Configuración QR</button>
            </form>

            <section :class="cardCls">
                <h3 class="mb-2 font-semibold">QR Estático de Sucursal</h3>
                <p class="mb-3 text-sm text-slate-400">Código reutilizable para exhibir en caja (vigencia 1 año).</p>
                <template v-if="props.config.qr_estatico_payload">
                    <div class="mb-3 rounded-xl border border-emerald-600 bg-emerald-500/10 p-3 text-sm text-emerald-300">
                        QR Estático Activo · Válido hasta: {{ props.config.qr_estatico_vigencia || '—' }}<br>
                        <span class="text-xs">{{ props.config.qr_estatico_payload }}</span>
                    </div>
                    <div id="ticketPrint" class="mx-auto w-[80mm] bg-white p-4 text-center text-slate-900">
                        <div class="font-extrabold">{{ props.config.nombre_negocio || 'Minimarket' }}</div>
                        <img v-if="qrEstaticoImg" :src="qrEstaticoImg" class="mx-auto my-2 w-[55mm]" alt="QR">
                        <div>Escanea para pagar</div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold" @click="window.print()">🖨 Imprimir Afiche QR</button>
                        <a v-if="qrEstaticoImg" :href="qrEstaticoImg" download="qr-estatico.png" class="rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold">⬇ Descargar QR (.PNG)</a>
                    </div>
                </template>
                <form v-else @submit.prevent="router.post('/configuracion/pagos-qr/estatico', {}, { preserveScroll: true })">
                    <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white">Generar / Renovar QR Estático</button>
                </form>
            </section>
        </div>

        <!-- PUNTOS -->
        <form v-else-if="props.tab === 'puntos'" @submit.prevent="formPuntos.transform((d) => ({ ...d, habilitar_puntos: d.habilitar_puntos ? '1' : '0' })).put('/configuracion/puntos', { preserveScroll: true })" :class="cardCls">
            <h3 class="mb-1 font-semibold">Programa de Lealtad (Puntos)</h3>
            <p class="mb-3 text-sm text-slate-400">Cómo los clientes ganan y canjean puntos por sus compras.</p>
            <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Habilitar sistema de puntos para clientes</b></span><input v-model="formPuntos.habilitar_puntos" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
            <h4 class="mb-2 mt-4 font-semibold">Ganancia de Puntos</h4>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label :class="lblCls">Por cada (Monto de venta) Bs</label><input v-model="formPuntos.puntos_por_monto" type="number" step="any" min="1" :class="inputCls"></div>
                <div><label :class="lblCls">El cliente gana (Puntos)</label><input v-model="formPuntos.puntos_otorgados" type="number" min="0" :class="inputCls"></div>
            </div>
            <p class="mt-1 text-xs text-slate-400">Ejemplo: por cada 100 Bs de compra, el cliente recibe 1 punto.</p>
            <h4 class="mb-2 mt-4 font-semibold">Valor de Canje</h4>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label :class="lblCls">Cada punto vale (Bs)</label><input v-model="formPuntos.valor_punto" type="number" step="any" min="0" :class="inputCls"></div>
                <div><label :class="lblCls">Tipo de Descuento</label><select v-model="formPuntos.tipo_descuento_punto" :class="inputCls"><option value="monto">Monto Fijo (Dinero)</option><option value="porcentaje">Porcentaje (%)</option></select></div>
            </div>
            <p class="mt-2 text-xs text-slate-400">Nota: los puntos no se aplican al cliente “Público General” sin asignar.</p>
            <button type="submit" :disabled="formPuntos.processing" class="mt-4 rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar Configuración de Puntos</button>
        </form>

        <!-- CATEGORÍAS DE GASTO -->
        <div v-else-if="props.tab === 'gastos'" :class="cardCls">
            <h3 class="mb-1 font-semibold">Categorías de Gastos</h3>
            <p class="mb-3 text-sm text-slate-400">Gestiona las categorías para clasificar tus gastos operativos.</p>
            <form class="mb-4 flex gap-2" @submit.prevent="nuevaCategoria.post('/configuracion/categorias-gasto', { preserveScroll: true, onSuccess: () => nuevaCategoria.reset() })">
                <input v-model="nuevaCategoria.nombre" type="text" required placeholder="Nombre de la categoría" class="max-w-xs flex-1 rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100">
                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2.5 font-bold text-white">+ Nueva Categoría</button>
            </form>
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-slate-700 text-xs uppercase text-slate-400"><th class="px-2 py-2">ID</th><th class="px-2 py-2">Nombre de la Categoría</th><th class="px-2 py-2">Acciones</th></tr></thead>
                <tbody>
                    <tr v-for="c in props.categoriasGasto" :key="c.id" class="border-b border-slate-700">
                        <td class="px-2 py-2">{{ c.id }}</td>
                        <td class="px-2 py-2"><input v-model="editCategoria[c.id]" type="text" class="w-64 rounded-lg border border-slate-600 bg-slate-900 px-2 py-1.5 text-slate-100"></td>
                        <td class="px-2 py-2 whitespace-nowrap">
                            <button type="button" class="rounded-lg border border-slate-600 px-2 py-1 text-xs font-bold" @click="router.put(`/configuracion/categorias-gasto/${c.id}`, { nombre: editCategoria[c.id] }, { preserveScroll: true })">Guardar</button>
                            <Link :href="`/configuracion/categorias-gasto/${c.id}`" method="delete" as="button" class="ml-1 rounded-lg bg-red-600 px-2 py-1 text-xs font-bold text-white" @click="confirm('¿Eliminar esta categoría?') || $event.preventDefault()">✕</Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- BÁSCULA -->
        <form v-else-if="props.tab === 'bascula'" @submit.prevent="formBascula.transform((d) => ({ ...d, bascula_habilitada: d.bascula_habilitada ? '1' : '0' })).put('/configuracion/bascula', { preserveScroll: true })" :class="cardCls">
            <h3 class="mb-1 font-semibold">Báscula conectada a la computadora</h3>
            <p class="mb-3 text-sm text-slate-400">Controla básculas electrónicas por puerto serial o USB. La lectura en vivo requiere WebSerial (Chrome/Edge) en el equipo de caja y el hardware (Fase 6); hoy los datos quedan guardados.</p>
            <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Tengo conectada una báscula a mi computadora</b></span><input v-model="formBascula.bascula_habilitada" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div><label :class="lblCls">Modelo de la báscula</label>
                    <select v-model="formBascula.bascula_modelo" :class="inputCls">
                        <option value="">— Seleccionar modelo —</option>
                        <option v-for="m in ['Torrey MFQ', 'Torrey PCR', 'Lexus', 'Dibatec', 'CAS', 'Genérica (Serial/USB)']" :key="m" :value="m">{{ m }}</option>
                    </select></div>
                <div><label :class="lblCls">Puerto</label>
                    <select v-model="formBascula.bascula_puerto" :class="inputCls">
                        <option value="usb">Puerto USB (Auto-detectar)</option>
                        <option v-for="com in ['COM1', 'COM2', 'COM3', 'COM4']" :key="com" :value="com">Puerto Serial ({{ com }})</option>
                    </select></div>
                <div><label :class="lblCls">Etiquetas: prefijo del código</label><input v-model="formBascula.bascula_etiquetas_prefijo" type="text" :class="inputCls"></div>
            </div>
            <div class="mt-3 flex flex-col gap-2 text-sm">
                <label><input v-model="formBascula.bascula_etiquetas_tipo" type="radio" value="precio" class="accent-blue-500"> Mi báscula imprime etiquetas con el <b>precio</b> en el código.</label>
                <label><input v-model="formBascula.bascula_etiquetas_tipo" type="radio" value="peso" class="accent-blue-500"> Mi báscula imprime etiquetas con el <b>peso</b> en el código.</label>
            </div>
            <button type="submit" :disabled="formBascula.processing" class="mt-4 rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar Configuración de Báscula</button>
        </form>

        <!-- DATOS -->
        <div v-else-if="props.tab === 'datos'" class="space-y-5">
            <section :class="cardCls">
                <h3 class="mb-2 font-semibold">Sincronización de Sucursales</h3>
                <form @submit.prevent="formDatos.transform((d) => ({ ...d, mostrar_todo_el_catalogo: d.mostrar_todo_el_catalogo ? '1' : '0', sincronizar_productos_nuevas_sucursales: d.sincronizar_productos_nuevas_sucursales ? '1' : '0' })).put('/configuracion/datos', { preserveScroll: true })">
                    <label class="flex items-center justify-between gap-4 border-b border-slate-700 py-2.5"><span><b>Mostrar catálogo global</b><br><span class="text-sm text-slate-400">Ver todos los productos aunque tengan 0 en esta sucursal.</span></span><input v-model="formDatos.mostrar_todo_el_catalogo" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                    <label class="flex items-center justify-between gap-4 py-2.5"><span><b>Sincronizar automáticamente nuevos productos</b><br><span class="text-sm text-slate-400">Al crear una sucursal se le asigna todo el catálogo (stock 0).</span></span><input v-model="formDatos.sincronizar_productos_nuevas_sucursales" type="checkbox" class="h-5 w-5 accent-emerald-500"></label>
                    <button type="submit" :disabled="formDatos.processing" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold disabled:opacity-60">Guardar Preferencia</button>
                </form>
                <hr class="my-4 border-slate-700">
                <h4 class="mb-2 font-semibold">Acciones Manuales</h4>
                <form @submit.prevent="sincronizarCatalogo">
                    <button type="submit" class="rounded-lg border border-slate-600 px-3 py-2 text-sm font-bold">↥ Sincronizar catálogo a todas las sucursales ahora</button>
                    <span class="ml-2 text-xs text-slate-400">Crea los productos faltantes en cada sucursal con stock 0.</span>
                </form>
            </section>

            <section :class="cardCls">
                <h3 class="mb-1 font-semibold">Reinicio de Inventario</h3>
                <p class="mb-3 text-sm text-slate-400">Deja en <b>CERO</b> el stock de todos los productos de esta sucursal (con asiento en Kardex).</p>
                <form @submit.prevent="reiniciarInventario">
                    <div class="max-w-sm"><label :class="lblCls">Motivo del reinicio</label><input v-model="formReiniciar.motivo_reset" type="text" placeholder="Motivo" :class="inputCls"></div>
                    <button type="submit" :disabled="formReiniciar.processing" class="mt-3 rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Reiniciar Inventario a 0 (Sucursal Actual)</button>
                </form>
            </section>

            <section :class="cardCls">
                <h3 class="mb-1 font-semibold">Limpieza para Producción</h3>
                <p class="mb-3 text-sm text-slate-400">Ideal al terminar las pruebas: conserva productos/clientes/proveedores/precios/configuración y elimina ventas, compras, caja e historial (stock a 0).</p>
                <form @submit.prevent="limpiarSistema">
                    <div class="max-w-xs"><label :class="lblCls">PIN Administrativo</label><input v-model="formLimpiar.pin_confirmacion" type="password" required :class="inputCls"><p v-if="formLimpiar.errors.pin_confirmacion" class="mt-1 text-sm text-red-400">{{ formLimpiar.errors.pin_confirmacion }}</p></div>
                    <button type="submit" :disabled="formLimpiar.processing" class="mt-3 rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">LIMPIAR SISTEMA CONSERVANDO CATÁLOGO</button>
                </form>
            </section>

            <section class="rounded-2xl border border-red-600 bg-slate-800 p-5">
                <h3 class="mb-1 font-semibold text-red-400">Limpiar Sistema (Borrado Total)</h3>
                <p class="mb-3 text-sm text-slate-400">Elimina <b>todos</b> los datos del negocio (productos, clientes, proveedores, ventas, compras, caja e historial). Se conservan sucursales, usuarios y configuración. Irreversible.</p>
                <form @submit.prevent="borrarTodo">
                    <div class="grid max-w-xl gap-3 sm:grid-cols-2">
                        <div><label :class="lblCls">PIN Administrativo</label><input v-model="formBorrar.pin_confirmacion" type="password" required :class="inputCls"></div>
                        <div><label :class="lblCls">Escribe BORRAR para confirmar</label><input v-model="formBorrar.confirm_text" type="text" required placeholder="BORRAR" autocomplete="off" :class="inputCls"></div>
                    </div>
                    <p v-if="formBorrar.errors.pin_confirmacion" class="mt-2 text-sm text-red-400">{{ formBorrar.errors.pin_confirmacion }}</p>
                    <p v-if="formBorrar.errors.confirm_text" class="mt-1 text-sm text-red-400">{{ formBorrar.errors.confirm_text }}</p>
                    <button type="submit" :disabled="formBorrar.processing" class="mt-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">BORRAR TODOS LOS DATOS Y LIMPIAR SISTEMA</button>
                </form>
            </section>
        </div>

        <!-- FACTURACIÓN -->
        <form v-else-if="props.tab === 'facturacion'" @submit.prevent="formFacturacion.put('/configuracion/facturacion', { preserveScroll: true })" :class="cardCls">
            <h3 class="mb-1 font-semibold">Configuración de Facturación e Impuestos</h3>
            <p class="mb-3 text-sm text-slate-400">Porcentaje de IVA para aplicarlo manualmente a las ventas cuando sea requerido. <b>Nota:</b> v1 no emite facturación electrónica SIAT; los tickets son documentos internos.</p>
            <div class="max-w-xs"><label :class="lblCls">Porcentaje de IVA (%)</label><input v-model="formFacturacion.iva_porcentaje" type="number" step="any" min="0" max="100" :class="inputCls"></div>
            <button type="submit" :disabled="formFacturacion.processing" class="mt-4 rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white disabled:opacity-60">Guardar Configuración</button>
        </form>

        <style>
            @media print {
                body * { visibility: hidden; }
                #ticketPrint, #ticketPrint * { visibility: visible; }
                #ticketPrint { position: absolute; left: 0; top: 0; width: 80mm; }
            }
        </style>
    </div>
</template>
