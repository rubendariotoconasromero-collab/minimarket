<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    sucursales: { type: Array, required: true },
    sucursalActualId: { type: Number, required: true },
});

const mostrandoModal = ref(false);
const form = useForm({ id: null, nombre: '', direccion: '', telefono: '' });

function abrirNueva() {
    form.reset();
    form.id = null;
    mostrandoModal.value = true;
}

function abrirEdicion(s) {
    form.id = s.id;
    form.nombre = s.nombre;
    form.direccion = s.direccion ?? '';
    form.telefono = s.telefono ?? '';
    mostrandoModal.value = true;
}

function guardar() {
    if (form.id) {
        form.put(`/sucursales/${form.id}`, { onSuccess: () => { mostrandoModal.value = false; } });
    } else {
        form.post('/sucursales', { onSuccess: () => { mostrandoModal.value = false; } });
    }
}
</script>

<template>
    <div>
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500 p-5 text-white">
            <div>
                <h1 class="text-xl font-bold uppercase tracking-wide">Sucursales</h1>
                <p class="text-sm text-blue-100">Administración de sucursales del negocio</p>
            </div>
            <button type="button" class="ml-auto rounded-lg bg-white px-4 py-2 text-sm font-bold text-blue-700 hover:bg-blue-50" @click="abrirNueva">
                + Nueva Sucursal
            </button>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-700 bg-white/15">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-700 text-xs uppercase tracking-wide text-slate-400">
                        <th class="px-4 py-3">Nombre</th>
                        <th class="px-4 py-3">Dirección</th>
                        <th class="px-4 py-3">Teléfono</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in props.sucursales" :key="s.id" class="border-b border-slate-700 hover:bg-blue-500/5">
                        <td class="px-4 py-3 font-semibold">{{ s.nombre }} <span v-if="s.id === props.sucursalActualId" class="ml-1 rounded bg-blue-500 px-2 py-0.5 text-xs text-white">activa</span></td>
                        <td class="px-4 py-3">{{ s.direccion || '—' }}</td>
                        <td class="px-4 py-3">{{ s.telefono || '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-bold text-white" :class="s.activa ? 'bg-emerald-600' : 'bg-slate-500'">{{ s.activa ? 'Activa' : 'Inactiva' }}</span>
                        </td>
                        <td class="space-x-2 px-4 py-3 whitespace-nowrap">
                            <button type="button" class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold hover:bg-slate-700" @click="abrirEdicion(s)">✏️ Editar</button>
                            <Link
                                v-if="s.id !== props.sucursalActualId"
                                :href="`/sucursales/${s.id}/toggle`"
                                method="post"
                                as="button"
                                class="rounded-lg border border-slate-600 px-3 py-1.5 text-xs font-bold hover:bg-slate-700"
                            >
                                {{ s.activa ? 'Desactivar' : 'Activar' }}
                            </Link>
                        </td>
                    </tr>
                    <tr v-if="!props.sucursales.length"><td colspan="5" class="px-4 py-8 text-center text-slate-400">Sin sucursales registradas</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="mostrandoModal" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-slate-950/70 p-4" @click.self="mostrandoModal = false">
            <div class="mt-10 w-full max-w-lg rounded-2xl border border-slate-700 bg-slate-800 p-6 text-slate-100">
                <h3 class="mb-4 text-lg font-semibold">{{ form.id ? 'Editar Sucursal' : 'Nueva Sucursal' }}</h3>
                <form @submit.prevent="guardar">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Nombre *</label>
                    <input v-model="form.nombre" type="text" required class="mb-1 w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 outline-none focus:border-blue-500">
                    <p v-if="form.errors.nombre" class="mb-2 text-sm text-red-400">{{ form.errors.nombre }}</p>
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Dirección</label>
                    <input v-model="form.direccion" type="text" class="mb-3 w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 outline-none focus:border-blue-500">
                    <label class="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-400">Teléfono</label>
                    <input v-model="form.telefono" type="text" class="mb-3 w-full rounded-xl border border-slate-600 bg-slate-900 px-3 py-2.5 outline-none focus:border-blue-500">
                    <p class="mb-3 text-xs text-slate-400">Al crear se copia la configuración de la sucursal actual y, si está activado en Datos, todo el catálogo con stock 0.</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-bold" @click="mostrandoModal = false">Cancelar</button>
                        <button type="submit" :disabled="form.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white hover:bg-blue-500 disabled:opacity-60">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
