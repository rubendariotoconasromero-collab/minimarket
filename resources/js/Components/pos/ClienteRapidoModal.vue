<script setup>
import { ref } from 'vue';
import { apiPost } from '../../lib/api';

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
const inputCls = 'w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 text-slate-100 outline-none focus:border-blue-500';
const lblCls = 'mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400';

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
    <div v-if="props.modelValue" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="emit('update:modelValue', false)">
        <div class="my-6 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
            <h3 class="mb-3 text-lg font-semibold">Nuevo cliente</h3>
            <p v-if="error" class="mb-3 rounded-lg border border-red-500 bg-red-600/20 px-3 py-2 text-sm font-bold text-red-300">{{ error }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block"><span :class="lblCls">Nombres *</span><input v-model="nombre" type="text" :class="inputCls"></label>
                <label class="block"><span :class="lblCls">Apellidos</span><input v-model="apellido" type="text" :class="inputCls"></label>
                <label class="block"><span :class="lblCls">NIT/CI</span><input v-model="nit" type="text" :class="inputCls"></label>
                <label class="block"><span :class="lblCls">Celular</span><input v-model="celular" type="text" :class="inputCls"></label>
                <label class="block sm:col-span-2"><span :class="lblCls">Email</span><input v-model="email" type="email" :class="inputCls"></label>
                <label class="block sm:col-span-2"><span :class="lblCls">Dirección</span><input v-model="direccion" type="text" :class="inputCls"></label>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="emit('update:modelValue', false)">Cancelar</button>
                <button type="button" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white hover:bg-blue-500" :disabled="guardando" @click="guardar">{{ guardando ? 'Guardando…' : 'Guardar' }}</button>
            </div>
        </div>
    </div>
</template>
