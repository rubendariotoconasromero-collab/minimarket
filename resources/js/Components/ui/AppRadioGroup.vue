<script setup>
import { inject } from 'vue';

defineProps({
    options: { type: Array, default: () => [] }, // [{ value, label, disabled }]
    name: { type: String, default: '' },
});
const model = defineModel({ type: [String, Number, Boolean], default: '' });
const field = inject('uiField', null);
</script>

<template>
    <div
        class="ui-radios"
        role="radiogroup"
        :aria-labelledby="field?.labelId?.value"
        :aria-describedby="field?.describedBy?.value"
    >
        <label v-for="op in options" :key="String(op.value)" class="ui-radio" :class="{ 'ui-radio--disabled': op.disabled }">
            <input v-model="model" type="radio" :value="op.value" :name="name" :disabled="op.disabled" class="ui-radio__input">
            <span>{{ op.label }}</span>
        </label>
    </div>
</template>

<style scoped>
.ui-radios { display: flex; flex-direction: column; gap: 8px; }
.ui-radio { display: inline-flex; align-items: center; gap: 9px; cursor: pointer; font-size: 13.5px; color: var(--fg); min-height: 32px; }
.ui-radio--disabled { opacity: .55; cursor: not-allowed; }
.ui-radio__input { width: 18px; height: 18px; flex: 0 0 auto; accent-color: var(--brand); cursor: inherit; }
.ui-radio__input:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); border-radius: 50%; }
</style>
