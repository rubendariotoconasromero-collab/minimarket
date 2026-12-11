<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const permisos = computed(() => page.props.auth?.permisos ?? []);
const sucursal = computed(() => page.props.sucursal);
const alertas = computed(() => page.props.alertas ?? { stock_bajo: 0, por_vencer: 0, total: 0 });

const collapsed = ref(localStorage.getItem('mm_sidebar') === '1');
const isLight = ref(document.documentElement.classList.contains('light'));
const online = ref(navigator.onLine);
const now = ref(new Date());

const nav = [
    { label: '🏠 Inicio', href: '/dashboard', siempre: true },
    { label: '🛒 Ventas', href: '/ventas', perm: 'ventas', kbd: 'F1' },
    { label: '🧾 POS Visual', href: '/pos', perm: 'pos', kbd: 'F11' },
    { label: '📄 Cotizaciones', href: '/cotizaciones', perm: 'cotizaciones' },
    { label: '💳 Créditos', href: '/creditos', perm: 'creditos', kbd: 'F2' },
    { label: '👥 Clientes', href: '/clientes', perm: 'clientes', kbd: 'F3' },
    { label: '📦 Productos', href: '/productos', perm: 'productos', kbd: 'F4' },
    { label: '🗂️ Inventario', href: '/inventario', perm: 'inventario', kbd: 'F5' },
    { label: '🔢 Ajustes de Inv.', href: '/ajustes-inventario', perm: 'ajustes_inventario' },
    { label: '🔒 Cierre de Caja', href: '/cierre-caja', perm: 'cierre_caja', kbd: 'F6' },
    { label: '🧾 Facturas', href: '/facturas', perm: 'facturas', kbd: 'F7' },
    { label: '🚚 Compras', href: '/compras', perm: 'compras', kbd: 'F8' },
    { label: '💸 Gastos', href: '/gastos', perm: 'gastos' },
    { label: '🔁 Traslados', href: '/traslados', perm: 'traslados' },
    { label: '♻️ Bajas', href: '/bajas', perm: 'bajas' },
    { label: '🏷️ Impresión Código', href: '/etiquetas', perm: 'impresion_codigo' },
    { label: '📊 Reportes', href: '/reportes', perm: 'reportes', kbd: 'F9' },
    { label: '⚙️ Configuración', href: '/configuracion', perm: 'configuracion', kbd: 'F10' },
    { label: '🏢 Sucursales', href: '/sucursales', perm: 'configuracion' },
    { label: '📥 Cola Offline', href: '/cola-offline', perm: 'configuracion' },
];

function esActivo(href) {
    if (href === '/dashboard') return page.url === '/dashboard' || page.url === '/';
    return page.url === href || page.url.startsWith(href + '?') || page.url.startsWith(href + '/');
}

const sucursalForm = useForm({ sucursal_id: sucursal.value?.id ?? '' });
watch(() => sucursal.value?.id, (id) => { sucursalForm.sucursal_id = id ?? ''; });

function toggleSidebar() {
    collapsed.value = !collapsed.value;
    localStorage.setItem('mm_sidebar', collapsed.value ? '1' : '0');
}
function toggleTheme() {
    isLight.value = document.documentElement.classList.toggle('light');
    localStorage.setItem('mm_theme', isLight.value ? 'light' : 'dark');
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', isLight.value ? '#eef2f7' : '#0f172a');
}

// Toast flash del servidor (patrón inicial: mensaje superior derecho)
const toast = ref(null);
let toastTimer = null;
watch(() => page.props.flash, (flash) => {
    const msg = flash?.success || flash?.error;
    if (!msg) return;
    toast.value = { msg, tipo: flash.success ? 'success' : 'error' };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.value = null; }, 4200);
}, { immediate: true });

