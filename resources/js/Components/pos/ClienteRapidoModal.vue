<script setup>
import { ref } from 'vue';
import { apiPost } from '../../lib/api';
import AppButton from '../ui/AppButton.vue';
import AppField from '../ui/AppField.vue';
import AppInput from '../ui/AppInput.vue';
import AppModal from '../ui/AppModal.vue';

const props = defineProps({ modelValue: { type: Boolean, default: false } });
const emit = defineEmits(['update:modelValue', 'creado']);

const nombre = ref('');
const apellido = ref('');
const nit = ref('');
const celular = ref('');
const email = ref('');
const direccion = ref('');
const error = ref('');
const guardando = ref(false);

async function guardar() {
    error.value = '';
    const completo = [nombre.value, apellido.value].join(' ').trim();
    if (!completo) { error.value = 'El nombre es obligatorio.'; return; }
    guardando.value = true;
    try {
        const d = await apiPost('/api/clientes', {
            nombre: completo, rfc: nit.value, telefono: celular.value,
            email: email.value, direccion: direccion.value,
        });
        emit('creado', d.cliente);
        emit('update:modelValue', false);
        nombre.value = apellido.value = nit.value = celular.value = email.value = direccion.value = '';
    } catch (e) {
        error.value = e.message;
    } finally {
        guardando.value = false;
    }
}
</script>

<template>
    <AppModal
        :model-value="props.modelValue"
        title="Nuevo cliente"
        size="lg"
        @update:model-value="(v) => emit('update:modelValue', v)"
    >
        <p v-if="error" class="error">{{ error }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <AppField label="Nombres *"><AppInput v-model="nombre" type="text" required /></AppField>
            <AppField label="Apellidos"><AppInput v-model="apellido" type="text" /></AppField>
            <AppField label="NIT/CI"><AppInput v-model="nit" type="text" /></AppField>
            <AppField label="Celular"><AppInput v-model="celular" type="text" inputmode="tel" /></AppField>
            <AppField label="Email" class="sm:col-span-2"><AppInput v-model="email" type="email" /></AppField>
            <AppField label="Dirección" class="sm:col-span-2"><AppInput v-model="direccion" type="text" /></AppField>
        </div>
        <template #footer>
            <AppButton variant="ghost" @click="emit('update:modelValue', false)">Cancelar</AppButton>
            <AppButton :loading="guardando" @click="guardar">Guardar</AppButton>
        </template>
    </AppModal>
</template>

<style scoped>
.error {
    margin: 0 0 12px; padding: 10px 12px; border-radius: 10px; font-size: 13px; font-weight: 700;
    background: var(--danger-soft); color: var(--danger-text); border: 1px solid var(--danger);
}
</style>
