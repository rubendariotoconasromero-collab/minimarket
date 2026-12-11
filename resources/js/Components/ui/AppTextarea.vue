<script setup>
import { computed, inject, ref, useAttrs } from 'vue';
import { invocarHandler } from '../../lib/eventHandlers';

// Raíz única (<textarea>): attrs una sola vez, sin duplicados.
defineOptions({ inheritAttrs: false });

defineProps({
    rows: { type: Number, default: 3 },
    placeholder: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});
const model = defineModel({ default: '' });
const attrs = useAttrs();
const el = ref(null);
const field = inject('uiField', null);

const usaCampo = computed(() => !attrs.id && !attrs['aria-label'] && !attrs['aria-labelledby']);
const controlId = computed(() => attrs.id ?? (usaCampo.value ? field?.controlId?.value : undefined));
const controlDescribedBy = computed(() => attrs['aria-describedby'] ?? (usaCampo.value ? field?.describedBy?.value : undefined));
const attrsControl = computed(() => {
    const { onInput: _onInput, id: _id, 'aria-describedby': _describedBy, ...resto } = attrs;
    return resto;
});
const handlerInputPadre = computed(() => attrs.onInput);

function alEscribir(e) {
    model.value = e.target.value;
    invocarHandler(handlerInputPadre.value, e);
}

defineExpose({ focus: () => el.value?.focus(), inputEl: el });
</script>

<template>
    <textarea
        ref="el"
        :id="controlId"
        :value="model"
        :rows="rows"
        :placeholder="placeholder"
        :disabled="disabled"
        :required="required"
        class="ui-textarea"
        :class="{ 'ui-textarea--invalid': invalid }"
        :aria-describedby="controlDescribedBy"
        v-bind="attrsControl"
        @input="alEscribir"
    ></textarea>
</template>

<style scoped>
.ui-textarea {
    width: 100%; min-height: 40px; resize: vertical;
    background: var(--surface-sunken); color: var(--fg);
    border: 1px solid var(--line-strong); border-radius: var(--radius-control);
    padding: 9px 12px; font: inherit; font-size: 14px;
    transition: border-color .15s, box-shadow .15s;
}
.ui-textarea::placeholder { color: var(--muted); }
.ui-textarea:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.ui-textarea:disabled { opacity: .6; cursor: not-allowed; }
.ui-textarea--invalid { border-color: var(--danger); }
</style>
