<script setup>
import { AlertTriangle } from 'lucide-vue-next';
import { estadoConfirmacion, resolverConfirmacion } from '../../lib/useConfirm';
import AppButton from './AppButton.vue';
import AppModal from './AppModal.vue';

function alCerrarModal(valor) {
    if (!valor) resolverConfirmacion(false);
}
</script>

<template>
    <AppModal
        :model-value="estadoConfirmacion.open"
        :title="estadoConfirmacion.titulo"
        size="sm"
        :closable="false"
        @update:model-value="alCerrarModal"
    >
        <div class="ui-confirm">
            <span class="ui-confirm__icon" :class="`ui-confirm__icon--${estadoConfirmacion.tono}`" aria-hidden="true">
                <AlertTriangle :size="22" />
            </span>
            <p v-if="estadoConfirmacion.mensaje" class="ui-confirm__msg">{{ estadoConfirmacion.mensaje }}</p>
        </div>
        <template #footer>
            <AppButton variant="secondary" @click="resolverConfirmacion(false)">{{ estadoConfirmacion.textoCancelar }}</AppButton>
            <AppButton :variant="estadoConfirmacion.tono === 'danger' ? 'danger' : 'primary'" @click="resolverConfirmacion(true)">
                {{ estadoConfirmacion.textoConfirmar }}
            </AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.ui-confirm { display: flex; align-items: flex-start; gap: 14px; }
.ui-confirm__icon {
    width: 44px; height: 44px; border-radius: 50%; flex: 0 0 auto;
    display: flex; align-items: center; justify-content: center;
    background: var(--danger-soft); color: var(--danger-text);
}
.ui-confirm__icon--primary { background: var(--brand-soft); color: var(--brand-text); }
.ui-confirm__msg { margin: 4px 0 0; font-size: 14px; color: var(--fg-2); }
</style>
