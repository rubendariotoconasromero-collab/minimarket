<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft, BarChart3, Barcode, Bell, Boxes, Building2, ClipboardCheck, CloudOff,
    CreditCard, FileText, LayoutDashboard, Lock, LogOut, Menu, MonitorSmartphone, Moon,
    Package, PackageX, PanelLeftClose, PanelLeftOpen, Receipt, Settings, ShoppingCart,
    Sun, Truck, Users, Wallet, X,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { registrarApertura, registrarCierre } from '../lib/modalStack';
import ConfirmDialog from '../Components/ui/ConfirmDialog.vue';
import AppButton from '../Components/ui/AppButton.vue';
import AppDropdown from '../Components/ui/AppDropdown.vue';
import AppSelect from '../Components/ui/AppSelect.vue';
import ToastStack from '../Components/ui/ToastStack.vue';
import { useUiStore } from '../stores/ui';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const permisos = computed(() => page.props.auth?.permisos ?? []);
const sucursal = computed(() => page.props.sucursal);
const negocio = computed(() => page.props.negocio ?? { nombre: 'Minimarket POS', logo: '' });
const logoRoto = ref(false);
const mostrarLogo = computed(() => !!negocio.value.logo && !logoRoto.value);
watch(() => negocio.value.logo, () => { logoRoto.value = false; });
const alertas = computed(() => page.props.alertas ?? { stock_bajo: 0, por_vencer: 0, total: 0 });

const collapsed = ref(localStorage.getItem('mm_sidebar') === '1');
const mobileOpen = ref(false);
const closeBtn = ref(null);
const hamburgerWrap = ref(null);
const instanciaDrawer = Symbol('drawer');
const isLight = ref(document.documentElement.classList.contains('light'));
const online = ref(navigator.onLine);
const now = ref(new Date());

// Navegación agrupada (Fase 3). kbd solo para atajos que existen en `atajos`.
const grupos = [
    {
        nombre: 'Caja',
        items: [
            { label: 'Inicio', href: '/dashboard', icon: LayoutDashboard, siempre: true },
            { label: 'Ventas', href: '/ventas', icon: ShoppingCart, perm: 'ventas', kbd: 'F1' },
            { label: 'POS Visual', href: '/pos', icon: MonitorSmartphone, perm: 'pos', kbd: 'F11' },
            { label: 'Cierre de Caja', href: '/cierre-caja', icon: Lock, perm: 'cierre_caja', kbd: 'F6' },
        ],
    },
    {
        nombre: 'Comercial',
        items: [
            { label: 'Cotizaciones', href: '/cotizaciones', icon: FileText, perm: 'cotizaciones' },
            { label: 'Créditos', href: '/creditos', icon: CreditCard, perm: 'creditos', kbd: 'F2' },
            { label: 'Clientes', href: '/clientes', icon: Users, perm: 'clientes', kbd: 'F3' },
            { label: 'Facturas', href: '/facturas', icon: Receipt, perm: 'facturas' },
        ],
    },
    {
        nombre: 'Inventario',
        items: [
            { label: 'Productos', href: '/productos', icon: Package, perm: 'productos', kbd: 'F4' },
            { label: 'Inventario', href: '/inventario', icon: Boxes, perm: 'inventario', kbd: 'F5' },
            { label: 'Ajustes de Inv.', href: '/ajustes-inventario', icon: ClipboardCheck, perm: 'ajustes_inventario' },
            { label: 'Compras', href: '/compras', icon: Truck, perm: 'compras' },
            { label: 'Traslados', href: '/traslados', icon: ArrowRightLeft, perm: 'traslados' },
            { label: 'Bajas', href: '/bajas', icon: PackageX, perm: 'bajas' },
            { label: 'Impresión Código', href: '/etiquetas', icon: Barcode, perm: 'impresion_codigo' },
        ],
    },
    {
        nombre: 'Finanzas',
        items: [
            { label: 'Gastos', href: '/gastos', icon: Wallet, perm: 'gastos' },
            { label: 'Reportes', href: '/reportes', icon: BarChart3, perm: 'reportes', kbd: 'F9' },
        ],
    },
    {
        nombre: 'Administración',
        items: [
            { label: 'Configuración', href: '/configuracion', icon: Settings, perm: 'configuracion', kbd: 'F10' },
            { label: 'Sucursales', href: '/sucursales', icon: Building2, perm: 'configuracion' },
            { label: 'Cola Offline', href: '/cola-offline', icon: CloudOff, perm: 'configuracion' },
        ],
    },
];

