<script setup>
defineProps({
    modelValue: { type: [String, Number], default: '' },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

function onChange(e) {
    emit('update:modelValue', e.target.value);
}
</script>

<template>
    <select
        :value="modelValue"
        :disabled="disabled"
        :required="required"
        class="ui-select"
        :class="{ 'ui-select--invalid': invalid }"
        @change="onChange"
    >
        <slot />
    </select>
</template>

<style scoped>
.ui-select {
    width: 100%; min-height: 40px;
    background: var(--surface); color: var(--text);
    border: 1px solid var(--border-strong); border-radius: 12px;
    padding: 9px 32px 9px 12px; font: inherit; font-size: 14px;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23667085' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    transition: border-color .15s, box-shadow .15s;
}
.ui-select:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.ui-select:disabled { opacity: .6; cursor: not-allowed; }
.ui-select--invalid { border-color: var(--danger); }
</style>
