<script setup>
import { computed, useAttrs } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';

defineOptions({ inheritAttrs: false });

defineProps({
    label: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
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
    <label class="ui-check" :class="[claseContenedor, { 'ui-check--disabled': disabled }]" :style="estiloContenedor">
        <input
            type="checkbox" :checked="model" :disabled="disabled"
            class="ui-check__input" :class="{ 'ui-check__input--invalid': invalid }"
            v-bind="attrsControl"
            @change="alCambiar"
        >
        <span v-if="label || $slots.default" class="ui-check__label"><slot>{{ label }}</slot></span>
    </label>
</template>

<style scoped>
.ui-check { display: inline-flex; align-items: center; gap: 9px; cursor: pointer; font-size: 13.5px; color: var(--fg); min-height: 32px; }
.ui-check--disabled { opacity: .55; cursor: not-allowed; }
.ui-check__input { width: 18px; height: 18px; flex: 0 0 auto; accent-color: var(--brand); cursor: inherit; }
.ui-check__input--invalid { accent-color: var(--danger); }
.ui-check__input:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); border-radius: 4px; }
</style>
