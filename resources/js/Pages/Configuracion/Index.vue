<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Download, Pencil, Plus, Printer, RefreshCw, Settings, Trash2 } from '@lucide/vue';
import QRCode from 'qrcode';
import { computed, onMounted, ref, watch } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppRadioGroup from '../../Components/ui/AppRadioGroup.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppSwitch from '../../Components/ui/AppSwitch.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { IP_BALANZA, usaServidor } from '../../lib/balanza';
import { useConfirm } from '../../lib/useConfirm';
import { useUiStore } from '../../stores/ui';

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

const bool = (v) => v === '1' || v === true || v === 'on';
const str = (k, def = '') => props.config[k] ?? def;
const { confirmar } = useConfirm();
const ui = useUiStore();

function avisarErrores(errors) {
    const mensaje = Object.values(errors ?? {}).find((v) => typeof v === 'string' && v.trim());
    if (mensaje) ui.error(mensaje);
}

function imprimir() {
    window.print();
}

const tabs = [
    { value: 'general', label: 'General', href: '/configuracion?tab=general' },
    { value: 'impresora', label: 'Impresora', href: '/configuracion?tab=impresora' },
    { value: 'cajeros', label: 'Cajeros', href: '/configuracion?tab=cajeros' },
    { value: 'sucursales', label: 'Sucursales', href: '/configuracion?tab=sucursales' },
    { value: 'pagos_qr', label: 'Pagos QR', href: '/configuracion?tab=pagos_qr' },
    { value: 'puntos', label: 'Sistema de puntos', href: '/configuracion?tab=puntos' },
    { value: 'gastos', label: 'Cat. gastos', href: '/configuracion?tab=gastos' },
    { value: 'bascula', label: 'Báscula', href: '/configuracion?tab=bascula' },
    { value: 'datos', label: 'Datos', href: '/configuracion?tab=datos' },
    { value: 'facturacion', label: 'Facturación', href: '/configuracion?tab=facturacion' },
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
        _method: 'put',
        habilitar_vencimientos: d.habilitar_vencimientos ? '1' : '0',
        habilitar_proveedores: d.habilitar_proveedores ? '1' : '0',
        permitir_venta_sin_stock: d.permitir_venta_sin_stock ? '1' : '0',
        visor_imagen_habilitado: d.visor_imagen_habilitado ? '1' : '0',
    })).post('/configuracion/general', { forceFormData: true, preserveScroll: true, onError: avisarErrores });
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
        _method: 'put',
        mostrar_logo_ticket: d.mostrar_logo_ticket ? '1' : '0',
        imprimir_cierre_auto: d.imprimir_cierre_auto ? '1' : '0',
    })).post('/configuracion/impresora', { forceFormData: true, preserveScroll: true, onError: avisarErrores });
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
function alternarPermiso(k, valor) {
    const lista = [...formCajero.permisos];
    if (valor && !lista.includes(k)) lista.push(k);
    if (!valor) {
        const i = lista.indexOf(k);
        if (i >= 0) lista.splice(i, 1);
    }
    formCajero.permisos = lista;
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
    pesaje_emision: bool(str('pesaje_emision')),
    bascula_ip: str('bascula_ip') || IP_BALANZA,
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

async function desactivarUsuario(u) {
    const ok = await confirmar({ titulo: 'Desactivar usuario', mensaje: '¿Desactivar este usuario?', textoConfirmar: 'Sí, desactivar', tono: 'danger' });
    if (ok) router.delete(`/configuracion/cajeros/${u.id}`);
}

// ---------- Categorías de gasto ----------
const nuevaCategoria = useForm({ nombre: '' });
const editCategoria = ref({});
onMounted(() => {
    props.categoriasGasto.forEach((c) => { editCategoria.value[c.id] = c.nombre; });
});

async function eliminarCategoria(c) {
    const ok = await confirmar({ titulo: 'Eliminar categoría', mensaje: '¿Eliminar esta categoría?', textoConfirmar: 'Sí, eliminar', tono: 'danger' });
    if (ok) router.delete(`/configuracion/categorias-gasto/${c.id}`);
}

const columnasCajeros = [
    { key: 'nombre', label: 'Nombre' }, { key: 'usuario', label: 'Usuario' },
    { key: 'rol', label: 'Rol' }, { key: 'sucursal', label: 'Sucursal' },
    { key: 'estado', label: 'Estado' }, { key: 'acciones', label: 'Acciones', align: 'right' },
];
const columnasCategorias = [
    { key: 'id', label: 'ID', width: '60px' }, { key: 'nombre', label: 'Nombre de la categoría' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader
            title="Configuración"
            :subtitle="`Configurando sucursal: ${props.sucursalActual ?? '—'}`"
            :icon="Settings"
        />

        <AppTabs mode="url" :model-value="props.tab" :tabs="tabs" />

        <!-- GENERAL -->
        <form v-if="props.tab === 'general'" class="form-stack" @submit.prevent="guardarGeneral">
            <section class="card">
                <h3 class="card-title">Datos del negocio</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Nombre del negocio" :error="formGeneral.errors.nombre_negocio">
                        <AppInput v-model="formGeneral.nombre_negocio" type="text" />
                    </AppField>
                    <AppField label="NIT/CI" :error="formGeneral.errors.rfc_negocio">
                        <AppInput v-model="formGeneral.rfc_negocio" type="text" />
                    </AppField>
                    <AppField label="Celular" :error="formGeneral.errors.telefono_negocio">
                        <AppInput v-model="formGeneral.telefono_negocio" type="text" inputmode="tel" />
                    </AppField>
                    <AppField label="Dirección" :error="formGeneral.errors.direccion_negocio">
                        <AppInput v-model="formGeneral.direccion_negocio" type="text" />
                    </AppField>
                </div>

                <h3 class="card-title mt-4">Moneda</h3>
                <div class="grid gap-3 sm:grid-cols-3">
                    <AppField label="Símbolo" :error="formGeneral.errors.moneda_simbolo"><AppInput v-model="formGeneral.moneda_simbolo" type="text" /></AppField>
                    <AppField label="Posición" :error="formGeneral.errors.moneda_posicion">
                        <AppSelect v-model="formGeneral.moneda_posicion">
                            <option value="antes">Antes ($100)</option><option value="despues">Después (100$)</option>
                        </AppSelect>
                    </AppField>
                    <AppField label="Decimales" :error="formGeneral.errors.moneda_decimales"><AppInput v-model="formGeneral.moneda_decimales" type="number" min="0" max="4" /></AppField>
                </div>
            </section>

            <section class="card">
                <h3 class="card-title">Inventario y productos</h3>
                <div class="switch-row">
                    <div><b>Rastreo de vencimiento (lotes)</b><p>Controla lotes y fechas de caducidad (FEFO).</p></div>
                    <AppSwitch v-model="formGeneral.habilitar_vencimientos" aria-label="Rastreo de vencimiento" />
                </div>
                <div class="switch-row">
                    <div><b>Habilitar proveedores y órdenes de compra</b></div>
                    <AppSwitch v-model="formGeneral.habilitar_proveedores" aria-label="Habilitar proveedores" />
                </div>
                <div class="grid gap-3 sm:grid-cols-2 mt-3">
                    <AppField label="Método de costeo" :error="formGeneral.errors.metodo_costeo">
                        <AppSelect v-model="formGeneral.metodo_costeo"><option value="ultimo_costo">Último costo</option><option value="costo_promedio">Costo promedio</option></AppSelect>
                    </AppField>
                    <AppField label="Alerta próximos a vencer" :error="formGeneral.errors.alerta_vencimiento_meses">
                        <AppSelect v-model="formGeneral.alerta_vencimiento_meses">
                            <option :value="1">1 mes (30 días)</option><option :value="3">3 meses (90 días)</option><option :value="6">6 meses (180 días)</option>
                        </AppSelect>
                    </AppField>
                </div>
                <div class="switch-row">
                    <div><b>Permitir ventas sin stock</b><p>Si se desactiva, no se podrá vender productos con stock cero.</p></div>
                    <AppSwitch v-model="formGeneral.permitir_venta_sin_stock" aria-label="Permitir ventas sin stock" />
                </div>
            </section>

            <section class="card">
                <h3 class="card-title">Interfaz de venta y pantalla del cliente</h3>
                <div class="switch-row">
                    <div><b>Habilitar visor de imagen</b></div>
                    <AppSwitch v-model="formGeneral.visor_imagen_habilitado" aria-label="Habilitar visor de imagen" />
                </div>
                <div class="grid gap-3 sm:grid-cols-2 mt-3">
                    <AppField label="Media horizontal (monitor)" :error="formGeneral.errors.media_h_file">
                        <AppInput type="file" accept="image/*" @change="formGeneral.media_h_file = $event.target.files[0] ?? null" />
                        <img v-if="formGeneral.pantalla_cliente_media_h" :src="formGeneral.pantalla_cliente_media_h" class="media-preview" alt="">
                    </AppField>
                    <AppField label="Media vertical (tablet)" :error="formGeneral.errors.media_v_file">
                        <AppInput type="file" accept="image/*" @change="formGeneral.media_v_file = $event.target.files[0] ?? null" />
                        <img v-if="formGeneral.pantalla_cliente_media_v" :src="formGeneral.pantalla_cliente_media_v" class="media-preview" alt="">
                    </AppField>
                    <AppField label="Ajuste de media (fit)" :error="formGeneral.errors.pantalla_cliente_fit_mode">
                        <AppSelect v-model="formGeneral.pantalla_cliente_fit_mode"><option value="cover">Cover</option><option value="contain">Contain</option><option value="fill">Fill</option></AppSelect>
                    </AppField>
                    <AppField label="Panel horizontal (POS)" :error="formGeneral.errors.pantalla_cliente_panel_pos_h">
                        <AppSelect v-model="formGeneral.pantalla_cliente_panel_pos_h"><option value="izquierda">Izquierda</option><option value="derecha">Derecha</option></AppSelect>
                    </AppField>
                    <AppField label="Panel vertical (POS)" :error="formGeneral.errors.pantalla_cliente_panel_pos_v">
                        <AppSelect v-model="formGeneral.pantalla_cliente_panel_pos_v"><option value="abajo">Abajo</option><option value="arriba">Arriba</option></AppSelect>
                    </AppField>
                </div>
            </section>

            <section class="card">
                <h3 class="card-title">Seguridad</h3>
                <AppField label="PIN administrativo" hint="Autoriza operaciones sensibles (cancelar ventas, limpieza). Demo: 1234 — cámbialo." class="max-w-xs" :error="formGeneral.errors.pin_administrativo">
                    <AppInput v-model="formGeneral.pin_administrativo" type="password" autocomplete="off" />
                </AppField>
                <div class="form-foot">
                    <AppButton type="submit" :loading="formGeneral.processing">Guardar configuración</AppButton>
                </div>
            </section>
        </form>

        <!-- IMPRESORA -->
        <form v-else-if="props.tab === 'impresora'" class="card" @submit.prevent="guardarImpresora">
            <h3 class="card-title">Configuración de tickets</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <AppField label="Ancho de ticket (mm)" :error="formImpresora.errors.ticket_ancho">
                    <AppSelect v-model="formImpresora.ticket_ancho"><option value="58">58 mm</option><option value="80">80 mm</option></AppSelect>
                </AppField>
                <AppField label="Encabezado del ticket" :error="formImpresora.errors.ticket_encabezado">
                    <AppInput v-model="formImpresora.ticket_encabezado" type="text" />
                </AppField>
                <AppField label="Pie del ticket" :error="formImpresora.errors.ticket_pie">
                    <AppInput v-model="formImpresora.ticket_pie" type="text" />
                </AppField>
                <AppField label="Logo del ticket" hint="Recomendado: 600×200 px. Máx 800 px." :error="formImpresora.errors.logo_file">
                    <AppInput type="file" accept="image/*" @change="formImpresora.logo_file = $event.target.files[0] ?? null" />
                    <img v-if="formImpresora.ticket_logo" :src="formImpresora.ticket_logo" class="media-preview bg-white" alt="">
                </AppField>
            </div>
            <div class="switch-row mt-3">
                <div><b>Mostrar logo en el ticket</b></div>
                <AppSwitch v-model="formImpresora.mostrar_logo_ticket" aria-label="Mostrar logo en el ticket" />
            </div>
            <div class="switch-row">
                <div><b>Imprimir cierre de caja automáticamente</b><p>Genera la impresión de 80 mm al cerrar el turno.</p></div>
                <AppSwitch v-model="formImpresora.imprimir_cierre_auto" aria-label="Imprimir cierre automáticamente" />
            </div>
            <div class="form-foot">
                <AppButton type="submit" :loading="formImpresora.processing">Guardar</AppButton>
            </div>
        </form>

        <!-- CAJEROS -->
        <div v-else-if="props.tab === 'cajeros'">
            <div class="toolbar-line">
                <AppButton variant="success" :icon="Plus" @click="abrirNuevoCajero">Nuevo cajero</AppButton>
            </div>
            <section class="card">
                <AppTable :columns="columnasCajeros" :rows="props.usuarios" empty-title="Sin usuarios registrados">
                    <template #cell-nombre="{ row }"><b>{{ row.nombre }}</b></template>
                    <template #cell-usuario="{ row }">{{ row.usuario }}</template>
                    <template #cell-rol="{ row }"><AppBadge :tone="row.rol === 'admin' ? 'brand' : 'gray'">{{ row.rol === 'admin' ? 'Admin' : 'Cajero' }}</AppBadge></template>
                    <template #cell-sucursal="{ row }">{{ row.sucursal_nombre || 'Todas' }}</template>
                    <template #cell-estado="{ row }"><AppBadge :tone="Number(row.activo) ? 'success' : 'gray'">{{ Number(row.activo) ? 'Activo' : 'Inactivo' }}</AppBadge></template>
                    <template #cell-acciones="{ row }">
                        <span class="acciones">
                            <AppButton variant="secondary" size="sm" icon-only :icon="Pencil" aria-label="Editar usuario" @click="abrirEdicionCajero(row)" />
                            <AppButton v-if="Number(row.activo)" variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Desactivar usuario" @click="desactivarUsuario(row)" />
                        </span>
                    </template>
                </AppTable>
            </section>

            <AppModal v-model="mostrarCajero" :title="formCajero.id ? 'Editar usuario' : 'Nuevo cajero'" size="lg">
                <form id="cajero-form" @submit.prevent="guardarCajero">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <AppField label="Nombre *" :error="formCajero.errors.nombre"><AppInput v-model="formCajero.nombre" type="text" required /></AppField>
                        <AppField label="Usuario *" :error="formCajero.errors.usuario"><AppInput v-model="formCajero.usuario" type="text" required /></AppField>
                        <AppField label="Contraseña" hint="Vacío = mantener al editar" :error="formCajero.errors.password">
                            <AppInput v-model="formCajero.password" type="password" autocomplete="new-password" />
                        </AppField>
                        <AppField label="Rol">
                            <AppSelect v-model="formCajero.rol"><option value="cajero">Cajero</option><option value="admin">Administrador</option></AppSelect>
                        </AppField>
                        <AppField label="Sucursal">
                            <AppSelect v-model="formCajero.sucursal_id">
                                <option value="">Ninguna (todas)</option>
                                <option v-for="s in props.sucursales" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                            </AppSelect>
                        </AppField>
                    </div>
                    <div v-if="formCajero.rol !== 'admin'" class="mt-4">
                        <h4 class="sub-title">Permisos detallados</h4>
                        <p class="hint-text">Los administradores tienen acceso total automáticamente.</p>
                        <div class="permisos-grid">
                            <AppCheckbox
                                v-for="(label, k) in props.permisosCatalogo" :key="k"
                                :model-value="formCajero.permisos.includes(k)"
                                :label="label"
                                @update:model-value="(v) => alternarPermiso(k, v)"
                            />
                        </div>
                    </div>
                </form>
                <template #footer>
                    <AppButton variant="ghost" @click="mostrarCajero = false">Cancelar</AppButton>
                    <AppButton type="submit" form="cajero-form" :loading="formCajero.processing">Guardar</AppButton>
                </template>
            </AppModal>
        </div>

        <!-- SUCURSALES -->
        <section v-else-if="props.tab === 'sucursales'" class="card">
            <p class="text-fg-2">La gestión de sucursales vive en su propio módulo:</p>
            <AppButton as="link" href="/sucursales" :icon="Building2" class="mt-3">Ir a sucursales →</AppButton>
        </section>

        <!-- PAGOS QR -->
        <div v-else-if="props.tab === 'pagos_qr'" class="form-stack">
            <form class="card" @submit.prevent="guardarQr">
                <h3 class="card-title">Pagos QR — Banco Económico</h3>
                <p class="hint-text mb-3">Credenciales, modalidades y alertas para cobros con QR. En local funciona en <b>modo simulado</b> salvo credenciales reales.</p>
                <div class="switch-row">
                    <div><b>Habilitar pagos con código QR en esta sucursal</b></div>
                    <AppSwitch v-model="formQr.qr_habilitado" aria-label="Habilitar pagos QR" />
                </div>
                <div class="switch-row">
                    <div><b>Modo simulado local (demo)</b><p>Permite aprobar QR sin banco para pruebas.</p></div>
                    <AppSwitch v-model="formQr.qr_simulado" aria-label="Modo simulado local" />
                </div>
                <AppField label="Tipo de QR preferido" class="mt-3">
                    <AppRadioGroup
                        v-model="formQr.qr_tipo_preferido" name="qr-tipo"
                        :options="[{ value: 'dinamico', label: 'QR dinámico — único por venta con el monto exacto' }, { value: 'estatico', label: 'QR estático — fijo de sucursal, reutilizable (1 año)' }]"
                    />
                </AppField>

                <h3 class="card-title mt-4">Alertas y notificaciones sonoras</h3>
                <div class="switch-row">
                    <div><b>Alerta de voz (text-to-speech)</b><p>Anuncia el monto recibido al confirmar el pago.</p></div>
                    <AppSwitch v-model="formQr.qr_voz_alerta" aria-label="Alerta de voz" />
                </div>
                <div class="switch-row">
                    <div><b>Alarma sonora (bip)</b></div>
                    <AppSwitch v-model="formQr.qr_bip_alerta" aria-label="Alarma sonora" />
                </div>

                <h3 class="card-title mt-4">Credenciales de la API</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Usuario del banco" :error="formQr.errors.qr_username"><AppInput v-model="formQr.qr_username" type="text" autocomplete="off" /></AppField>
                    <AppField label="Contraseña del banco" :error="formQr.errors.qr_password"><AppInput v-model="formQr.qr_password" type="password" autocomplete="new-password" /></AppField>
                    <AppField label="Número de cuenta" :error="formQr.errors.qr_cuenta"><AppInput v-model="formQr.qr_cuenta" type="text" /></AppField>
                    <AppField label="API key" :error="formQr.errors.qr_apikey"><AppInput v-model="formQr.qr_apikey" type="text" autocomplete="off" /></AppField>
                    <AppField label="Moneda">
                        <AppSelect v-model="formQr.qr_moneda"><option value="BOB">BOB (bolivianos)</option><option value="USD">USD (dólares)</option></AppSelect>
                    </AppField>
                    <AppField label="Código de sucursal (opcional)"><AppInput v-model="formQr.qr_branch_code" type="text" /></AppField>
                </div>
                <div class="form-foot">
                    <AppButton type="submit" :loading="formQr.processing">Guardar configuración QR</AppButton>
                </div>
            </form>

            <section class="card">
                <h3 class="card-title">QR estático de sucursal</h3>
                <p class="hint-text mb-3">Código reutilizable para exhibir en caja (vigencia 1 año).</p>
                <template v-if="props.config.qr_estatico_payload">
                    <div class="qr-ok">
                        QR estático activo · Válido hasta: {{ props.config.qr_estatico_vigencia || '—' }}<br>
                        <span class="text-xs">{{ props.config.qr_estatico_payload }}</span>
                    </div>
                    <div id="ticketPrint" class="mx-auto w-[80mm] bg-white p-4 text-center text-slate-900">
                        <div class="font-extrabold">{{ props.config.nombre_negocio || 'Minimarket' }}</div>
                        <img v-if="qrEstaticoImg" :src="qrEstaticoImg" class="mx-auto my-2 w-[55mm]" alt="QR">
                        <div>Escanea para pagar</div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <AppButton variant="secondary" :icon="Printer" @click="imprimir">Imprimir afiche QR</AppButton>
                        <AppButton v-if="qrEstaticoImg" as="a" :href="qrEstaticoImg" download="qr-estatico.png" variant="secondary" :icon="Download">Descargar QR (.PNG)</AppButton>
                    </div>
                </template>
                <form v-else @submit.prevent="router.post('/configuracion/pagos-qr/estatico', {}, { preserveScroll: true })">
                    <AppButton type="submit">Generar / renovar QR estático</AppButton>
                </form>
            </section>
        </div>

        <!-- PUNTOS -->
        <form v-else-if="props.tab === 'puntos'" class="card" @submit.prevent="formPuntos.transform((d) => ({ ...d, habilitar_puntos: d.habilitar_puntos ? '1' : '0' })).put('/configuracion/puntos', { preserveScroll: true })">
            <h3 class="card-title">Programa de lealtad (puntos)</h3>
            <p class="hint-text mb-3">Cómo los clientes ganan y canjean puntos por sus compras.</p>
            <div class="switch-row">
                <div><b>Habilitar sistema de puntos para clientes</b></div>
                <AppSwitch v-model="formPuntos.habilitar_puntos" aria-label="Habilitar puntos" />
            </div>
            <h4 class="sub-title">Ganancia de puntos</h4>
            <div class="grid gap-3 sm:grid-cols-2">
                <AppField label="Por cada (monto de venta) Bs" :error="formPuntos.errors.puntos_por_monto"><AppInput v-model="formPuntos.puntos_por_monto" type="number" step="any" min="1" /></AppField>
                <AppField label="El cliente gana (puntos)" :error="formPuntos.errors.puntos_otorgados"><AppInput v-model="formPuntos.puntos_otorgados" type="number" min="0" /></AppField>
            </div>
            <p class="hint-text">Ejemplo: por cada 100 Bs de compra, el cliente recibe 1 punto.</p>
            <h4 class="sub-title">Valor de canje</h4>
            <div class="grid gap-3 sm:grid-cols-2">
                <AppField label="Cada punto vale (Bs)" :error="formPuntos.errors.valor_punto"><AppInput v-model="formPuntos.valor_punto" type="number" step="any" min="0" /></AppField>
                <AppField label="Tipo de descuento">
                    <AppSelect v-model="formPuntos.tipo_descuento_punto"><option value="monto">Monto fijo (dinero)</option><option value="porcentaje">Porcentaje (%)</option></AppSelect>
                </AppField>
            </div>
            <p class="hint-text">Nota: los puntos no se aplican al cliente “Público General” sin asignar.</p>
            <div class="form-foot">
                <AppButton type="submit" :loading="formPuntos.processing">Guardar configuración de puntos</AppButton>
            </div>
        </form>

        <!-- CATEGORÍAS DE GASTO -->
        <section v-else-if="props.tab === 'gastos'" class="card">
            <h3 class="card-title">Categorías de gastos</h3>
            <p class="hint-text mb-3">Gestiona las categorías para clasificar tus gastos operativos.</p>
            <form class="inline-form" @submit.prevent="nuevaCategoria.post('/configuracion/categorias-gasto', { preserveScroll: true, onSuccess: () => nuevaCategoria.reset() })">
                <AppField label="Nueva categoría" class="flex-1 max-w-xs" :error="nuevaCategoria.errors.nombre">
                    <AppInput v-model="nuevaCategoria.nombre" type="text" required placeholder="Nombre de la categoría" />
                </AppField>
                <AppButton type="submit" variant="success" :icon="Plus">Nueva categoría</AppButton>
            </form>
            <AppTable :columns="columnasCategorias" :rows="props.categoriasGasto" dense empty-title="Sin categorías registradas">
                <template #cell-id="{ row }">{{ row.id }}</template>
                <template #cell-nombre="{ row }">
                    <AppInput v-model="editCategoria[row.id]" type="text" class="max-w-xs" :aria-label="`Nombre de la categoría ${row.id}`" />
                </template>
                <template #cell-acciones="{ row }">
                    <span class="acciones">
                        <AppButton variant="secondary" size="sm" @click="router.put(`/configuracion/categorias-gasto/${row.id}`, { nombre: editCategoria[row.id] }, { preserveScroll: true })">Guardar</AppButton>
                        <AppButton variant="danger" size="sm" icon-only :icon="Trash2" aria-label="Eliminar categoría" @click="eliminarCategoria(row)" />
                    </span>
                </template>
            </AppTable>
        </section>

        <!-- BÁSCULA -->
        <form v-else-if="props.tab === 'bascula'" class="card" @submit.prevent="formBascula.transform((d) => ({ ...d, bascula_habilitada: d.bascula_habilitada ? '1' : '0', pesaje_emision: d.pesaje_emision ? '1' : '0' })).put('/configuracion/bascula', { preserveScroll: true })">
            <h3 class="card-title">Báscula conectada a la computadora</h3>
            <p class="hint-text mb-3">Abre MiniMarket Scale en la balanza y activa «Compartir por red» para leer el peso desde otra caja.</p>
            <div class="switch-row">
                <div><b>Leer el peso automáticamente al vender por kilo</b></div>
                <AppSwitch v-model="formBascula.bascula_habilitada" aria-label="Báscula conectada" />
            </div>
            <div class="switch-row">
                <div>
                    <b>Emitir etiquetas de carnicería en {{ props.sucursalActual }}</b>
                    <p class="hint-text">Requiere la báscula activa. Al pausar la emisión podrás consultar y cobrar las etiquetas pendientes.</p>
                </div>
                <AppSwitch v-model="formBascula.pesaje_emision" aria-label="Emitir etiquetas de carnicería" />
            </div>
            <div class="grid gap-3 sm:grid-cols-2 mt-3">
                <p v-if="usaServidor()" class="hint-text">La conexión HTTPS usa la balanza configurada en el servidor de MiniMarket.</p>
                <AppField v-else label="IP de MiniMarket Scale" hint="Usa 127.0.0.1 si vendes en la propia balanza." :error="formBascula.errors.bascula_ip">
                    <AppInput v-model.trim="formBascula.bascula_ip" :placeholder="IP_BALANZA" />
                </AppField>
                <AppField label="Modelo de la báscula">
                    <AppSelect v-model="formBascula.bascula_modelo">
                        <option value="">— Seleccionar modelo —</option>
                        <option v-for="m in ['Torrey MFQ', 'Torrey PCR', 'Lexus', 'Dibatec', 'CAS', 'Genérica (Serial/USB)']" :key="m" :value="m">{{ m }}</option>
                    </AppSelect>
                </AppField>
                <AppField label="Puerto">
                    <AppSelect v-model="formBascula.bascula_puerto">
                        <option value="usb">Puerto USB (auto-detectar)</option>
                        <option v-for="com in ['COM1', 'COM2', 'COM3', 'COM4']" :key="com" :value="com">Puerto serial ({{ com }})</option>
                    </AppSelect>
                </AppField>
                <AppField label="Etiquetas: prefijo del código"><AppInput v-model="formBascula.bascula_etiquetas_prefijo" type="text" /></AppField>
            </div>
            <AppField label="Tipo de etiqueta que imprime la báscula" class="mt-3">
                <AppRadioGroup
                    v-model="formBascula.bascula_etiquetas_tipo" name="bascula-tipo"
                    :options="[{ value: 'precio', label: 'Mi báscula imprime etiquetas con el precio en el código' }, { value: 'peso', label: 'Mi báscula imprime etiquetas con el peso en el código' }]"
                />
            </AppField>
            <div class="form-foot">
                <AppButton type="submit" :loading="formBascula.processing">Guardar configuración de báscula</AppButton>
            </div>
        </form>

        <!-- DATOS -->
        <div v-else-if="props.tab === 'datos'" class="form-stack">
            <section class="card">
                <h3 class="card-title">Sincronización de sucursales</h3>
                <form @submit.prevent="formDatos.transform((d) => ({ ...d, mostrar_todo_el_catalogo: d.mostrar_todo_el_catalogo ? '1' : '0', sincronizar_productos_nuevas_sucursales: d.sincronizar_productos_nuevas_sucursales ? '1' : '0' })).put('/configuracion/datos', { preserveScroll: true })">
                    <div class="switch-row">
                        <div><b>Mostrar catálogo global</b><p>Ver todos los productos aunque tengan 0 en esta sucursal.</p></div>
                        <AppSwitch v-model="formDatos.mostrar_todo_el_catalogo" aria-label="Mostrar catálogo global" />
                    </div>
                    <div class="switch-row">
                        <div><b>Sincronizar automáticamente nuevos productos</b><p>Al crear una sucursal se le asigna todo el catálogo (stock 0).</p></div>
                        <AppSwitch v-model="formDatos.sincronizar_productos_nuevas_sucursales" aria-label="Sincronizar nuevos productos" />
                    </div>
                    <AppButton type="submit" variant="secondary" size="sm" :loading="formDatos.processing">Guardar preferencia</AppButton>
                </form>
                <hr class="divider">
                <h4 class="sub-title">Acciones manuales</h4>
                <form @submit.prevent="sincronizarCatalogo" class="inline-form">
                    <AppButton type="submit" variant="secondary" :icon="RefreshCw">Sincronizar catálogo a todas las sucursales</AppButton>
                    <span class="hint-text">Crea los productos faltantes en cada sucursal con stock 0.</span>
                </form>
            </section>

            <section class="card">
                <h3 class="card-title">Reinicio de inventario</h3>
                <p class="hint-text mb-3">Deja en <b>CERO</b> el stock de todos los productos de esta sucursal (con asiento en Kardex).</p>
                <form @submit.prevent="reiniciarInventario">
                    <AppField label="Motivo del reinicio" class="max-w-sm" :error="formReiniciar.errors.motivo_reset">
                        <AppInput v-model="formReiniciar.motivo_reset" type="text" placeholder="Motivo" />
                    </AppField>
                    <div class="form-foot">
                        <AppButton type="submit" variant="danger" :loading="formReiniciar.processing">Reiniciar inventario a 0 (sucursal actual)</AppButton>
                    </div>
                </form>
            </section>

            <section class="card">
                <h3 class="card-title">Limpieza para producción</h3>
                <p class="hint-text mb-3">Ideal al terminar las pruebas: conserva productos/clientes/proveedores/precios/configuración y elimina ventas, compras, caja e historial (stock a 0).</p>
                <form @submit.prevent="limpiarSistema">
                    <AppField label="PIN administrativo" class="max-w-xs" :error="formLimpiar.errors.pin_confirmacion">
                        <AppInput v-model="formLimpiar.pin_confirmacion" type="password" required autocomplete="off" />
                    </AppField>
                    <div class="form-foot">
                        <AppButton type="submit" variant="danger" :loading="formLimpiar.processing">Limpiar sistema conservando catálogo</AppButton>
                    </div>
                </form>
            </section>

            <section class="card danger-card">
                <h3 class="card-title text-danger-text">Limpiar sistema (borrado total)</h3>
                <p class="hint-text mb-3">Elimina <b>todos</b> los datos del negocio (productos, clientes, proveedores, ventas, compras, caja e historial). Se conservan sucursales, usuarios y configuración. Irreversible.</p>
                <form @submit.prevent="borrarTodo">
                    <div class="grid max-w-xl gap-3 sm:grid-cols-2">
                        <AppField label="PIN administrativo" :error="formBorrar.errors.pin_confirmacion">
                            <AppInput v-model="formBorrar.pin_confirmacion" type="password" required autocomplete="off" />
                        </AppField>
                        <AppField label="Escribe BORRAR para confirmar" :error="formBorrar.errors.confirm_text">
                            <AppInput v-model="formBorrar.confirm_text" type="text" required placeholder="BORRAR" autocomplete="off" />
                        </AppField>
                    </div>
                    <div class="form-foot">
                        <AppButton type="submit" variant="danger" :loading="formBorrar.processing">Borrar todos los datos y limpiar sistema</AppButton>
                    </div>
                </form>
            </section>
        </div>

        <!-- FACTURACIÓN -->
        <form v-else-if="props.tab === 'facturacion'" class="card" @submit.prevent="formFacturacion.put('/configuracion/facturacion', { preserveScroll: true })">
            <h3 class="card-title">Configuración de facturación e impuestos</h3>
            <p class="hint-text mb-3">Porcentaje de IVA para aplicarlo manualmente a las ventas cuando sea requerido. <b>Nota:</b> v1 no emite facturación electrónica SIAT; los tickets son documentos internos.</p>
            <AppField label="Porcentaje de IVA (%)" class="max-w-xs" :error="formFacturacion.errors.iva_porcentaje">
                <AppInput v-model="formFacturacion.iva_porcentaje" type="number" step="any" min="0" max="100" />
            </AppField>
            <div class="form-foot">
                <AppButton type="submit" :loading="formFacturacion.processing">Guardar configuración</AppButton>
            </div>
        </form>
    </div>
</template>

<style>
@media print {
    body:has(#ticketPrint) * { visibility: hidden; }
    body:has(#ticketPrint) #ticketPrint,
    body:has(#ticketPrint) #ticketPrint * { visibility: visible; }
    body:has(#ticketPrint) #ticketPrint { position: absolute; left: 0; top: 0; width: 80mm; }
}
</style>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 20px; box-shadow: var(--shadow-sm); min-width: 0; }
.card-title { margin: 0 0 12px; font-size: 15px; font-weight: 700; }
.form-stack { display: flex; flex-direction: column; gap: 16px; }
.form-stack > .card { margin: 0; }
.form-foot { display: flex; justify-content: flex-end; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
.switch-row { display: flex; align-items: center; justify-content: space-between; gap: 18px; padding: 10px 0; border-bottom: 1px solid var(--line); }
.switch-row:last-of-type { border-bottom: 0; }
.switch-row p { margin: 2px 0 0; font-size: 12.5px; color: var(--muted); }
.hint-text { font-size: 13px; color: var(--muted); margin: 0; }
.sub-title { margin: 14px 0 4px; font-size: 13px; font-weight: 700; color: var(--fg-2); }
.media-preview { margin-top: 8px; max-height: 64px; border-radius: 8px; }
.permisos-grid { display: grid; gap: 4px; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); margin-top: 6px; }
.toolbar-line { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; }
.inline-form { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
.divider { border: 0; border-top: 1px solid var(--line); margin: 16px 0; }
.danger-card { border-color: var(--danger); }
.qr-ok { margin-bottom: 12px; border: 1px solid var(--success); background: var(--success-soft); color: var(--success-text); border-radius: 12px; padding: 12px; font-size: 13px; }
.text-xs { font-size: 12px; }
</style>
