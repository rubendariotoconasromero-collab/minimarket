<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import {
    Bell, Check, ChevronDown, Download, Package, Plus, Search, ShoppingCart, Trash2,
} from 'lucide-vue-next';
import { ref } from 'vue';
import AppBadge from '../../Components/ui/AppBadge.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCard from '../../Components/ui/AppCard.vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppCombobox from '../../Components/ui/AppCombobox.vue';
import AppDropdown from '../../Components/ui/AppDropdown.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppPagination from '../../Components/ui/AppPagination.vue';
import AppRadioGroup from '../../Components/ui/AppRadioGroup.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppSkeleton from '../../Components/ui/AppSkeleton.vue';
import AppSwitch from '../../Components/ui/AppSwitch.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import AppTabs from '../../Components/ui/AppTabs.vue';
import AppTextarea from '../../Components/ui/AppTextarea.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import FilterBar from '../../Components/ui/FilterBar.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import StatCard from '../../Components/ui/StatCard.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useConfirm } from '../../lib/useConfirm';
import { useUiStore } from '../../stores/ui';

const texto = ref('Hola');
const numero = ref(12.5);
const nota = ref('');
const acepto = ref(true);
const activo = ref(false);
const radio = ref('b');
const select = ref('uno');
const combo = ref('uno');
const comboRemoto = ref('');
const busqueda = ref('');
const resultadosRemotosBase = [
    { id: 1, label: 'Arroz 1 kg', detalle: '775000000001 · Bs 7,50' },
    { id: 2, label: 'Aceite 900 ml', detalle: '775000000002 · Bs 11,00' },
    { id: 3, label: 'Leche 1 L', detalle: '775000000004 · Bs 6,50' },
];

async function buscarRemoto(texto) {
    await new Promise((resolve) => setTimeout(resolve, 450));
    const q = String(texto ?? '').trim().toLowerCase();
    return resultadosRemotosBase.filter((o) => o.label.toLowerCase().includes(q));
}

function seleccionarRemoto(op) {
    comboRemoto.value = op.label;
}
const modalAbierto = ref(false);
const tab = ref('resumen');
const ui = useUiStore();
const { confirmar } = useConfirm();