function visible(item) {
    return item.siempre || permisos.value.includes(item.perm);
}

const gruposVisibles = computed(() => grupos
    .map((g) => ({ ...g, items: g.items.filter(visible) }))
    .filter((g) => g.items.length > 0));

const itemsVisibles = computed(() => gruposVisibles.value.flatMap((g) => g.items.map((i) => ({ ...i, grupo: g.nombre }))));

function esActivo(href) {
    if (href === '/dashboard') return page.url === '/dashboard' || page.url === '/';
    return page.url === href || page.url.startsWith(href + '?') || page.url.startsWith(href + '/');
}

const itemActual = computed(() => itemsVisibles.value.find((i) => esActivo(i.href)));
const tituloPagina = computed(() => itemActual.value?.label ?? negocio.value.nombre);
const tituloDocumento = computed(() => (itemActual.value ? `${tituloPagina.value} · ${negocio.value.nombre}` : negocio.value.nombre));
const grupoPagina = computed(() => itemActual.value?.grupo ?? 'Sistema');

// En móvil el cajón siempre muestra etiquetas; en escritorio respeta el contraído.
const compacto = computed(() => collapsed.value && !mobileOpen.value);
const esMovil = ref(false);
let mqDesktop = null;

function toggleSidebar() {
    collapsed.value = !collapsed.value;
    localStorage.setItem('mm_sidebar', collapsed.value ? '1' : '0');
}

function abrirDrawer() {
    if (mobileOpen.value) return;
    mobileOpen.value = true;
    registrarApertura(instanciaDrawer);
    nextTick(() => closeBtn.value?.focus());
}

function cerrarDrawer({ enfocar = true } = {}) {
    if (!mobileOpen.value) return;
    mobileOpen.value = false;
    registrarCierre(instanciaDrawer);
    if (enfocar && esMovil.value) {
        nextTick(() => hamburgerWrap.value?.querySelector('button')?.focus());
    }
}
function toggleTheme() {
    isLight.value = document.documentElement.classList.toggle('light');
    localStorage.setItem('mm_theme', isLight.value ? 'light' : 'dark');
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', isLight.value ? '#eef2f7' : '#0f172a');
}

const sucursalForm = useForm({ sucursal_id: sucursal.value?.id ?? '' });
watch(() => sucursal.value?.id, (id) => { sucursalForm.sucursal_id = id ?? ''; });
function cambiarSucursal(valor) {
    sucursalForm.sucursal_id = valor;
    sucursalForm.post('/sucursal-actual');
}

// Cerrar el cajón al navegar (sin devolver el foco, la página cambia)
watch(() => page.url, () => { cerrarDrawer({ enfocar: false }); });

