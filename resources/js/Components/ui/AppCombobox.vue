<script setup>
import { Loader2 } from 'lucide-vue-next';
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, useAttrs, useId, watch } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';
import { useBusquedaEnVivo } from '../../lib/useBusquedaEnVivo';

// class/style al contenedor; el resto (id, name, aria-*, listeners) solo al <input>.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    options: { type: Array, default: () => [] }, // strings u objetos { value, label }
    search: { type: Function, default: null }, // búsqueda remota: (texto) => promesa
    placeholder: { type: String, default: '' },
    size: { type: String, default: 'md' },
    disabled: { type: Boolean, default: false },
    emptyLabel: { type: String, default: 'Sin resultados' },
    filter: { type: Boolean, default: true }, // modo local: filtrar options por texto
    loading: { type: Boolean, default: false },
    debounce: { type: Number, default: 220 },
    minChars: { type: Number, default: 1 },
    keepFocus: { type: Boolean, default: true },
    clearOnSelect: { type: Boolean, default: true },
    clearOnSubmit: { type: Boolean, default: false },
    allowFreeText: { type: Boolean, default: false },
});
const emit = defineEmits(['select', 'submit-query', 'search', 'update:query']);
const model = defineModel({ type: [String, Number], default: '' });

const attrs = useAttrs();
const field = inject('uiField', null);
const raiz = ref(null);
const inputEl = ref(null);
const activo = ref(-1);
const elegidoManualmente = ref(false);
let timerBlur = null;

const esRemoto = computed(() => typeof props.search === 'function');
const busqueda = useBusquedaEnVivo({
    buscar: (texto) => props.search(texto),
    debounce: props.debounce,
    minChars: props.minChars,
});
const consultaLocal = ref('');
const abiertoLocal = ref(false);
const consulta = computed(() => (esRemoto.value ? busqueda.consulta.value : consultaLocal.value));
const abierto = computed(() => (esRemoto.value ? busqueda.abierto.value : abiertoLocal.value));
const cargando = computed(() => (esRemoto.value ? busqueda.cargando.value : props.loading));

const claseContenedor = computed(() => attrs.class);
const estiloContenedor = computed(() => attrs.style);
const usaCampo = computed(() => !attrs.id && !attrs['aria-label'] && !attrs['aria-labelledby']);
const controlId = computed(() => attrs.id ?? (usaCampo.value ? field?.controlId?.value : undefined));
const controlDescribedBy = computed(() => attrs['aria-describedby'] ?? (usaCampo.value ? field?.describedBy?.value : undefined));
const attrsControl = computed(() => {
    const { class: _class, style: _style, onInput: _onInput, id: _id, 'aria-describedby': _describedBy, ...resto } = attrs;
    return resto;
});
const handlerInputPadre = computed(() => attrs.onInput);
const idBase = useId();
const idLista = computed(() => `ui-cb-${String(idBase).replace(/[^a-zA-Z0-9_-]/g, '')}`);

const normalizar = (op) => (typeof op === 'string' ? { value: op, label: op } : op);
const opciones = computed(() => props.options.map(normalizar));
const filtradas = computed(() => {
    if (esRemoto.value) return busqueda.resultados.value;
    if (!props.filter) return opciones.value;
    const q = consultaLocal.value.trim().toLowerCase();
    return q ? opciones.value.filter((o) => String(o.label).toLowerCase().includes(q)) : opciones.value;
});
const sinResultados = computed(() => {
    if (cargando.value || filtradas.value.length > 0) return false;
    return esRemoto.value ? busqueda.buscado.value : consulta.value.trim().length >= props.minChars;
});

watch(filtradas, () => {
    if (activo.value >= filtradas.value.length) activo.value = -1;
});

watch(() => model.value, (v) => {
    if (esRemoto.value) return;
    const op = opciones.value.find((o) => o.value === v);
    if (op) consultaLocal.value = String(op.label);
}, { immediate: true });

function cerrar() {
    if (esRemoto.value) busqueda.cerrar();
    else abiertoLocal.value = false;
    elegidoManualmente.value = false;
}

function abrir() {
    if (esRemoto.value) busqueda.abrir();
    else if (consultaLocal.value.trim().length >= props.minChars) abiertoLocal.value = true;
}