const clockTimer = setInterval(() => { now.value = new Date(); }, 1000);
const horaTexto = computed(() => now.value.toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit', second: '2-digit' }));
const fechaTexto = computed(() => now.value.toLocaleDateString('es-BO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));

let inactivityTimer = null;
function resetInactivity() {
    clearTimeout(inactivityTimer);
    inactivityTimer = setTimeout(() => router.post('/logout'), 30 * 60 * 1000);
}
const actividades = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click'];

const atajos = {
    F1: ['ventas', '/ventas'], F2: ['creditos', '/creditos'], F3: ['clientes', '/clientes'],
    F4: ['productos', '/productos'], F5: ['inventario', '/inventario'], F6: ['cierre_caja', '/cierre-caja'],
    F9: ['reportes', '/reportes'], F10: ['configuracion', '/configuracion'], F11: ['pos', '/pos'],
};
function onKeydown(e) {
    const tag = document.activeElement?.tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return;
    const destino = atajos[e.key];
    if (destino && permisos.value.includes(destino[0])) {
        e.preventDefault();
        router.visit(destino[1]);
    }
}

function onOnline() { online.value = true; }
function onOffline() { online.value = false; }

onMounted(() => {
    // El tema guardado ya lo aplicó el script inline de app.blade.php (sin parpadeo).
    actividades.forEach((ev) => window.addEventListener(ev, resetInactivity, { passive: true }));
    window.addEventListener('online', onOnline);
    window.addEventListener('offline', onOffline);
    document.addEventListener('keydown', onKeydown);
    resetInactivity();
});

onBeforeUnmount(() => {
    clearInterval(clockTimer);
    clearTimeout(inactivityTimer);
    clearTimeout(toastTimer);
    actividades.forEach((ev) => window.removeEventListener(ev, resetInactivity));
    window.removeEventListener('online', onOnline);
    window.removeEventListener('offline', onOffline);
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <div class="layout">
        <aside class="sidebar" :class="{ collapsed }">
            <div class="brand">
                <div class="brand-icon">🛒</div>
                <div v-if="!collapsed" class="brand-text">
                    <div class="bold" style="font-size:16px">Minimarket POS</div>
                    <div class="muted small">Sistema de Ventas</div>
                </div>
            </div>

            <div v-if="sucursal" class="suc-switch">
                <div v-if="!collapsed" class="muted small bold" style="margin-bottom:6px">SUCURSAL ACTIVA</div>
                <select
                    v-if="sucursal.puedeCambiar"
                    v-model="sucursalForm.sucursal_id"
                    class="suc-select"
                    @change="sucursalForm.post('/sucursal-actual')"
                >
                    <option v-for="s in sucursal.lista" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                </select>
                <div v-else-if="!collapsed" class="bold">{{ sucursal.nombre }}</div>
            </div>

            <nav class="nav">
                <template v-for="item in nav" :key="item.label">
                    <Link v-if="item.siempre || permisos.includes(item.perm)" :href="item.href" :class="{ active: esActivo(item.href) }">
                        <span>{{ item.label }}</span>
                        <span v-if="!collapsed && item.kbd" class="kbd">{{ item.kbd }}</span>
                    </Link>
                </template>
            </nav>

            <div class="foot">
                <button type="button" class="btn gray sm btn-block" style="justify-content:flex-start" @click="toggleSidebar">
                    ⇔ <span v-if="!collapsed">Contraer menú</span>
                </button>
                <Link href="/logout" method="post" as="button" class="btn red sm btn-block" style="justify-content:flex-start">
                    ⏻ <span v-if="!collapsed">Salir</span>
                </Link>
            </div>
        </aside>

        <div class="main" :class="{ expanded: collapsed }">
            <header class="topbar">
                <span class="online-pill" :class="{ offline: !online }">{{ online ? 'EN LÍNEA' : 'MODO OFFLINE' }}</span>
                <span class="muted small bold suc-name">SUCURSAL: {{ (sucursal?.nombre ?? '').toUpperCase() }}</span>
                <Link href="/inventario?filter=low_stock" class="btn gray sm" title="Alertas de inventario">
                    🔔 <span v-if="!collapsed">Notificaciones</span>
                    <span v-if="alertas.total > 0" class="badge red">{{ alertas.total }}</span>
                </Link>
                <button type="button" class="btn gray sm" @click="toggleTheme">{{ isLight ? '🌙 Noche' : '☀️ Día' }}</button>
                <div class="clock">
                    <div class="t">{{ horaTexto }}</div>
                    <div class="muted small">{{ fechaTexto }}</div>
                </div>
                <details class="user-menu">
                    <summary class="user-chip">
                        <span class="avatar">{{ (user?.nombre ?? '?').slice(0, 1).toUpperCase() }}</span>
                        <span v-if="!collapsed">
                            <span class="bold">{{ user?.nombre }}</span><br>
                            <span class="muted small">{{ user?.rol === 'admin' ? 'Admin' : 'Cajero' }} · {{ sucursal?.nombre ?? '' }}</span>
                        </span>
                    </summary>
                    <div class="card user-panel">
                        <div class="small muted" style="padding:6px 8px">{{ user?.nombre }} ({{ user?.usuario }})</div>
                        <Link href="/logout" method="post" as="button" class="btn gray sm btn-block" style="justify-content:flex-start">⏻ Cerrar Sesión</Link>
                    </div>
                </details>
            </header>

            <div class="content">
                <slot />
            </div>
        </div>

        <div v-if="toast" class="toast" :class="toast.tipo">{{ toast.msg }}</div>
    </div>
</template>

<style scoped>
.layout { display: flex; min-height: 100vh; }
.sidebar { width: 224px; flex: 0 0 224px; background: var(--sidebar); border-right: 1px solid var(--mm-border); display: flex; flex-direction: column; position: fixed; inset: 0 auto 0 0; height: 100vh; z-index: 40; transition: width .2s; overflow-y: auto; }
.sidebar.collapsed { width: 64px; flex-basis: 64px; }
.brand { display: flex; align-items: center; gap: 10px; padding: 16px; border-bottom: 1px solid var(--mm-border); }
.brand-icon { width: 38px; height: 38px; border-radius: 10px; background: #3b82f6; display: flex; align-items: center; justify-content: center; font-size: 19px; flex: 0 0 auto; }
.brand-text { line-height: 1.25; }
.suc-switch { padding: 10px 14px; border-bottom: 1px solid var(--mm-border); }
.suc-select { width: 100%; background: var(--mm-input); border: 1px solid var(--mm-border); color: var(--mm-text); border-radius: 11px; padding: 9px 12px; font: inherit; font-size: 13px; }
.nav { padding: 10px 8px; display: flex; flex-direction: column; gap: 2px; flex: 1; }
.nav a { display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 10px; color: var(--mm-muted); font-weight: 600; font-size: 13px; white-space: nowrap; }
.nav a:hover { background: rgba(59, 130, 246, .12); color: var(--mm-text); text-decoration: none; }
.nav a.active { background: #3b82f6; color: #fff; }
.nav a .kbd { margin-left: auto; font-size: 10px; background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.18); padding: 1px 6px; border-radius: 6px; }
.nav a:not(.active) .kbd { background: var(--mm-card); border-color: var(--mm-border); color: var(--mm-muted); }
.foot { padding: 10px; border-top: 1px solid var(--mm-border); display: flex; flex-direction: column; gap: 6px; }
.main { flex: 1; margin-left: 224px; min-width: 0; transition: margin .2s; }
.main.expanded { margin-left: 64px; }
.topbar { position: sticky; top: 0; z-index: 30; background: color-mix(in srgb, var(--mm-card) 88%, transparent); backdrop-filter: blur(8px); border-bottom: 1px solid var(--mm-border); display: flex; align-items: center; gap: 14px; padding: 10px 18px; flex-wrap: wrap; }
.online-pill { background: #3b82f6; color: #fff; font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 999px; letter-spacing: .04em; }
.online-pill.offline { background: #f59e0b; color: #111; }
.clock { text-align: right; line-height: 1.15; margin-left: auto; }
.clock .t { font-weight: 800; }
.user-menu { position: relative; }
.user-menu summary { list-style: none; cursor: pointer; }
.user-menu summary::-webkit-details-marker { display: none; }
.user-chip { display: flex; align-items: center; gap: 8px; line-height: 1.2; }
.avatar { width: 34px; height: 34px; border-radius: 50%; background: #3b82f6; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; }
.user-panel { position: absolute; right: 0; top: calc(100% + 8px); min-width: 220px; z-index: 70; padding: 10px; }
.content { padding: 20px; max-width: 1440px; margin: 0 auto; }
.toast { position: fixed; top: 16px; right: 16px; z-index: 120; color: #fff; font-weight: 700; padding: 12px 16px; border-radius: 12px; box-shadow: 0 12px 30px rgba(0,0,0,.4); max-width: min(420px, 90vw); }
.toast.success { background: #059669; }
.toast.error { background: #dc2626; }
.badge { display: inline-flex; align-items: center; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; }
.badge.red { background: #ef4444; }
.card { background: var(--mm-card); border: 1px solid var(--mm-border); border-radius: 16px; }
.muted { color: var(--mm-muted); } .small { font-size: 12px; } .bold { font-weight: 700; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; border: 1px solid transparent; border-radius: 11px; padding: 9px 15px; font-weight: 700; font-size: 13px; cursor: pointer; background: var(--mm-card); color: var(--mm-text); border-color: var(--mm-border); font-family: inherit; }
.btn:hover { filter: brightness(1.12); text-decoration: none; }
.btn.gray { background: var(--mm-card); border-color: var(--mm-border); }
.btn.red { background: #dc2626; border-color: #dc2626; color: #fff; }
.btn.sm { padding: 6px 10px; font-size: 12px; border-radius: 9px; }
.btn-block { width: 100%; }
@media (max-width: 760px) {
    .sidebar { width: 64px; flex-basis: 64px; }
    .main { margin-left: 64px; }
    .content { padding: 12px; }
    .suc-name, .clock { display: none; }
}
</style>
