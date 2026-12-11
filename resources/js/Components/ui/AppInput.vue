<script setup>
import { computed, inject, ref, useAttrs } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';

// inheritAttrs:false evita que los attrs se apliquen DOS veces (raíz + control).
// class/style van al contenedor; el resto (id, listeners, aria-*) solo al <input>.
defineOptions({ inheritAttrs: false });

defineProps({
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    autocomplete: { type: String, default: 'off' },
    invalid: { type: Boolean, default: false },
    size: { type: String, default: 'md' }, // md|lg
});

const [model, modifiers] = defineModel({ default: '' });
const attrs = useAttrs();
const inputEl = ref(null);
const field = inject('uiField', null);

const claseContenedor = computed(() => attrs.class);
const estiloContenedor = computed(() => attrs.style);
// Si el control ya trae su propio nombre (aria-label), no consume el id del
// AppField: evita ids duplicados en campos compuestos (p. ej. monto + tipo).
const usaCampo = computed(() => !attrs.id && !attrs['aria-label'] && !attrs['aria-labelledby']);
const controlId = computed(() => attrs.id ?? (usaCampo.value ? field?.controlId?.value : undefined));
const controlDescribedBy = computed(() => attrs['aria-describedby'] ?? (usaCampo.value ? field?.describedBy?.value : undefined));
const attrsControl = computed(() => {
    const { class: _class, style: _style, onInput: _onInput, id: _id, 'aria-describedby': _describedBy, ...resto } = attrs;
    return resto;
});
const handlerInputPadre = computed(() => attrs.onInput);

function onInput(e) {
    let valor = e.target.value;
    if (modifiers.number) {
        const n = parseFloat(valor);
        valor = Number.isNaN(n) ? valor : n;
    }
    if (modifiers.trim) valor = String(valor).trim();
    // Primero actualizar el modelo y luego el listener del padre (lee el valor nuevo).
    model.value = valor;
    invocarHandler(handlerInputPadre.value, e);
}

defineExpose({
    focus: () => inputEl.value?.focus(),
    select: () => inputEl.value?.select(),
    inputEl,
});
</script>

<template>
    <span class="ui-input-wrap" :class="[claseContenedor, { 'ui-input-wrap--lg': size === 'lg' }]" :style="estiloContenedor">
        <span v-if="$slots.prefix" class="ui-input-wrap__prefix"><slot name="prefix" /></span>
        <input
            ref="inputEl"
            :id="controlId"
            :type="type"
            :value="model"
            :placeholder="placeholder"
            :disabled="disabled"
            :readonly="readonly"
            :required="required"
            :autocomplete="autocomplete"
            class="ui-input"
            :class="{ 'ui-input--invalid': invalid, 'ui-input--lg': size === 'lg', 'ui-input--prefix': $slots.prefix, 'ui-input--suffix': $slots.suffix }"
            :aria-describedby="controlDescribedBy"
            v-bind="attrsControl"
            @input="onInput"
        >
        <span v-if="$slots.suffix" class="ui-input-wrap__suffix"><slot name="suffix" /></span>
    </span>
</template>

<style scoped>
.ui-input-wrap { position: relative; display: block; width: 100%; }
.ui-input-wrap__prefix, .ui-input-wrap__suffix {
    position: absolute; top: 50%; transform: translateY(-50%);
    display: inline-flex; align-items: center; color: var(--muted); pointer-events: none;
}
.ui-input-wrap__prefix { left: 12px; }
.ui-input-wrap__suffix { right: 12px; }
.ui-input {
    width: 100%; min-height: 40px;
    background: var(--surface-sunken); color: var(--fg);
    border: 1px solid var(--line-strong); border-radius: var(--radius-control);
    padding: 9px 12px; font: inherit; font-size: 14px;
    transition: border-color .15s, box-shadow .15s;
}
.ui-input--prefix { padding-left: 36px; }
.ui-input--suffix { padding-right: 36px; }
.ui-input--lg { min-height: 52px; font-size: 16px; padding-top: 12px; padding-bottom: 12px; }
.ui-input::placeholder { color: var(--muted); }
.ui-input:hover:not(:disabled) { border-color: var(--muted); }
.ui-input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.ui-input:disabled { opacity: .6; cursor: not-allowed; }
.ui-input--invalid { border-color: var(--danger); }
.ui-input--invalid:focus { box-shadow: 0 0 0 3px color-mix(in srgb, var(--danger) 25%, transparent); }
</style>
