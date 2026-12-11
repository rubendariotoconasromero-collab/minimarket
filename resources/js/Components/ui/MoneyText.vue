<script setup>
import { computed } from 'vue';
import { money } from '../../lib/api';

const props = defineProps({
    value: { type: [Number, String], default: 0 },
    tone: { type: String, default: 'auto' }, // auto|default|success|danger|muted
    bold: { type: Boolean, default: false },
});

const claseTono = computed(() => {
    if (props.tone === 'success') return 'money--success';
    if (props.tone === 'danger') return 'money--danger';
    if (props.tone === 'muted') return 'money--muted';
    if (props.tone === 'auto') return Number(props.value) < 0 ? 'money--danger' : '';
    return '';
});
</script>

<template>
    <span class="num" :class="[claseTono, { 'money--bold': bold }]">{{ money(value) }}</span>
</template>

<style scoped>
.money--bold { font-weight: 700; }
.money--success { color: var(--success-text); }
.money--danger { color: var(--danger-text); }
.money--muted { color: var(--muted); }
</style>
