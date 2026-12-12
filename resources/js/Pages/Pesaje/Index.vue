<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft, Beef, Check, CircleCheck, Drumstick, Fish, Ham, History, LayoutGrid, LogOut, Maximize, Minimize,
    PackageOpen, Printer, RefreshCw, Scale, Search, Store, UserRound, X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import { apiGet, money } from '../../lib/api';
import { kilos } from '../../lib/etiquetaPesaje';
import { useInactividad } from '../../lib/useInactividad';
import Historial from './Historial.vue';
import { usePesaje } from './usePesaje';

const props = defineProps({ departamentos: Array, habilitada: Boolean, emision: Boolean });
useInactividad();
const { sucursal, auth, negocio } = usePage().props;
const clavePerfil = 'mm_l60_perfil';
const predeterminado = ['localhost', '127.0.0.1'].includes(location.hostname) ? 'red' : 'balanza';
const perfil = ref(localStorage.getItem(clavePerfil) || predeterminado);
watch(perfil, valor => localStorage.setItem(clavePerfil, valor));
const { producto, peso, ocupado, aviso, cambio, ultimo, esperaCero, pendiente, importe, bloqueado, listo, seleccionar, emitir }
    = usePesaje({ sucursal: sucursal.id, usuario: auth.user.id, negocio: negocio.nombre, habilitada: props.habilitada && props.emision, perfil });
const texto = ref('');
const categoria = ref(0);
const productos = ref([]);
const cargando = ref(false);
const errorCatalogo = ref('');
const imagenesRotas = ref(new Set());
const historial = ref(null);
const completa = ref(false);
const mas = ref(false);
const lista = ref(null);
let pagina = 1;
let busqueda;
let secuencia = 0;

function iconoProducto(p) {
    const nombre = p.descripcion + ' ' + (props.departamentos.find(d => d.id === p.departamento_id)?.nombre ?? '');
    if (/pollo|pechuga|alita|pavo/i.test(nombre)) return Drumstick;
    if (/cerdo|chancho|jamón|chorizo/i.test(nombre)) return Ham;
    if (/pescado|trucha|salmón|tilapia/i.test(nombre)) return Fish;
    return /carne|\bres\b|bife|lomo|cuadril|costilla/i.test(nombre) ? Beef : Scale;
}

async function cargar(numero = 1) {
    clearTimeout(busqueda);
    const turno = ++secuencia;
    cargando.value = true;
    errorCatalogo.value = '';
    const params = new URLSearchParams({ sucursal_id: sucursal.id, page: numero, q: texto.value.trim() });
    if (categoria.value) params.set('departamento_id', categoria.value);
    try {
        const datos = await apiGet('/api/pesajes/productos?' + params);
        if (turno !== secuencia) return;
        pagina = numero;
        mas.value = datos.length === 100;
        productos.value = numero === 1 ? datos : productos.value.concat(datos);
        if (numero === 1 && lista.value) lista.value.scrollTop = 0;
    } catch (e) {
        if (turno === secuencia) errorCatalogo.value = e.status === 401 ? 'Vuelve a iniciar sesión.' : 'No se pudo cargar el catálogo.';
    } finally {
        if (turno === secuencia) cargando.value = false;
    }
}

watch(texto, () => {
    clearTimeout(busqueda);
    secuencia++;
    cargando.value = true;
    busqueda = setTimeout(() => cargar(), 220);
});
watch(categoria, () => cargar());
watch(cambio, valor => { if (valor) cargar(); });
function verPantalla() { completa.value = !!document.fullscreenElement; }
async function alternarPantalla() {
    try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await document.documentElement.requestFullscreen();
    } catch { aviso.value = 'El navegador bloqueó la pantalla completa.'; }
}
onMounted(() => {
    cargar();
    verPantalla();
    document.addEventListener('fullscreenchange', verPantalla);
});
onBeforeUnmount(() => {
    clearTimeout(busqueda);
    secuencia++;
    document.removeEventListener('fullscreenchange', verPantalla);
});