function limpiar() {
    if (esRemoto.value) busqueda.limpiar();
    else {
        consultaLocal.value = '';
        abiertoLocal.value = false;
    }
    activo.value = -1;
    elegidoManualmente.value = false;
}

function setQuery(texto) {
    const valor = String(texto ?? '');
    if (esRemoto.value) {
        busqueda.consulta.value = valor;
        busqueda.cerrar();
    } else {
        consultaLocal.value = valor;
        abiertoLocal.value = false;
    }
    activo.value = -1;
    elegidoManualmente.value = false;
}

function mostrarResultados(texto, resultados) {
    const valor = String(texto ?? '');
    if (esRemoto.value) {
        busqueda.mostrar(valor, resultados);
    } else {
        consultaLocal.value = valor;
        abiertoLocal.value = true;
    }
    activo.value = -1;
    elegidoManualmente.value = false;
    nextTick(() => inputEl.value?.focus());
}

function alEscribir(e) {
    const texto = e.target.value;
    if (esRemoto.value) {
        busqueda.alEscribir(texto);
    } else {
        consultaLocal.value = texto;
        abiertoLocal.value = texto.trim().length >= props.minChars;
    }
    activo.value = -1;
    elegidoManualmente.value = false;
    emit('update:query', texto);
    emit('search', texto);
    invocarHandler(handlerInputPadre.value, e);
}

function alEnfocar() {
    clearTimeout(timerBlur);
}

function marcarActivo(i) {
    activo.value = i;
    elegidoManualmente.value = true;
    nextTick(() => {
        document.getElementById(`${idLista.value}-opt-${i}`)?.scrollIntoView?.({ block: 'nearest' });
    });
}

function valorDe(op) {
    return op?.value ?? op?.id ?? op?.label ?? op?.descripcion;
}

function elegir(op) {
    if (!op) return;
    const valor = valorDe(op);
    if (valor !== undefined) model.value = valor;
    const etiqueta = op.label ?? op.descripcion ?? op.nombre;
    if (etiqueta !== undefined) {
        if (esRemoto.value) busqueda.consulta.value = String(etiqueta);
        else consultaLocal.value = String(etiqueta);
    }

    cerrar();
    emit('select', op);
    if (props.clearOnSelect) limpiar();
    if (props.keepFocus) nextTick(() => inputEl.value?.focus());
}

function alPerderFoco() {
    clearTimeout(timerBlur);
    if (!abierto.value) return;
    timerBlur = setTimeout(cerrar, 120);
}

function onKeydown(e) {
    if (e.key === 'ArrowDown') {
        if (!abierto.value) abrir();
        if (!abierto.value) return;
        e.preventDefault();
        const total = filtradas.value.length;
        if (total) marcarActivo(activo.value >= total - 1 ? 0 : activo.value + 1);
    } else if (e.key === 'ArrowUp') {
        if (!abierto.value) return;
        e.preventDefault();
        const total = filtradas.value.length;
        if (total) marcarActivo(activo.value <= 0 ? total - 1 : activo.value - 1);
    } else if (e.key === 'Home' || e.key === 'End') {
        if (!abierto.value) return;
        e.preventDefault();
        if (filtradas.value.length) {
            marcarActivo(e.key === 'Home' ? 0 : filtradas.value.length - 1);
        }
    } else if (e.key === 'Enter') {
        e.preventDefault();
        if (abierto.value && elegidoManualmente.value && filtradas.value[activo.value]) {
            elegir(filtradas.value[activo.value]);
        } else {
            const texto = consulta.value;
            // Un CR+LF del lector o un Enter de más no deben buscar vacío.
            if (!texto.trim()) {
                cerrar();
                return;
            }
            // El debounce pendiente no debe ejecutarse después del Enter
            // (lector de códigos / balanza): la acción la hace el submit.
            if (props.clearOnSubmit) limpiar();
            else if (esRemoto.value) busqueda.cerrar();
            emit('submit-query', texto);
        }
    } else if (e.key === 'Escape') {
        if (abierto.value) {
            e.preventDefault();
            e.stopPropagation();
            cerrar();
        }
    }
}

function alPointerDownFuera(e) {
    if (abierto.value && raiz.value && !raiz.value.contains(e.target)) cerrar();
}

