<script setup>
import { X } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { pilaModales } from '../../lib/modalStack';

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: '' },
    size: { type: String, default: 'md' }, // sm|md|lg|xl
    wide: { type: Boolean, default: false }, // legado: equivale a xl
    closable: { type: Boolean, default: true },
});
const emit = defineEmits(['update:modelValue']);

// Pila global (lib/modalStack): solo el modal de arriba procesa Escape/Tab
// y solo el que bloqueó el scroll lo libera.
const instancia = Symbol('ui-modal');

const panelRef = ref(null);
const bloqueoOverflow = ref(false);
let elementoPrevio = null;
let overflowPrevio = '';

function cerrar() { if (props.closable) emit('update:modelValue', false); }
function cerrarForzado() { emit('update:modelValue', false); }

function esSuperior() {
    return pilaModales[pilaModales.length - 1] === instancia;
}

function enfocables() {
    return [...(panelRef.value?.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])') ?? [])]
        .filter((el) => el.offsetParent !== null || el === document.activeElement);
}

function onKeydown(e) {
    if (!props.modelValue || !esSuperior()) return;
    if (e.key === 'Escape') { e.preventDefault(); cerrarForzado(); return; }
    if (e.key === 'Tab') {
        const lista = enfocables();
        if (!lista.length) return;
        const primero = lista[0];
        const ultimo = lista[lista.length - 1];
        if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
        else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
    }
}

function alAbrir() {
    elementoPrevio = document.activeElement;
    pilaModales.push(instancia);
    if (pilaModales.length === 1) {
        overflowPrevio = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        bloqueoOverflow.value = true;
    } else {
        bloqueoOverflow.value = false;
    }
    document.addEventListener('keydown', onKeydown);
    nextTick(() => {
        const objetivo = panelRef.value?.querySelector('input:not([type=hidden]), select, textarea') ?? enfocables()[0] ?? panelRef.value;
        objetivo?.focus();
    });
}

function alCerrar() {
    document.removeEventListener('keydown', onKeydown);
    const idx = pilaModales.indexOf(instancia);
    if (idx >= 0) pilaModales.splice(idx, 1);
    // Liberar el scroll solo si este modal lo bloqueó y ya no queda ninguno abierto
    if (bloqueoOverflow.value && pilaModales.length === 0) {
        document.body.style.overflow = overflowPrevio;
    }
    bloqueoOverflow.value = false;
    if (elementoPrevio && typeof elementoPrevio.focus === 'function') elementoPrevio.focus();
}

watch(() => props.modelValue, (open) => {
    if (open) alAbrir();
    else alCerrar();
}, { immediate: true });

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    const idx = pilaModales.indexOf(instancia);
    if (idx >= 0) pilaModales.splice(idx, 1);
    if (props.modelValue) alCerrar();
});
</script>

<template>
    <Teleport to="body">
        <div v-if="modelValue" class="ui-modal-backdrop" @click.self="cerrar">
            <div
                ref="panelRef"
                tabindex="-1"
                class="ui-modal"
                :class="`ui-modal--${wide ? 'xl' : size}`"
                role="dialog"
                aria-modal="true"
                :aria-label="title || undefined"
            >
                <div v-if="title || $slots.header || closable" class="ui-modal__head">
                    <slot name="header"><h3 class="ui-modal__title">{{ title }}</h3></slot>
                    <button v-if="closable" type="button" class="ui-modal__close" aria-label="Cerrar" @click="cerrar">
                        <X :size="18" />
                    </button>
                </div>
                <div class="ui-modal__body">
                    <slot />
                </div>
                <div v-if="$slots.footer" class="ui-modal__foot">
                    <slot name="footer" />
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.ui-modal-backdrop {
    position: fixed; inset: 0; z-index: 50;
    background: rgba(2, 6, 23, .55); backdrop-filter: blur(4px);
    display: flex; align-items: flex-start; justify-content: center;
    padding: 24px 12px; overflow-y: auto;
}
.ui-modal {
    width: 100%; max-width: 560px; margin-top: 4vh;
    background: var(--surface); color: var(--fg);
    border: 1px solid var(--line); border-radius: 20px;
    box-shadow: var(--shadow-lg);
    animation: ui-modal-in .2s ease;
}
.ui-modal:focus { outline: none; }
.ui-modal--sm { max-width: 400px; }
.ui-modal--lg { max-width: 720px; }
.ui-modal--xl { max-width: 880px; }
@keyframes ui-modal-in { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .ui-modal { animation: none; } }
.ui-modal__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 18px 20px 0; }
.ui-modal__title { font-size: 17px; font-weight: 700; margin: 0; }
.ui-modal__close { border: 0; background: transparent; color: var(--muted); font-size: 16px; cursor: pointer; padding: 6px; border-radius: 8px; display: inline-flex; }
.ui-modal__close:hover { color: var(--fg); background: var(--surface-2); }
.ui-modal__close:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.ui-modal__body { padding: 16px 20px 20px; }
.ui-modal__foot { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; padding: 0 20px 20px; }
</style>