// Flash del servidor -> toast único del sistema (store ui + ToastStack)
const ui = useUiStore();
watch(() => page.props.flash, (flash) => {
    if (flash?.success) ui.success(flash.success);
    if (flash?.error) ui.error(flash.error);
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
    if (e.key === 'Escape' && mobileOpen.value) {
        cerrarDrawer();
        return;
    }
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

function onMediaChange(e) {
    esMovil.value = !e.matches;
    if (e.matches) cerrarDrawer({ enfocar: false });
}

function cerrarSesion() {
    router.post('/logout');
}

onMounted(() => {
    // El tema guardado ya lo aplicó el script inline de app.blade.php (sin parpadeo).
    mqDesktop = window.matchMedia('(min-width: 1024px)');
    esMovil.value = !mqDesktop.matches;
    mqDesktop.addEventListener('change', onMediaChange);
    actividades.forEach((ev) => window.addEventListener(ev, resetInactivity, { passive: true }));
    window.addEventListener('online', onOnline);
    window.addEventListener('offline', onOffline);
    document.addEventListener('keydown', onKeydown);
    resetInactivity();
});

onBeforeUnmount(() => {
    if (mobileOpen.value) registrarCierre(instanciaDrawer);
    clearInterval(clockTimer);
    clearTimeout(inactivityTimer);
    mqDesktop?.removeEventListener('change', onMediaChange);
    actividades.forEach((ev) => window.removeEventListener(ev, resetInactivity));
    window.removeEventListener('online', onOnline);
    window.removeEventListener('offline', onOffline);
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <div class="layout">
        <Head :title="tituloDocumento" />
        <aside
            class="sidebar"
            :class="{ collapsed, 'sidebar--open': mobileOpen }"
            :inert="esMovil && !mobileOpen"
            aria-label="Navegación principal"
        >
            <div class="brand">
                <span class="brand-icon" aria-hidden="true">
                    <img v-if="mostrarLogo" :src="negocio.logo" alt="" class="brand-logo" @error="logoRoto = true">
                    <ShoppingCart v-else :size="20" />
                </span>
                <span v-if="!compacto" class="brand-text">
                    <span class="brand-name">{{ negocio.nombre }}</span>
                    <span class="brand-sub">Sistema de ventas</span>
                </span>
                <button v-if="esMovil" ref="closeBtn" type="button" class="brand-close" aria-label="Cerrar menú" @click="cerrarDrawer()">
                    <X :size="18" />
                </button>
            </div>

            <div v-if="esMovil && sucursal" class="drawer-sucursal">
                <span class="drawer-sucursal__label">Sucursal activa</span>
                <AppSelect
                    v-if="sucursal.puedeCambiar"
                    :model-value="sucursalForm.sucursal_id"
                    class="drawer-sucursal__select"
                    aria-label="Sucursal activa"
                    @update:model-value="cambiarSucursal"
                >
                    <option v-for="s in sucursal.lista" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                </AppSelect>
                <span v-else class="drawer-sucursal__fija">{{ sucursal.nombre }}</span>
            </div>

            <nav class="nav">
                <div v-for="grupo in gruposVisibles" :key="grupo.nombre" class="nav-group">
                    <div v-if="!compacto" class="nav-group__label">{{ grupo.nombre }}</div>
                    <Link
                        v-for="item in grupo.items" :key="item.label"
                        :href="item.href"
                        class="nav-item"
                        :class="{ 'nav-item--active': esActivo(item.href) }"
                        :title="compacto ? item.label : undefined"
                        :aria-label="item.label"
                        :aria-current="esActivo(item.href) ? 'page' : undefined"
                        @click="cerrarDrawer({ enfocar: false })"
                    >
                        <component :is="item.icon" :size="18" class="nav-item__icon" aria-hidden="true" />
                        <span v-if="!compacto" class="nav-item__label">{{ item.label }}</span>
                        <kbd v-if="!compacto && item.kbd" class="nav-item__kbd">{{ item.kbd }}</kbd>
                    </Link>
                </div>
            </nav>

            <div class="sidebar-foot">
                <button v-if="!esMovil" type="button" class="foot-btn" :aria-label="collapsed ? 'Expandir menú' : 'Contraer menú'" @click="toggleSidebar">
                    <component :is="collapsed ? PanelLeftOpen : PanelLeftClose" :size="17" aria-hidden="true" />
                    <span v-if="!compacto">{{ collapsed ? 'Expandir menú' : 'Contraer menú' }}</span>
                </button>
                <button type="button" class="foot-btn foot-btn--danger" @click="cerrarSesion">
                    <LogOut :size="17" aria-hidden="true" />
                    <span v-if="!compacto">Cerrar sesión</span>
                </button>
            </div>
        </aside>

        <div v-if="mobileOpen" class="sidebar-backdrop" aria-hidden="true" @click="cerrarDrawer()"></div>

        <div class="main" :class="{ 'main--expanded': collapsed && !esMovil }">
            <header class="topbar">
                <span ref="hamburgerWrap" class="only-mobile">
                    <AppButton
                        variant="ghost"
                        icon-only
                        :icon="Menu"
                        aria-label="Abrir menú de navegación"
                        @click="abrirDrawer"
                    />
                </span>

                <div class="page-id">
                    <span class="page-eyebrow">{{ grupoPagina }}</span>
                    <span class="page-title">{{ tituloPagina }}</span>
                </div>

                <div class="topbar-spacer"></div>

                <span class="conn-pill" :class="{ 'conn-pill--offline': !online }" :title="online ? 'Conectado al servidor' : 'Sin conexión: se usa la cola offline'">
                    <CloudOff v-if="!online" :size="14" aria-hidden="true" />
                    <span class="conn-dot" aria-hidden="true"></span>
                    <span class="conn-text">{{ online ? 'En línea' : 'Offline' }}</span>
                </span>

                <div v-if="sucursal?.puedeCambiar" class="sucursal-wrap">
                    <AppSelect
                        :model-value="sucursalForm.sucursal_id"
                        class="sucursal-select"
                        aria-label="Sucursal activa"
                        @update:model-value="cambiarSucursal"
                    >
                        <option v-for="s in sucursal.lista" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                    </AppSelect>
                </div>
                <span v-else-if="sucursal?.nombre" class="sucursal-fija" :title="`Sucursal: ${sucursal.nombre}`">
                    <Building2 :size="15" aria-hidden="true" />
                    <span class="sucursal-fija__txt">{{ sucursal.nombre }}</span>
                </span>

                <span class="bell-wrap">
                    <AppButton
                        as="link"
                        href="/inventario?filter=low_stock"
                        variant="ghost"
                        icon-only
                        :icon="Bell"
                        aria-label="Alertas de inventario"
                        title="Stock bajo y vencimientos"
                    />
                    <span v-if="alertas.total > 0" class="bell-badge">{{ alertas.total }}</span>
                </span>

                <span class="clock" :title="fechaTexto">{{ horaTexto }}</span>

                <AppButton
                    variant="ghost"
                    icon-only
                    :icon="isLight ? Moon : Sun"
                    :aria-label="isLight ? 'Cambiar a modo oscuro' : 'Cambiar a modo claro'"
                    :title="isLight ? 'Modo oscuro' : 'Modo claro'"
                    @click="toggleTheme"
                />

                <AppDropdown align="end">
                    <template #trigger="{ toggle, open }">
                        <button
                            type="button"
                            class="user-chip"
                            :aria-expanded="open"
                            aria-haspopup="menu"
                            aria-label="Menú de usuario"
                            @click="toggle"
                        >
                            <span class="avatar">{{ (user?.nombre ?? '?').slice(0, 1).toUpperCase() }}</span>
                            <span class="user-chip__txt">
                                <span class="user-chip__name">{{ user?.nombre }}</span>
                                <span class="user-chip__role">{{ user?.rol === 'admin' ? 'Administrador' : 'Cajero' }}</span>
                            </span>
                        </button>
                    </template>
                    <template #items="{ close }">
                        <div class="user-panel-head">
                            <span class="user-panel-name">{{ user?.nombre }}</span>
                            <span class="user-panel-meta">{{ user?.usuario }} · {{ sucursal?.nombre }}</span>
                        </div>
                        <Link href="/logout" method="post" as="button" class="menu-item menu-item--danger" role="menuitem" @click="close">
                            <LogOut :size="16" aria-hidden="true" /> Cerrar sesión
                        </Link>
                    </template>
                </AppDropdown>
            </header>

            <div class="content">
                <slot />
            </div>
        </div>

        <ToastStack />
        <ConfirmDialog />
    </div>
</template>

<style scoped>
.layout { display: flex; min-height: 100vh; background: var(--bg); color: var(--fg); }

/* Sidebar */
.sidebar {
    width: 232px; flex: 0 0 232px;
    background: var(--sidebar); border-right: 1px solid var(--line);
    display: flex; flex-direction: column; position: fixed; inset: 0 auto 0 0; height: 100vh;
    z-index: 40; transition: width .2s; overflow: hidden;
}
.sidebar.collapsed { width: 72px; flex-basis: 72px; }
.brand { flex: 0 0 auto; display: flex; align-items: center; gap: 10px; padding: 16px; border-bottom: 1px solid var(--line); }
.brand-icon {
    width: 36px; height: 36px; border-radius: 10px; flex: 0 0 auto;
    background: var(--brand-solid); color: var(--brand-fg);
    display: flex; align-items: center; justify-content: center;
}
.brand-logo { width: 24px; height: 24px; object-fit: contain; }
.brand-text { display: flex; flex-direction: column; line-height: 1.2; min-width: 0; }
.brand-name { font-size: 15px; font-weight: 700; color: var(--fg); }
.brand-sub { font-size: 11px; color: var(--muted); }
.brand-close { margin-left: auto; border: 0; background: transparent; color: var(--muted); padding: 6px; border-radius: 8px; cursor: pointer; }
.brand-close:hover { background: var(--surface-2); color: var(--fg); }
.brand-close:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }

.drawer-sucursal { flex: 0 0 auto; padding: 12px 14px; border-bottom: 1px solid var(--line); }
.drawer-sucursal__label {
    display: block; margin-bottom: 6px; font-size: 10px; font-weight: 700;
    letter-spacing: .08em; text-transform: uppercase; color: var(--muted);
}
.drawer-sucursal__select :deep(.ui-select) { min-height: 38px; font-size: 13px; }
.drawer-sucursal__fija { display: block; font-size: 13.5px; font-weight: 700; color: var(--fg); }

.nav { padding: 12px 10px; display: flex; flex-direction: column; gap: 18px; flex: 1 1 auto; min-height: 0; overflow-y: auto; }
.nav-group { display: flex; flex-direction: column; gap: 2px; }
.nav-group__label {
    padding: 0 10px 6px; font-size: 10px; font-weight: 700; letter-spacing: .1em;
    text-transform: uppercase; color: var(--muted);
}
.nav-item {
    position: relative; display: flex; align-items: center; gap: 10px;
    padding: 9px 10px; border-radius: 10px; color: var(--muted);
    font-size: 13.5px; font-weight: 600; text-decoration: none; white-space: nowrap;
}
.nav-item:hover { background: var(--surface-2); color: var(--fg); text-decoration: none; }
.nav-item:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.nav-item--active { background: var(--brand-soft); color: var(--brand-text); }
.nav-item--active::before {
    content: ''; position: absolute; left: -10px; top: 22%; bottom: 22%;
    width: 3px; border-radius: 0 3px 3px 0; background: var(--brand);
}
.nav-item__icon { flex: 0 0 auto; }
.nav-item__label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.nav-item__kbd {
    margin-left: auto; font-family: inherit; font-size: 10px; font-weight: 700;
    color: var(--muted); background: var(--surface-2);
    border: 1px solid var(--line); padding: 1px 6px; border-radius: 6px;
}
.nav-item--active .nav-item__kbd { color: var(--brand-text); border-color: transparent; background: var(--brand-soft); }

.sidebar-foot { flex: 0 0 auto; padding: 10px; border-top: 1px solid var(--line); display: flex; flex-direction: column; gap: 4px; }
.foot-btn {
    display: flex; align-items: center; gap: 10px; width: 100%;
    padding: 9px 10px; border-radius: 10px; border: 1px solid transparent;
    background: transparent; color: var(--muted); font: inherit; font-size: 13px;
    font-weight: 600; cursor: pointer; text-align: left;
}
.foot-btn:hover { background: var(--surface-2); color: var(--fg); }
.foot-btn:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.foot-btn--danger:hover { background: var(--danger-soft); color: var(--danger-text); }

/* Main + topbar */
.main { flex: 1; min-width: 0; margin-left: 232px; transition: margin .2s; }
.main--expanded { margin-left: 72px; }
.topbar {
    position: sticky; top: 0; z-index: 30;
    display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    padding: 10px 20px;
    background: color-mix(in srgb, var(--surface) 88%, transparent);
    backdrop-filter: blur(8px);
    border-bottom: 1px solid var(--line);
}
.topbar-spacer { flex: 1; min-width: 8px; }
.page-id { display: flex; flex-direction: column; line-height: 1.2; min-width: 0; }
.page-eyebrow { font-size: 10.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
.page-title { font-size: 15px; font-weight: 700; color: var(--fg); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.conn-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: var(--success-soft); color: var(--success-text); font-size: 11px; font-weight: 700; white-space: nowrap; }
.conn-pill--offline { background: var(--warning-soft); color: var(--warning-fg); }
.conn-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.conn-pill--offline .conn-dot { display: none; }

.sucursal-wrap { width: 180px; }
.sucursal-select :deep(.ui-select) { min-height: 36px; font-size: 12.5px; padding-top: 6px; padding-bottom: 6px; }
.sucursal-fija { display: inline-flex; align-items: center; gap: 6px; max-width: 180px; color: var(--muted); font-size: 12.5px; font-weight: 600; }
.sucursal-fija__txt { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.bell-wrap { position: relative; display: inline-flex; }
.bell-badge {
    position: absolute; top: -4px; right: -4px; min-width: 17px; height: 17px; padding: 0 4px;
    border-radius: 999px; background: var(--danger-solid); color: var(--danger-fg);
    font-size: 10px; font-weight: 800; display: flex; align-items: center; justify-content: center;
    pointer-events: none;
}

.clock { font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--fg-2); white-space: nowrap; padding: 0 2px; }

.user-chip {
    display: flex; align-items: center; gap: 8px; padding: 4px 6px;
    border: 1px solid transparent; border-radius: 12px; background: transparent;
    cursor: pointer; font: inherit; text-align: left;
}
.user-chip:hover { background: var(--surface-2); }
.user-chip:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.avatar {
    width: 32px; height: 32px; border-radius: 50%; flex: 0 0 auto;
    background: var(--brand-solid); color: var(--brand-fg);
    display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 13px;
}
.user-chip__txt { display: flex; flex-direction: column; line-height: 1.2; }
.user-chip__name { font-size: 12.5px; font-weight: 700; color: var(--fg); }
.user-chip__role { font-size: 11px; color: var(--muted); }

.user-panel-head { display: flex; flex-direction: column; gap: 2px; padding: 8px 10px 10px; border-bottom: 1px solid var(--line); margin-bottom: 4px; }
.user-panel-name { font-size: 13px; font-weight: 700; color: var(--fg); }
.user-panel-meta { font-size: 11.5px; color: var(--muted); }
.menu-item {
    display: flex; align-items: center; gap: 10px; width: 100%; text-align: left;
    padding: 9px 10px; border-radius: 10px; border: 0; background: transparent;
    color: var(--fg); font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; text-decoration: none;
}
.menu-item:hover { background: var(--surface-2); text-decoration: none; }
.menu-item:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.menu-item--danger { color: var(--danger-text); }

.content { padding: 20px; max-width: 1440px; margin: 0 auto; width: 100%; }

.only-mobile { display: none !important; }
.sidebar-backdrop { display: none; }

/* Escritorio */
@media (min-width: 1024px) {
    .page-eyebrow { display: block; }
}

/* Móvil / tablet: cajón deslizante */
@media (max-width: 1023px) {
    .sidebar {
        width: 264px; flex-basis: 264px;
        transform: translateX(-100%);
        transition: transform .2s ease;
    }
    .sidebar.collapsed { width: 264px; flex-basis: 264px; }
    .sidebar--open { transform: none; box-shadow: var(--shadow-lg); }
    .sidebar-backdrop {
        display: block; position: fixed; inset: 0; z-index: 35;
        background: rgba(2, 6, 23, .5); backdrop-filter: blur(2px);
    }
    .main, .main--expanded { margin-left: 0; }
    .only-mobile { display: inline-flex !important; }
    .page-eyebrow { display: none; }
    .sucursal-wrap, .sucursal-fija, .clock, .conn-text, .user-chip__txt { display: none; }
    .topbar { padding: 8px 12px; gap: 8px; }
    .content { padding: 14px; }
}
@media (max-width: 480px) {
    .page-title { max-width: 110px; }
    .conn-pill { padding: 4px 8px; }
}
</style>
