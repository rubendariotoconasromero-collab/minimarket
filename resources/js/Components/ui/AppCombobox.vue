<script setup>
import { Loader2 } from 'lucide-vue-next';
import { computed, inject, onBeforeUnmount, ref, useAttrs, useId, watch } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';

// class/style al contenedor; el resto (id, name, aria-*, listeners) solo al <input>.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    options: { type: Array, default: () => [] }, // strings u objetos { value, label }
    placeholder: { type: String, default: '' },
    size: { type: String, default: 'md' },
    disabled: { type: Boolean, default: false },
    emptyLabel: { type: String, default: 'Sin resultados' },
    filter: { type: Boolean, default: true }, // false = búsqueda remota (el padre filtra)
    loading: { type: Boolean, default: false },
});
const emit = defineEmits(['select', 'submit-query', 'search', 'update:query']);
const model = defineModel({ type: [String, Number], default: '' });

const attrs = useAttrs();
const field = inject('uiField', null);
const abierto = ref(false);
const consulta = ref('');
const activo = ref(0);
const elegidoManualmente = ref(false);
const inputEl = ref(null);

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
let timerBlur = null;

const normalizar = (op) => (typeof op === 'string' ? { value: op, label: op } : op);
const opciones = computed(() => props.options.map(normalizar));
const filtradas = computed(() => {
    if (!props.filter) return opciones.value;
    const q = consulta.value.trim().toLowerCase();
    return q ? opciones.value.filter((o) => String(o.label).toLowerCase().includes(q)) : opciones.value;
});

function etiquetaDe(valor) {
    const op = opciones.value.find((o) => o.value === valor);
    return op ? String(op.label) : '';
}

watch(() => model.value, (v) => {
    const etiqueta = etiquetaDe(v);
    if (etiqueta) consulta.value = etiqueta;
}, { immediate: true });

// Resultados remotos: volver a la primera opción al llegar nuevas opciones
watch(() => props.options, () => { activo.value = 0; }, { deep: true });

function elegir(op) {
    model.value = op.value;
    consulta.value = String(op.label);
    abierto.value = false;
    emit('select', op);
}

function alEscribir(e) {
    consulta.value = e.target.value;
    abierto.value = true;
    activo.value = 0;
    // Tras una nueva búsqueda no hay opción "marcada": un Enter (p. ej. escaneo)
    // no debe elegir un resultado viejo.
    elegidoManualmente.value = false;
    emit('update:query', consulta.value);
    emit('search', consulta.value);
    invocarHandler(handlerInputPadre.value, e);
}

function alEnfocar() {
    clearTimeout(timerBlur);
    abierto.value = true;
    activo.value = 0;
    elegidoManualmente.value = false;
}

function marcarActivo(i) {
    activo.value = i;
    elegidoManualmente.value = true;
}

function alPerderFoco() {
    clearTimeout(timerBlur);
    timerBlur = setTimeout(() => { abierto.value = false; }, 120);
}

function onKeydown(e) {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        abierto.value = true;
        marcarActivo(Math.min(activo.value + 1, filtradas.value.length - 1));
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        marcarActivo(Math.max(activo.value - 1, 0));
    } else if (e.key === 'Enter') {
        e.preventDefault();
        // Local: Enter toma la opción marcada (o la primera). Remoto (filter=false):
        // solo elige si el usuario la marcó con ↑/↓ o el mouse tras la última búsqueda.
        const puedeElegir = props.filter
            ? abierto.value && !!filtradas.value[activo.value]
            : elegidoManualmente.value && abierto.value && !!filtradas.value[activo.value];
        if (puedeElegir) elegir(filtradas.value[activo.value]);
        else emit('submit-query', consulta.value);
    } else if (e.key === 'Escape') {
        abierto.value = false;
    }
}

onBeforeUnmount(() => clearTimeout(timerBlur));

defineExpose({ focus: () => inputEl.value?.focus(), inputEl });
</script>

<template>
    <div class="ui-combobox" :class="claseContenedor" :style="estiloContenedor">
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
            :aria-activedescendant="abierto && filtradas[activo] ? `${idLista}-opt-${activo}` : undefined"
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
            <div v-if="loading" class="ui-combobox__loading" role="status">
                <Loader2 :size="16" class="ui-combobox__spinner" aria-hidden="true" /> Buscando…
            </div>
            <button
                v-for="(op, i) in filtradas" :id="`${idLista}-opt-${i}`" :key="String(op.value)" type="button"
                role="option" :aria-selected="i === activo"
                class="ui-combobox__option" :class="{ 'ui-combobox__option--active': i === activo }"
                @mousedown.prevent="elegir(op)"
                @mouseenter="marcarActivo(i)"
            >
                <slot name="option" :option="op" :active="i === activo">{{ op.label }}</slot>
            </button>
            <div v-if="!filtradas.length && !loading" class="ui-combobox__empty">{{ emptyLabel }}</div>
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
    max-height: 280px; overflow-y: auto;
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
