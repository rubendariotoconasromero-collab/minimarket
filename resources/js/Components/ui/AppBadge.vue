<script setup>
defineProps({
    variant: { type: String, default: 'gray' }, // gray|brand|success|danger|warning
});
</script>

<template>
    <span class="ui-badge" :class="`ui-badge--${variant}`"><slot /></span>
</template>

<style scoped>
.ui-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 2px 9px; border-radius: 999px;
    font-size: 11px; font-weight: 700; line-height: 1.5; white-space: nowrap;
}
.ui-badge--gray { background: var(--surface-2); color: var(--text-2); border: 1px solid var(--border); }
.ui-badge--brand { background: var(--brand-soft); color: var(--brand); }
.ui-badge--success { background: rgba(16, 185, 129, .14); color: var(--success); }
.ui-badge--danger { background: rgba(239, 68, 68, .14); color: var(--danger); }
.ui-badge--warning { background: rgba(245, 158, 11, .16); color: var(--warning); }
</style>