const opcionesCombo = [
    { value: 'uno', label: 'Coca Cola 2L' },
    { value: 'dos', label: 'Arroz 1kg' },
    { value: 'tres', label: 'Queso 500g' },
];
const columnas = [
    { key: 'descripcion', label: 'Producto' },
    { key: 'cantidad', label: 'Cantidad', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' },
];
const filas = [
    { id: 1, descripcion: 'Coca Cola 2L', cantidad: 2, total: 24 },
    { id: 2, descripcion: 'Arroz 1kg', cantidad: 1, total: 8.5 },
];

async function probarConfirm() {
    const ok = await confirmar({ titulo: '¿Eliminar ticket?', mensaje: 'Esta acción no se puede deshacer.', textoConfirmar: 'Sí, eliminar' });
    ui[ok ? 'success' : 'warning'](ok ? 'Confirmaste la acción' : 'Cancelaste la acción');
}
</script>

<template>
    <div>
        <PageHeader title="Catálogo de componentes" subtitle="Fase 2 · muestra visual en ambos temas (ruta pendiente de aprobación)" :icon="Package">
            <template #breadcrumbs>Inicio / Desarrollo / Componentes</template>
            <template #actions>
                <AppButton variant="secondary" :icon="Bell" icon-only aria-label="Notificaciones" />
                <AppButton :icon="Plus">Nuevo</AppButton>
            </template>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-2">
            <AppCard>
                <h3 class="seccion">Botones</h3>
                <div class="flex flex-wrap gap-2">
                    <AppButton>Primary</AppButton>
                    <AppButton variant="secondary">Secondary</AppButton>
                    <AppButton variant="outline">Outline</AppButton>
                    <AppButton variant="soft">Soft</AppButton>
                    <AppButton variant="ghost">Ghost</AppButton>
                    <AppButton variant="success">Success sólido</AppButton>
                    <AppButton variant="danger">Danger sólido</AppButton>
                    <AppButton size="sm">sm</AppButton>
                    <AppButton size="lg">lg</AppButton>
                    <AppButton size="xl" variant="success" block>Cobrar (xl)</AppButton>
                    <AppButton :icon="Check" icon-only aria-label="Confirmar" />
                    <AppButton as="a" href="#/dev" :icon="Download" variant="outline">Enlace</AppButton>
                    <AppButton loading>Guardando…</AppButton>
                </div>

                <h3 class="seccion">Badges y estados</h3>
                <div class="flex flex-wrap gap-2">
                    <AppBadge tone="success">success</AppBadge>
                    <AppBadge tone="danger">danger</AppBadge>
                    <AppBadge tone="warning">warning</AppBadge>
                    <AppBadge tone="brand">brand</AppBadge>
                    <AppBadge tone="info">info</AppBadge>
                    <StatusBadge status="completada" />
                    <StatusBadge status="pendiente" />
                    <StatusBadge status="cancelada" />
                    <StatusBadge tone="success">CAJA ABIERTA</StatusBadge>
                </div>

                <h3 class="seccion">Stats y dinero</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <StatCard label="Ventas hoy" :value="1234.5" hint="10 tickets" :icon="ShoppingCart" tone="brand" />
                    <StatCard label="Stock bajo" value="3" hint="Revisar inventario" :icon="Package" tone="danger" />
                </div>
                <p class="mt-3 flex gap-4">
                    <MoneyText :value="1234.5" bold />
                    <MoneyText :value="-50" />
                    <MoneyText :value="10" tone="success" />
                </p>
            </AppCard>

            <AppCard>
                <h3 class="seccion">Formularios</h3>
                <AppField label="Texto" hint="Con sufijo Bs">
                    <AppInput v-model.number="numero" type="number">
                        <template #suffix>Bs</template>
                    </AppInput>
                </AppField>
                <AppField label="Buscador (lg)">
                    <AppInput v-model="busqueda" size="lg" aria-label="Buscar producto" placeholder="Buscar producto…">
                        <template #prefix><Search :size="18" /></template>
                    </AppInput>
                </AppField>
                <AppField label="Con error" error="Este campo es obligatorio">
                    <AppInput v-model="texto" invalid />
                </AppField>
                <AppField label="Select">
                    <AppSelect v-model="select">
                        <option value="uno">Uno</option>
                        <option value="dos">Dos</option>
                    </AppSelect>
                </AppField>
                <AppField label="Textarea">
                    <AppTextarea v-model="nota" placeholder="Escribe una nota…" />
                </AppField>
                <div class="flex flex-wrap items-center gap-5">
                    <AppCheckbox v-model="acepto" label="Checkbox" />
                    <AppSwitch v-model="activo" label="Switch" />
                    <AppRadioGroup v-model="radio" name="demo-radio" :options="[{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }]" />
                </div>
            </AppCard>

            <AppCard>
                <h3 class="seccion">Combobox y dropdown</h3>
                <AppField label="Productos (↑/↓/Enter)">
                    <AppCombobox v-model="combo" :options="opcionesCombo" placeholder="Coca, arroz…">
                        <template #prefix><Search :size="16" /></template>
                    </AppCombobox>
                </AppField>
                <AppField label="Búsqueda remota simulada" hint="Escribe «ar» o «le»; espera 450 ms">
                    <AppCombobox :search="buscarRemoto" placeholder="Buscar en el servidor…" @select="seleccionarRemoto">
                        <template #prefix><Search :size="16" /></template>
                        <template #option="{ option }">
                            <span class="resultado__info">
                                <b>{{ option.label }}</b>
                                <span class="text-sm" style="color: var(--muted)">{{ option.detalle }}</span>
                            </span>
                        </template>
                    </AppCombobox>
                </AppField>
                <p v-if="comboRemoto" class="text-sm" style="color: var(--muted)">Elegido: <b>{{ comboRemoto }}</b></p>
                <AppDropdown :items="[{ label: 'Exportar', icon: Download }, { label: 'Eliminar', icon: Trash2, danger: true }]">
                    <template #trigger="{ toggle }">
                        <AppButton variant="secondary" @click="toggle">Acciones <ChevronDown :size="16" /></AppButton>
                    </template>
                </AppDropdown>

                <h3 class="seccion">Pestañas</h3>
                <AppTabs v-model="tab" :tabs="[{ value: 'resumen', label: 'Resumen' }, { value: 'detalle', label: 'Detalle' }]">
                    <template #default="{ value }">
                        <p class="text-sm" style="color: var(--muted)">Pestaña activa: {{ value }}</p>
                    </template>
                </AppTabs>

                <h3 class="seccion">Filtro, modal y confirmación</h3>
                <FilterBar>
                    <AppInput v-model="busqueda" aria-label="Filtrar componentes" placeholder="Filtrar…" />
                    <AppButton type="submit">Filtrar</AppButton>
                </FilterBar>
                <div class="flex flex-wrap gap-2">
                    <AppButton variant="secondary" @click="modalAbierto = true">Abrir modal</AppButton>
                    <AppButton variant="danger" @click="probarConfirm">Probar useConfirm</AppButton>
                    <AppButton variant="ghost" @click="ui.success('Toast de prueba')">Toast</AppButton>
                </div>
            </AppCard>

            <AppCard>
                <h3 class="seccion">Tabla</h3>
                <AppTable :columns="columnas" :rows="filas" dense>
                    <template #cell-total="{ value }"><MoneyText :value="value" bold /></template>
                </AppTable>

                <h3 class="seccion">Tabla vacía y skeleton</h3>
                <AppTable :columns="columnas" :rows="[]" empty-title="Sin ventas hoy" empty-hint="Cuando vendas, aparecerán aquí" />
                <AppSkeleton :lines="3" />

                <h3 class="seccion">Paginación</h3>
                <AppPagination
                    :from="1"
                    :to="2"
                    :total="2"
                    :links="[
                        { url: null, label: '« Anterior' },
                        { url: '#/pagina-1', label: '1', active: true },
                        { url: null, label: 'Siguiente »' },
                    ]"
                />
            </AppCard>

            <AppCard class="lg:col-span-2">
                <h3 class="seccion">Estado vacío</h3>
                <EmptyState title="Nada por aquí todavía" hint="Los nuevos registros aparecerán en este lugar" />
            </AppCard>
        </div>

        <AppModal v-model="modalAbierto" title="Modal de demostración" size="lg">
            <p class="text-sm" style="color: var(--muted)">Escape cierra · Tab queda atrapado · el foco vuelve al botón que abrió.</p>
            <AppField label="Nombre">
                <AppInput v-model="texto" />
            </AppField>
            <template #footer>
                <AppButton variant="ghost" @click="modalAbierto = false">Cancelar</AppButton>
                <AppButton @click="modalAbierto = false">Guardar</AppButton>
            </template>
        </AppModal>

    </div>
</template>

<style scoped>
.seccion { font-size: 13px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); margin: 20px 0 10px; }
.seccion:first-child { margin-top: 0; }
</style>
