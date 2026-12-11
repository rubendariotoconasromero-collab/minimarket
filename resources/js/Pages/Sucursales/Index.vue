<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Pencil, Plus, Power } from 'lucide-vue-next';
import { ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { useConfirm } from '../../lib/useConfirm';

const props = defineProps({
    sucursales: { type: Array, required: true },
    sucursalActualId: { type: Number, required: true },
});

const { confirmar } = useConfirm();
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

async function alternar(s) {
    const ok = await confirmar({
        titulo: s.activa ? 'Desactivar sucursal' : 'Activar sucursal',
        mensaje: `¿${s.activa ? 'Desactivar' : 'Activar'} la sucursal ${s.nombre}?`,
        textoConfirmar: s.activa ? 'Sí, desactivar' : 'Sí, activar',
        tono: 'danger',
    });
    if (ok) router.post(`/sucursales/${s.id}/toggle`);
}

const columnas = [
    { key: 'nombre', label: 'Nombre' }, { key: 'direccion', label: 'Dirección' },
    { key: 'telefono', label: 'Teléfono' }, { key: 'estado', label: 'Estado' },
    { key: 'acciones', label: 'Acciones', align: 'right' },
];
</script>

<template>
    <div>
        <PageHeader title="Sucursales" subtitle="Administración de sucursales del negocio" :icon="Building2">
            <template #actions>
                <AppButton :icon="Plus" @click="abrirNueva">Nueva sucursal</AppButton>
            </template>
        </PageHeader>

        <section class="card">
            <AppTable :columns="columnas" :rows="props.sucursales" empty-title="Sin sucursales registradas">
                <template #cell-nombre="{ row }">
                    <b>{{ row.nombre }}</b>
                    <AppBadge v-if="row.id === props.sucursalActualId" tone="brand" class="ml-2">activa</AppBadge>
                </template>
                <template #cell-direccion="{ row }">{{ row.direccion || '—' }}</template>
                <template #cell-telefono="{ row }">{{ row.telefono || '—' }}</template>
                <template #cell-estado="{ row }"><AppBadge :tone="row.activa ? 'success' : 'gray'">{{ row.activa ? 'Activa' : 'Inactiva' }}</AppBadge></template>
                <template #cell-acciones="{ row }">
                    <span class="acciones">
                        <AppButton variant="secondary" size="sm" :icon="Pencil" @click="abrirEdicion(row)">Editar</AppButton>
                        <AppButton
                            v-if="row.id !== props.sucursalActualId"
                            variant="secondary" size="sm" :icon="Power" @click="alternar(row)"
                        >{{ row.activa ? 'Desactivar' : 'Activar' }}</AppButton>
                    </span>
                </template>
            </AppTable>
        </section>

        <AppModal v-model="mostrandoModal" :title="form.id ? 'Editar sucursal' : 'Nueva sucursal'" size="sm">
            <form id="sucursal-form" @submit.prevent="guardar">
                <AppField label="Nombre *" :error="form.errors.nombre" class="mb-3">
                    <AppInput v-model="form.nombre" type="text" required />
                </AppField>
                <AppField label="Dirección" class="mb-3">
                    <AppInput v-model="form.direccion" type="text" />
                </AppField>
                <AppField label="Teléfono" class="mb-3">
                    <AppInput v-model="form.telefono" type="text" />
                </AppField>
                <p class="muted text-xs">Al crear se copia la configuración de la sucursal actual y, si está activado en Datos, todo el catálogo con stock 0.</p>
            </form>
            <template #footer>
                <AppButton variant="ghost" @click="mostrandoModal = false">Cancelar</AppButton>
                <AppButton type="submit" form="sucursal-form" :loading="form.processing">Guardar</AppButton>
            </template>
        </AppModal>
    </div>
</template>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 14px; box-shadow: var(--shadow-sm); }
.acciones { display: inline-flex; gap: 4px; justify-content: flex-end; flex-wrap: wrap; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
</style>
