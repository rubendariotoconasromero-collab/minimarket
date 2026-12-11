<script setup>
import { ChevronDown } from 'lucide-vue-next';
import { computed, inject, ref, useAttrs } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';

defineOptions({ inheritAttrs: false });

defineProps({
    modelValue: { type: [String, Number], default: '' },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);
const attrs = useAttrs();
const selectEl = ref(null);
const field = inject('uiField', null);

const claseContenedor = computed(() => attrs.class);
const estiloContenedor = computed(() => attrs.style);
const usaCampo = computed(() => !attrs.id && !attrs['aria-label'] && !attrs['aria-labelledby']);
const controlId = computed(() => attrs.id ?? (usaCampo.value ? field?.controlId?.value : undefined));
const controlDescribedBy = computed(() => attrs['aria-describedby'] ?? (usaCampo.value ? field?.describedBy?.value : undefined));
const attrsControl = computed(() => {
    const { class: _class, style: _style, onChange: _onChange, id: _id, 'aria-describedby': _describedBy, ...resto } = attrs;
    return resto;
});
const handlerChangePadre = computed(() => attrs.onChange);

function onChange(e) {
    // Primero el v-model, luego el @change del padre.
    emit('update:modelValue', e.target.value);
    invocarHandler(handlerChangePadre.value, e);
}

defineExpose({
    focus: () => selectEl.value?.focus(),
    selectEl,
});
</script>

<template>
    <span class="ui-select-wrap" :class="claseContenedor" :style="estiloContenedor">
        <select
            ref="selectEl"
            :id="controlId"
            :value="modelValue"
            :disabled="disabled"
            :required="required"
            class="ui-select"
            :class="{ 'ui-select--invalid': invalid }"
            :aria-describedby="controlDescribedBy"
            v-bind="attrsControl"
            @change="onChange"
        >
            <slot />
        </select>
        <ChevronDown :size="16" class="ui-select-wrap__chevron" aria-hidden="true" />
    </span>
</template>

<style scoped>
.ui-select-wrap { position: relative; display: block; width: 100%; }
.ui-select-wrap__chevron {
    position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
    color: var(--muted); pointer-events: none;
}
.ui-select {
    width: 100%; min-height: 40px;
    background: var(--surface-sunken); color: var(--fg);
    border: 1px solid var(--line-strong); border-radius: var(--radius-control);
    padding: 9px 32px 9px 12px; font: inherit; font-size: 14px;
    appearance: none;
    transition: border-color .15s, box-shadow .15s;
}
.ui-select:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.ui-select:disabled { opacity: .6; cursor: not-allowed; }
.ui-select--invalid { border-color: var(--danger); }
</style>
