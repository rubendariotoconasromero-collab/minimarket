<script setup>
defineProps({
    padding: { type: Boolean, default: true },
});
</script>

<template>
    <section class="ui-card" :class="{ 'ui-card--padded': padding }">
        <slot />
    </section>
</template>

<style scoped>
.ui-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 16px;
    box-shadow: var(--shadow-sm);
    color: var(--fg);
}
.ui-card--padded { padding: 20px; }
</style>
