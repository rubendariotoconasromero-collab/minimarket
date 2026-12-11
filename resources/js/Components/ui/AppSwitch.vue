<script setup>
import { computed, useAttrs } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';

defineOptions({ inheritAttrs: false });

defineProps({
    label: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
});
const model = defineModel({ type: Boolean, default: false });
const attrs = useAttrs();

const claseContenedor = computed(() => attrs.class);
const estiloContenedor = computed(() => attrs.style);
const attrsControl = computed(() => {
    const { class: _class, style: _style, onChange: _onChange, ...resto } = attrs;
    return resto;
});
const handlerChangePadre = computed(() => attrs.onChange);

function alCambiar(e) {
    model.value = e.target.checked;
    invocarHandler(handlerChangePadre.value, e);
}
</script>

<template>
    <label class="ui-switch" :class="[claseContenedor, { 'ui-switch--disabled': disabled }]" :style="estiloContenedor">
        <input
            type="checkbox" role="switch" :checked="model" :disabled="disabled"
            class="ui-switch__input"
            v-bind="attrsControl"
            @change="alCambiar"
        >
        <span class="ui-switch__track" aria-hidden="true"><span class="ui-switch__knob"></span></span>
        <span v-if="label || $slots.default" class="ui-switch__label"><slot>{{ label }}</slot></span>
    </label>
</template>

<style scoped>
.ui-switch { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13.5px; color: var(--fg); min-height: 32px; }
.ui-switch--disabled { opacity: .55; cursor: not-allowed; }
.ui-switch__input { position: absolute; opacity: 0; width: 0; height: 0; }
.ui-switch__track {
    width: 44px; height: 24px; border-radius: 999px; flex: 0 0 auto;
    background: var(--line-strong); display: inline-flex; align-items: center; padding: 3px;
    transition: background .15s;
}
.ui-switch__knob { width: 18px; height: 18px; border-radius: 50%; background: var(--brand-fg); transition: transform .15s; }
.ui-switch__input:checked + .ui-switch__track { background: var(--success-solid); }
.ui-switch__input:checked + .ui-switch__track .ui-switch__knob { transform: translateX(20px); }
.ui-switch__input:focus-visible + .ui-switch__track { box-shadow: 0 0 0 3px var(--ring); }
@media (prefers-reduced-motion: reduce) { .ui-switch__knob, .ui-switch__track { transition: none; } }
</style>