const ayuda = computed(() => {
    if (ocupado.value) return 'Guardando el pesaje…';
    if (pendiente.value) return 'Hay una solicitud sin confirmar. Recupera el folio antes de continuar.';
    if (!props.emision) return 'Emisión pausada. Puedes consultar las etiquetas en Historial.';
    if (!props.habilitada) return 'Activa la báscula en Configuración para esta sucursal.';
    if (esperaCero.value) return 'Retira la bolsa y espera a que la balanza vuelva a cero.';
    if (!producto.value) return 'Selecciona un producto para comenzar.';
    if (!peso.value.vence) return peso.value.gramos === 0 ? 'Coloca la bolsa sobre la balanza.' : peso.value.estado;
    return importe.value > 0 ? 'Una etiqueta de 40 × 30 mm' : 'El importe debe ser mayor que cero.';
});
</script>

<template>
    <Head title="Carnicería · Pesaje" />
    <main class="puesto">
        <header>
            <div class="marca"><Scale :size="27" /></div>
            <div class="titulo"><h1>Carnicería</h1><small>{{ negocio.nombre }}</small></div>
            <span class="dato"><Store :size="17" />{{ sucursal.nombre }}</span>
            <span class="dato"><UserRound :size="17" />{{ auth.user.nombre }}</span>
            <div class="barra">
                <AppButton variant="secondary" size="lg" :icon="History" :disabled="ocupado" @click="historial = ''">Historial</AppButton>
                <AppButton variant="ghost" size="lg" icon-only :icon="completa ? Minimize : Maximize"
                    :aria-label="completa ? 'Salir de pantalla completa' : 'Pantalla completa'" @click="alternarPantalla" />
                <AppButton as="link" href="/dashboard" variant="ghost" size="lg" icon-only :icon="ArrowLeft" aria-label="Volver a Inicio" />
                <AppButton variant="ghost" size="lg" icon-only :icon="LogOut" aria-label="Cerrar sesión" :disabled="ocupado" @click="router.post('/logout')" />
            </div>
        </header>
        <div class="espacio">
            <section class="catalogo" aria-label="Productos a granel">
                <div class="herramientas">
                    <div class="buscar">
                        <Search :size="21" />
                        <input v-model="texto" type="text" placeholder="Buscar producto o código" aria-label="Buscar producto o código"
                            maxlength="120" autocomplete="off" enterkeyhint="search" @keydown.enter="cargar()" />
                        <button v-if="texto" aria-label="Borrar búsqueda" @click="texto = ''"><X :size="20" /></button>
                    </div>
                    <AppButton variant="secondary" :icon="RefreshCw" size="lg" icon-only aria-label="Actualizar productos"
                        :disabled="cargando" @click="cargar()" />
                </div>
                <nav aria-label="Categorías">
                    <button :aria-pressed="categoria === 0" @click="categoria = 0"><LayoutGrid :size="18" />Todos</button>
                    <button v-for="d in departamentos" :key="d.id" :aria-pressed="categoria === d.id" @click="categoria = d.id">{{ d.nombre }}</button>
                </nav>
                <div ref="lista" class="lista" :aria-busy="cargando">
                    <div v-if="errorCatalogo" class="vacio" role="alert">
                        {{ errorCatalogo }}
                        <AppButton variant="secondary" size="lg" :icon="RefreshCw" @click="cargar()">Reintentar</AppButton>
                    </div>
                    <div v-else-if="!productos.length" class="vacio">
                        <PackageOpen :size="42" />
                        <span>{{ cargando ? 'Cargando productos…' : texto || categoria ? 'No se encontraron productos.' : 'No hay productos a granel en esta sucursal.' }}</span>
                        <AppButton v-if="!cargando && (texto || categoria)" variant="secondary" size="lg" @click="texto = ''; categoria = 0">Ver todos</AppButton>
                    </div>
                    <div v-else class="rejilla">
                        <button v-for="p in productos" :key="p.id" class="tarjeta" :aria-pressed="producto?.id === p.id"
                            :disabled="bloqueado || cargando || p.precio_kg <= 0" @click="seleccionar(p)">
                            <div class="foto">
                                <img v-if="p.imagen && !imagenesRotas.has(p.id)" :src="p.imagen" alt="" loading="lazy" @error="imagenesRotas.add(p.id)" />
                                <component :is="iconoProducto(p)" v-else :size="48" :stroke-width="1.45" />
                                <span v-if="producto?.id === p.id" class="check"><Check :size="19" :stroke-width="3" /></span>
                            </div>
                            <strong>{{ p.descripcion }}</strong>
                            <span class="precio">{{ p.precio_kg > 0 ? money(p.precio_kg) + ' / kg' : 'Sin precio' }}</span>
                        </button>
                    </div>
                    <AppButton v-if="mas && !errorCatalogo" class="mt-4" variant="secondary" size="lg" block
                        :loading="cargando" @click="cargar(pagina + 1)">Ver más productos</AppButton>
                </div>
            </section>

            <aside aria-label="Pesaje actual">
                <div class="lectura" :class="{ estable: peso.vence }">
                    <div class="linea">
                        <b>Peso neto</b>
                        <span class="estado" role="status"><i />{{ !props.emision ? 'Emisión pausada' : peso.vence ? 'Estable' : peso.gramos === 0 ? 'En cero' : peso.estado }}</span>
                    </div>
                    <div class="peso num">{{ peso.gramos == null ? '—' : kilos(peso.gramos).split(' ')[0] }} <span>kg</span></div>
                    <div class="regla" aria-hidden="true"></div>
                </div>
                <div class="cuenta">
                    <div class="linea">
                        <small>Producto seleccionado</small>
                        <button v-if="producto && !bloqueado" class="quitar" aria-label="Quitar producto" @click="seleccionar(null)"><X :size="21" /></button>
                    </div>
                    <h2>{{ producto?.descripcion ?? 'Sin seleccionar' }}</h2>
                    <div class="linea unitario"><span>Precio por kilo</span><b>{{ producto ? money(producto.precio_kg) : '—' }}</b></div>
                    <div class="linea total"><b>Importe</b><strong class="num">{{ money(importe) }}</strong></div>
                </div>
                <div class="pie">
                    <p v-if="aviso || cambio" class="aviso" role="alert">{{ aviso || cambio }}</p>
                    <p class="ayuda" aria-live="polite">{{ ayuda }}</p>
                    <AppButton size="xl" block :icon="pendiente ? RefreshCw : Printer" :loading="ocupado"
                        :disabled="!pendiente && !listo" class="imprimir" @click="emitir">
                        {{ ocupado ? 'Procesando…' : pendiente ? 'Recuperar solicitud' : cambio ? 'Confirmar e imprimir' : 'Imprimir etiqueta' }}
                    </AppButton>
                    <button v-if="ultimo" class="ultimo" :disabled="ocupado" @click="historial = ultimo.codigo">
                        <CircleCheck :size="18" /> {{ ultimo.estado === 'anulado' ? 'Anulado' : 'Folio' }} {{ ultimo.codigo }} · {{ money(ultimo.importe) }}
                    </button>
                    <div class="alineacion">
                        <label for="perfil-l60">Alineación</label>
                        <AppSelect id="perfil-l60" v-model="perfil" :disabled="ocupado">
                            <option value="red">PC por red</option>
                            <option value="balanza">En la balanza</option>
                        </AppSelect>
                    </div>
                </div>
            </aside>
        </div>
    </main>
    <Historial v-if="historial !== null" :codigo="historial" :perfil="perfil" :sucursal="sucursal.id" :usuario="auth.user.id"
        :permisos="auth.permisos" :negocio="negocio.nombre" @cerrar="historial = null"
        @anulado="p => { if (ultimo?.codigo === p.codigo) ultimo = p; }" />
