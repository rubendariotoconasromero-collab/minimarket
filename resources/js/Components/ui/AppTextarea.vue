<script setup>
import { ref, useAttrs } from 'vue';

// Raíz única (<textarea>): los attrs se heredan una sola vez, sin duplicados.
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

defineExpose({ focus: () => el.value?.focus(), inputEl: el });
</script>

<template>
    <textarea
        ref="el"
        v-model="model"
        :rows="rows"
        :placeholder="placeholder"
        :disabled="disabled"
        :required="required"
        class="ui-textarea"
        :class="{ 'ui-textarea--invalid': invalid }"
        v-bind="attrs"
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
