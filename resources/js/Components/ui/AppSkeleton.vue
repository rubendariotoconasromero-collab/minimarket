<script setup>
import { computed } from 'vue';

const props = defineProps({
    lines: { type: Number, default: 1 },
    height: { type: String, default: '16px' },
    width: { type: String, default: '100%' },
    circle: { type: Boolean, default: false },
});

const estiloLinea = computed(() => ({
    height: props.circle ? props.width : props.height,
    width: props.width,
    borderRadius: props.circle ? '50%' : '8px',
}));
</script>

<template>
    <div class="ui-skeleton" aria-hidden="true">
        <div v-for="i in lines" :key="i" class="ui-skeleton__line" :style="estiloLinea"></div>
    </div>
</template>

<style scoped>
.ui-skeleton { display: flex; flex-direction: column; gap: 8px; }
.ui-skeleton__line { background: var(--surface-2); animation: ui-pulse 1.4s ease-in-out infinite; }
@keyframes ui-pulse { 0%, 100% { opacity: 1; } 50% { opacity: .45; } }
@media (prefers-reduced-motion: reduce) { .ui-skeleton__line { animation: none; } }
</style>