</template>

<style scoped>
.puesto { --gap: clamp(14px, 1.8vw, 28px); height: 100dvh; min-height: 560px; display: flex; flex-direction: column; }
button { touch-action: manipulation; cursor: pointer; }
button:disabled { cursor: not-allowed; }
header, .barra, .dato, .herramientas, .buscar, nav, nav button, .linea, .estado, .ultimo, .alineacion { display: flex; align-items: center; }
header { gap: 14px; padding: 12px var(--gap); background: var(--surface); border-bottom: 1px solid var(--line); }
.marca, .buscar button, .check, .quitar { display: grid; place-items: center; }
.marca { background: var(--brand-solid); color: var(--brand-fg); width: 46px; height: 46px; border-radius: 14px; flex: none; }
.titulo { min-width: 0; }
h1 { font-size: 21px; font-weight: 750; letter-spacing: -.5px; line-height: 1.15; }
.titulo small, .dato { color: var(--muted); font-size: 14px; }
.titulo small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dato { gap: 7px; padding-left: 18px; border-left: 1px solid var(--line); color: var(--fg-2); max-width: 20vw; overflow-wrap: anywhere; }
.barra { margin-left: auto; gap: 5px; }
.espacio { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0,1fr) clamp(354px,35%,530px); gap: var(--gap); padding: var(--gap); }
.catalogo, aside, .lista { min-height: 0; min-width: 0; }
.catalogo, aside { display: flex; flex-direction: column; }
.herramientas { gap: 10px; }
.buscar { flex: 1; gap: 12px; min-width: 0; padding: 0 4px 0 16px; border-radius: 14px; background: var(--surface); border: 1px solid var(--line-strong); color: var(--muted); }
.buscar:focus-within { border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.buscar input { flex: 1; width: 0; outline: none; height: 50px; color: var(--fg); font-size: 17px; }
.buscar input::placeholder { color: var(--muted); }
.buscar button, .quitar { width: 44px; height: 44px; color: var(--muted); }
nav { overflow-x: auto; gap: 9px; padding: 14px 2px; flex: none; }
nav button { height: 45px; gap: 8px; font-weight: 600; padding: 0 18px; border-radius: 24px; background: var(--surface); border: 1px solid var(--line); white-space: nowrap; }
nav button[aria-pressed=true] { background: var(--brand-solid); color: var(--brand-fg); border-color: transparent; }
.lista { overflow: auto; padding: 3px; }
.rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%,clamp(150px,14vw,210px)),1fr)); gap: 14px; }
.tarjeta { overflow: hidden; border-radius: var(--radius-lg); border: 1px solid var(--line); box-shadow: var(--shadow-sm); background: var(--surface); text-align: left; display: flex; flex-direction: column; }
.tarjeta:active:not(:disabled) { transform: scale(.98); }
.tarjeta[aria-pressed=true] { border-color: var(--brand); box-shadow: 0 0 0 2px var(--brand); background: var(--brand-soft); }
.foto { width: 100%; height: clamp(88px, 14vh, 148px); display: grid; place-items: center; color: var(--muted); background: var(--surface-2); position: relative; overflow: hidden; }
.foto img { width: 100%; height: 100%; object-fit: cover; position: absolute; }
.foto :deep(.lucide-beef), .foto :deep(.lucide-ham) { color: var(--danger-text); }
.foto :deep(.lucide-drumstick) { color: var(--warning-fg); }
.foto :deep(.lucide-fish) { color: var(--brand-text); }
.foto > svg { fill: color-mix(in srgb, currentColor 9%, transparent); }
.check { position: absolute; top: 9px; right: 9px; border-radius: 50%; background: var(--brand-solid); color: var(--brand-fg); width: 30px; height: 30px; }
.tarjeta strong { font-size: 17px; padding: 13px 14px 5px; line-height: 1.2; overflow-wrap: anywhere; }
.precio { color: var(--brand-text); font-weight: 700; margin-top: auto; padding: 0 14px 13px; }
.vacio { display: grid; justify-items: center; padding: 32px; gap: 14px; color: var(--muted); text-align: center; }
aside { --pad: clamp(16px, 2vw, 30px); overflow: auto; border: 1px solid var(--line); border-radius: 20px; background: var(--surface); box-shadow: var(--shadow-sm); }
.lectura { padding: var(--pad); background: var(--surface-sunken); border-bottom: 1px solid var(--line); }
.linea { justify-content: space-between; gap: 10px; }
.estado { font-size: 14px; color: var(--warning-fg); font-weight: 650; gap: 7px; max-width: 65%; line-height: 1.2; }
.estado i { width: 9px; height: 9px; background: currentColor; border-radius: 50%; flex: none; }
.estable .estado, .estable .peso { color: var(--success-text); }
.peso { font-weight: 750; font-size: clamp(54px, min(6.8vw, 12vh), 96px); letter-spacing: -.045em; text-align: right; line-height: 1.35; margin: 5px 0 10px; }
.peso span { font-size: .42em; font-weight: 550; letter-spacing: 0; }
.regla { height: 13px; background: repeating-linear-gradient(to right,var(--line-strong) 0 1px,transparent 1px 40px),repeating-linear-gradient(to right,var(--line) 0 1px,transparent 1px 8px) left bottom / 100% 6px no-repeat; }
.cuenta { padding: 10px var(--pad) 0; }
.cuenta .linea:first-child { min-height: 44px; }
.cuenta small { font-size: 14px; font-weight: 600; color: var(--muted); }
h2 { font-size: clamp(21px,2vw,30px); line-height: 1.15; font-weight: 720; overflow-wrap: anywhere; }
.unitario { padding: 14px 0 20px; color: var(--fg-2); font-size: 17px; border-bottom: 1px dashed var(--line-strong); }
.total { padding-top: 14px; font-size: 19px; }
.total strong { font-size: clamp(27px,3vw,46px); letter-spacing: -.03em; overflow-wrap: anywhere; line-height: 1.2; }
.pie { margin-top: auto; padding: 14px var(--pad) 0; text-align: center; }
.ayuda, .aviso { font-size: 15px; color: var(--fg-2); margin-bottom: 12px; line-height: 1.3; }
.aviso { color: var(--warning-fg); background: var(--warning-soft); border-radius: 10px; padding: 10px; }
.pie .imprimir { min-height: 64px; font-size: 19px; white-space: normal; padding: 10px; }
.ultimo, .alineacion { width: 100%; min-height: 50px; justify-content: center; font-size: 14px; color: var(--muted); gap: 7px; }
.alineacion { justify-content: space-between; padding: 8px 0; }
.alineacion .ui-select-wrap { width: 60%; }
.ultimo { color: var(--brand-text); font-weight: 650; }
@media (max-height: 720px) {
    .puesto { --gap: 12px; }
    header { padding-block: 7px; }
    .lectura { padding-block: 12px; }
    .peso { margin: 0; line-height: 1.1; }
    .cuenta { padding-top: 3px; }
    .unitario { padding: 8px 0; }
    .total { padding-top: 8px; }
    .pie .imprimir { min-height: 54px; }
    .ultimo { min-height: 42px; }
}
@media (max-width: 960px) {
    .dato { display: none; }
    .rejilla { gap: 10px; }
}
@media (max-width: 740px) {
    .puesto { height: auto; }
    header { gap: 8px; padding: 9px; flex-wrap: wrap; }
    .marca, .barra > :nth-child(2) { display: none; }
    .titulo { flex: 1; }
    h1 { font-size: 18px; }
    .barra { gap: 0; }
    .espacio { grid-template-columns: 1fr; gap: 12px; padding: 12px; }
    .catalogo { height: 42dvh; min-height: 268px; }
    nav { padding-block: 8px; }
    .foto { height: 60px; }
    .tarjeta strong, .precio { font-size: 15px; padding: 7px 9px; }
    .precio { padding-top: 0; }
    .lectura { padding-block: 11px; }
    .peso { font-size: 48px; line-height: 1; margin: 3px 0; }
    .cuenta { padding-top: 0; }
    .unitario, .total { padding: 5px 0; }
    .pie { padding-block: 8px 14px; }
}
</style>