onMounted(() => document.addEventListener('pointerdown', alPointerDownFuera, true));
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', alPointerDownFuera, true);
    clearTimeout(timerBlur);
});

defineExpose({
    focus: () => inputEl.value?.focus(),
    cerrar,
    limpiar,
    setQuery,
    mostrarResultados,
    inputEl,
});
</script>

<template>
    <div ref="raiz" class="ui-combobox" :class="claseContenedor" :style="estiloContenedor">
        <span v-if="$slots.prefix" class="ui-combobox__prefix"><slot name="prefix" /></span>
        <input
            ref="inputEl"
            :id="controlId"
            :value="consulta"
            type="text"
            :aria-describedby="controlDescribedBy"
            v-bind="attrsControl"
            role="combobox"
            aria-autocomplete="list"
            aria-haspopup="listbox"
            :aria-expanded="abierto"
            :aria-controls="idLista"
            :aria-activedescendant="abierto && activo >= 0 && filtradas[activo] ? `${idLista}-opt-${activo}` : undefined"
            :placeholder="placeholder"
            :disabled="disabled"
            class="ui-combobox__input"
            :class="{ 'ui-combobox__input--prefix': $slots.prefix, 'ui-combobox__input--lg': size === 'lg' }"
            autocomplete="off"
            @focus="alEnfocar"
            @input="alEscribir($event)"
            @keydown="onKeydown"
            @blur="alPerderFoco"
        >
        <div v-if="abierto" :id="idLista" class="ui-combobox__list" role="listbox">
            <div v-if="cargando" class="ui-combobox__loading" role="status">
                <Loader2 :size="16" class="ui-combobox__spinner" aria-hidden="true" /> Buscando…
            </div>
            <template v-else>
                <button
                    v-for="(op, i) in filtradas" :id="`${idLista}-opt-${i}`" :key="String(valorDe(op) ?? i)" type="button"
                    role="option" :aria-selected="i === activo"
                    class="ui-combobox__option" :class="{ 'ui-combobox__option--active': i === activo }"
                    @mousedown.prevent="elegir(op)"
                    @mouseenter="marcarActivo(i)"
                >
                    <slot name="option" :option="op" :active="i === activo">{{ op.label ?? op.descripcion ?? op.value }}</slot>
                </button>
                <slot v-if="sinResultados" name="empty">
                    <div class="ui-combobox__empty">{{ emptyLabel }}</div>
                </slot>
            </template>
        </div>
    </div>
</template>

<style scoped>
.ui-combobox { position: relative; width: 100%; }
.ui-combobox__prefix {
    position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
    display: inline-flex; color: var(--muted); pointer-events: none;
}
.ui-combobox__input {
    width: 100%; min-height: 40px;
    background: var(--surface-sunken); color: var(--fg);
    border: 1px solid var(--line-strong); border-radius: var(--radius-control);
    padding: 9px 12px; font: inherit; font-size: 14px;
}
.ui-combobox__input--prefix { padding-left: 36px; }
.ui-combobox__input--lg { min-height: 52px; font-size: 16px; }
.ui-combobox__input::placeholder { color: var(--muted); }
.ui-combobox__input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.ui-combobox__list {
    position: absolute; left: 0; right: 0; top: calc(100% + 6px); z-index: 60;
    max-height: 320px; overflow-y: auto; overscroll-behavior: contain;
    background: var(--surface); border: 1px solid var(--line); border-radius: 14px;
    box-shadow: var(--shadow-lg); padding: 6px;
}
.ui-combobox__option {
    display: flex; align-items: center; gap: 10px; width: 100%; text-align: left;
    padding: 9px 10px; border-radius: 10px; border: 0; background: transparent;
    color: var(--fg); font: inherit; font-size: 13.5px; cursor: pointer;
}
.ui-combobox__option--active { background: var(--surface-2); }
.ui-combobox__empty { padding: 10px; font-size: 13px; color: var(--muted); }
.ui-combobox__loading {
    display: flex; align-items: center; gap: 8px;
    padding: 10px; font-size: 13px; color: var(--muted);
}
.ui-combobox__spinner { animation: ui-cb-spin .8s linear infinite; }
@keyframes ui-cb-spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .ui-combobox__spinner { animation: none; } }
</style>
