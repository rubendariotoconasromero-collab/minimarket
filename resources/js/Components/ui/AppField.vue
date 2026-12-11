<script setup>
import { computed, provide, useId } from 'vue';

const props = defineProps({
    label: { type: String, default: '' },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
    forId: { type: String, default: '' },
});

const useIdGenerado = useId();
const controlId = computed(() => props.forId || useIdGenerado);
const labelId = computed(() => `${controlId.value}-label`);
const describedBy = computed(() => (props.error ? `${controlId.value}-error` : props.hint ? `${controlId.value}-hint` : undefined));

// Los controles del kit toman este id cuando no reciben uno explícito.
provide('uiField', { controlId, labelId, describedBy });
</script>

<template>
    <div class="ui-field">
        <label v-if="label || $slots.label" :id="labelId" :for="controlId" class="ui-field__label">
            <slot name="label">{{ label }}</slot>
        </label>
        <slot :id="controlId" :aria-describedby="describedBy" />
        <p v-if="error" :id="`${controlId}-error`" class="ui-field__error" role="alert">{{ error }}</p>
        <p v-else-if="hint" :id="`${controlId}-hint`" class="ui-field__hint">{{ hint }}</p>
    </div>
</template>

<style scoped>
.ui-field { margin-bottom: 4px; }
.ui-field__label { display: block; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
.ui-field__error { margin-top: 5px; font-size: 12.5px; font-weight: 600; color: var(--danger-text); }
.ui-field__hint { margin-top: 5px; font-size: 12px; color: var(--muted); }
</style>
