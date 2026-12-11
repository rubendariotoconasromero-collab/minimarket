<script setup>
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    items: { type: Array, default: () => [] }, // [{ label, href?, icon?, disabled?, danger? }]
    align: { type: String, default: 'end' }, // start|end
});
const emit = defineEmits(['select', 'toggle']);

const abierto = ref(false);
const raiz = ref(null);

function alternar() {
    abierto.value = !abierto.value;
    emit('toggle', abierto.value);
}
function cerrar() { abierto.value = false; }

function onDocMouseDown(e) {
    if (abierto.value && raiz.value && !raiz.value.contains(e.target)) cerrar();
}
function onKeydown(e) {
    if (e.key === 'Escape' && abierto.value) cerrar();
}
document.addEventListener('mousedown', onDocMouseDown);
document.addEventListener('keydown', onKeydown);
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDocMouseDown);
    document.removeEventListener('keydown', onKeydown);
});

function elegir(item, i) {
    if (item.disabled) return;
    emit('select', item, i);
    if (!item.href) cerrar();
}
</script>

<template>
    <div ref="raiz" class="ui-dropdown">
        <slot name="trigger" :toggle="alternar" :close="cerrar" :open="abierto">
            <button type="button" :aria-expanded="abierto" aria-haspopup="menu" @click="alternar"><slot /></button>
        </slot>
        <div v-if="abierto" class="ui-dropdown__panel" :class="`ui-dropdown__panel--${align}`" role="menu">
            <slot name="items" :close="cerrar">
                <template v-for="(item, i) in items" :key="i">
                    <Link
                        v-if="item.href && !item.disabled"
                        :href="item.href"
                        class="ui-dropdown__item"
                        :class="{ 'ui-dropdown__item--danger': item.danger }"
                        role="menuitem"
                        @click="cerrar"
                    >
                        <component :is="item.icon" v-if="item.icon" :size="16" />
                        {{ item.label }}
                    </Link>
                    <button
                        v-else
                        type="button"
                        class="ui-dropdown__item"
                        :class="{ 'ui-dropdown__item--danger': item.danger }"
                        role="menuitem"
                        :disabled="item.disabled"
                        @click="elegir(item, i)"
                    >
                        <component :is="item.icon" v-if="item.icon" :size="16" />
                        {{ item.label }}
                    </button>
                </template>
            </slot>
        </div>
    </div>
</template>

<style scoped>
.ui-dropdown { position: relative; display: inline-block; }
.ui-dropdown__panel {
    position: absolute; top: calc(100% + 8px); z-index: 60; min-width: 210px;
    background: var(--surface); border: 1px solid var(--line);
    border-radius: 14px; box-shadow: var(--shadow-lg); padding: 6px;
    display: flex; flex-direction: column; gap: 2px;
}
.ui-dropdown__panel--end { right: 0; }
.ui-dropdown__panel--start { left: 0; }
.ui-dropdown__item {
    display: flex; align-items: center; gap: 10px; width: 100%; text-align: left;
    padding: 9px 10px; border-radius: 10px; border: 0; background: transparent;
    color: var(--fg); font: inherit; font-size: 13.5px; font-weight: 550; cursor: pointer; text-decoration: none;
}
.ui-dropdown__item:hover:not(:disabled) { background: var(--surface-2); text-decoration: none; }
.ui-dropdown__item:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.ui-dropdown__item:disabled { opacity: .45; cursor: not-allowed; }
.ui-dropdown__item--danger { color: var(--danger); }
</style>
