<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: { type: String, default: '' },
    tone: { type: String, default: '' }, // fuerza el tono
    label: { type: String, default: '' },
});

const mapa = {
    completada: 'success', pagado: 'success', activo: 'success', activa: 'success',
    abierta: 'success', abierta_caja: 'success',
    cancelada: 'danger', cancelado: 'danger', rechazada: 'danger', rechazado: 'danger', vencido: 'danger', agotado: 'danger',
    pendiente: 'warning', esperando: 'warning', por_vencer: 'warning', parcial: 'warning',
    procesando: 'info', en_curso: 'info',
};

const tonoCalculado = computed(() => {
    if (props.tone) return props.tone;
    return mapa[String(props.status).toLowerCase()] ?? 'gray';
});
const texto = computed(() => props.label || props.status || '');
</script>

<template>
    <span v-if="texto || $slots.default" class="ui-badge" :class="`ui-badge--${tonoCalculado}`"><slot>{{ texto }}</slot></span>
</template>

<style scoped>
.ui-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 2px 9px; border-radius: 999px;
    font-size: 11px; font-weight: 700; line-height: 1.5; white-space: nowrap;
}
.ui-badge--gray { background: var(--surface-2); color: var(--fg-2); border: 1px solid var(--line); }
.ui-badge--brand { background: var(--brand-soft); color: var(--brand-text); }
.ui-badge--success { background: var(--success-soft); color: var(--success-text); }
.ui-badge--danger { background: var(--danger-soft); color: var(--danger-text); }
.ui-badge--warning { background: var(--warning-soft); color: var(--warning-fg); }
.ui-badge--info { background: var(--info-soft); color: var(--info); }
</style>
