<script setup>
defineProps({
    label: { type: String, default: '' },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
});
</script>

<template>
    <div class="ui-field">
        <label v-if="label" class="ui-field__label"><slot name="label">{{ label }}</slot></label>
        <slot />
        <p v-if="error" class="ui-field__error">{{ error }}</p>
        <p v-else-if="hint" class="ui-field__hint">{{ hint }}</p>
    </div>
</template>

<style scoped>
.ui-field { margin-bottom: 4px; }
.ui-field__label { display: block; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
.ui-field__error { margin-top: 5px; font-size: 12.5px; font-weight: 600; color: var(--danger); }
.ui-field__hint { margin-top: 5px; font-size: 12px; color: var(--muted); }
</style>
