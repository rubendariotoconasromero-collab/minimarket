<script setup>
defineProps({
    tone: { type: String, default: 'gray' }, // gray|brand|success|danger|warning|info
    variant: { type: String, default: '' }, // legado: alias de tone
});
</script>

<template>
    <span class="ui-badge" :class="`ui-badge--${variant || tone}`"><slot /></span>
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
