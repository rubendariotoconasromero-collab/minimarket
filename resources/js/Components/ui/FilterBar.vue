<script setup>
defineProps({
    asForm: { type: Boolean, default: false },
});
</script>

<template>
    <component :is="asForm ? 'form' : 'div'" class="ui-filterbar" @submit.prevent="$emit('submit')">
        <slot />
    </component>
</template>

<style scoped>
.ui-filterbar {
    display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px;
    margin-bottom: 16px;
}
.ui-filterbar :deep(> *) { flex: 0 1 auto; }
</style>
