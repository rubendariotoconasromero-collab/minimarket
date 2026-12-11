<script setup>
const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    autocomplete: { type: String, default: 'off' },
    invalid: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

function onInput(e) {
    emit('update:modelValue', e.target.value);
}
</script>

<template>
    <input
        :type="type"
        :value="modelValue"
        :placeholder="placeholder"
        :disabled="disabled"
        :readonly="readonly"
        :required="required"
        :autocomplete="autocomplete"
        class="ui-input"
        :class="{ 'ui-input--invalid': invalid }"
        @input="onInput"
    >
</template>

<style scoped>
.ui-input {
    width: 100%; min-height: 40px;
    background: var(--surface); color: var(--text);
    border: 1px solid var(--border-strong); border-radius: 12px;
    padding: 9px 12px; font: inherit; font-size: 14px;
    transition: border-color .15s, box-shadow .15s;
}
.ui-input::placeholder { color: var(--muted); }
.ui-input:hover:not(:disabled) { border-color: var(--muted); }
.ui-input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 3px var(--ring); }
.ui-input:disabled { opacity: .6; cursor: not-allowed; }
.ui-input--invalid { border-color: var(--danger); }
.ui-input--invalid:focus { box-shadow: 0 0 0 3px rgba(220, 38, 38, .25); }
</style>
