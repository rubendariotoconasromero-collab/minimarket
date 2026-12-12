<script setup>
import { computed, onMounted, ref } from 'vue';
import { ArrowLeft, Ban, ChevronRight, Printer, Search } from '@lucide/vue';
import AppModal from '../../Components/ui/AppModal.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import { apiGet, apiPost, money } from '../../lib/api';
import { fechaPesaje, imprimirEtiqueta, kilos } from '../../lib/etiquetaPesaje';

const props = defineProps({
    sucursal: Number, usuario: Number, permisos: Array, negocio: String, codigo: String, perfil: String,
});
const emit = defineEmits(['cerrar', 'anulado']);
const lista = ref([]);
const filtros = ref({ fecha: '', operador_id: '', estado: '' });
const resumen = ref({});
const operadores = ref([]);
const estados = { pendiente: 'Pendientes', cobrado: 'Cobradas', anulado: 'Anuladas' };
const buscar = ref('');
const detalle = ref(null);
const pagina = ref(1);
const mas = ref(false);
const accion = ref('');
const motivo = ref('');
const error = ref('');
const ocupado = ref(false);
const primera = computed(() => detalle.value?.operador_id === props.usuario
    && !detalle.value.eventos.some(e => ['intento_impresion', 'reimpresion'].includes(e.tipo)));
const reimprimir = computed(() => props.permisos.includes('pesaje_reimprimir'));
const anular = computed(() => props.permisos.includes('pesaje_anular'));
const nombres = { emision: 'Emisión', intento_impresion: 'Impresión solicitada', reimpresion: 'Reimpresión', anulacion: 'Anulación' };

async function cargar(codigo = '', numero = 1) {
    if (ocupado.value) return;
    error.value = accion.value = motivo.value = '';
    ocupado.value = true;
    try {
        if (codigo) {
            detalle.value = await apiGet('/api/pesajes/' + encodeURIComponent(codigo) + '?sucursal_id=' + props.sucursal);
        } else {
            detalle.value = null;
            buscar.value = '';
            const params = new URLSearchParams({ ...filtros.value, sucursal_id: props.sucursal, page: numero });
            const datos = await apiGet('/api/pesajes?' + params);
            operadores.value = datos.operadores;
            resumen.value = datos.resumen;
            lista.value = datos.data;
            pagina.value = numero;
            mas.value = !!datos.next_page_url;
        }
    } catch (e) {
        if (!codigo) { lista.value = []; resumen.value = {}; mas.value = false; }
        error.value = e.status === 404 ? 'Folio no encontrado en tus pesajes.' : e.message;
    } finally { ocupado.value = false; }
}

async function ejecutar(tipo) {
    if (ocupado.value) return;
    ocupado.value = true;
    error.value = '';
    const codigo = detalle.value.codigo;
    try {
        const datos = await apiPost('/api/pesajes/' + codigo + '/' + tipo, {
            sucursal_id: props.sucursal, motivo: motivo.value.trim(),
        }, { signal: AbortSignal.timeout?.(15000) });
        if (tipo === 'anular') emit('anulado', datos);
        else imprimirEtiqueta(datos, props.negocio, props.perfil);
    } catch (e) {
        error.value = e.message || 'Revisa los eventos antes de volver a intentar.';
    } finally {
        ocupado.value = false;
    }
    const mensaje = error.value;
    await cargar(codigo);
    if (mensaje) error.value = mensaje;
}

onMounted(() => cargar(props.codigo));
</script>

<template>
    <AppModal :model-value="true" :title="detalle ? 'Folio ' + detalle.codigo : 'Historial de pesajes'" size="lg"
        :closable="!ocupado" @update:model-value="!ocupado && emit('cerrar')">
        <p v-if="error" role="alert" class="text-danger-text mb-3">{{ error }}</p>
        <template v-if="!detalle">
            <form class="flex gap-2 mb-4" @submit.prevent="cargar(buscar.trim())">
                <AppInput v-model="buscar" size="lg" class="flex-1" placeholder="Buscar por folio" aria-label="Folio"
                    inputmode="numeric" pattern="[0-9]*" maxlength="16" />
                <AppButton type="submit" :icon="Search" :disabled="ocupado" size="lg">Buscar</AppButton>
            </form>
            <div class="grid gap-2 sm:grid-cols-3 mb-3">
                <AppInput v-model="filtros.fecha" type="date" aria-label="Fecha de emisión" :disabled="ocupado" @change="cargar()" />
                <AppSelect v-model="filtros.operador_id" aria-label="Operador" :disabled="ocupado" @change="cargar()">
                    <option value="">Todos los operadores</option>
                    <option v-for="o in operadores" :key="o.operador_id" :value="o.operador_id">{{ o.nombre }}</option>
                </AppSelect>
                <AppSelect v-model="filtros.estado" aria-label="Estado" :disabled="ocupado" @change="cargar()">
                    <option value="">Todos los estados</option>
                    <option v-for="(nombre, clave) in estados" :key="clave" :value="clave">{{ nombre }}</option>
                </AppSelect>
            </div>
            <div v-if="!ocupado" class="grid gap-2 sm:grid-cols-3">
                <div v-for="clave in Object.keys(estados).filter(k => !filtros.estado || k === filtros.estado)" :key="clave" class="resumen">
                    <b>{{ estados[clave] }} · {{ resumen[clave]?.cantidad || 0 }}</b>
                    <small>{{ kilos(resumen[clave]?.gramos || 0) }} · {{ money(resumen[clave]?.importe) }}</small>
                </div>
            </div>
            <small v-if="resumen.cobrado">Importes de etiqueta al emitir, antes de descuentos, devoluciones y cancelaciones.</small>
            <p v-if="ocupado">Consultando pesajes…</p>
            <p v-else-if="!lista.length">Todavía no hay pesajes.</p>
            <button v-for="p in lista" :key="p.codigo" class="fila" :disabled="ocupado" @click="cargar(p.codigo)">
                <span><b>{{ p.descripcion }}</b><small>{{ p.codigo }} · {{ fechaPesaje(p.fecha) }} · {{ kilos(p.gramos) }} · {{ p.operador }}</small>
                    <small v-if="p.ticket_folio">Ticket {{ p.ticket_folio }} · {{ p.venta_estado }} {{ Number(p.devuelto) ? '· con devolución' : '' }}</small>
                </span>
                <span class="text-right"><b>{{ money(p.importe) }}</b><small>{{ p.estado }}</small></span>
                <ChevronRight :size="18" />
            </button>
            <div v-if="mas || pagina > 1" class="flex justify-between mt-4">
                <AppButton variant="secondary" :disabled="pagina === 1 || ocupado" @click="cargar('', pagina - 1)">Anterior</AppButton>
                <AppButton variant="secondary" :disabled="!mas || ocupado" @click="cargar('', pagina + 1)">Siguiente</AppButton>
            </div>
        </template>
        <template v-else>
            <AppButton :icon="ArrowLeft" variant="ghost" size="lg" :disabled="ocupado" @click="cargar('', pagina)">Todos los pesajes</AppButton>
            <section class="resumen">
                <h3>{{ detalle.descripcion }}</h3>
                <p>{{ kilos(detalle.gramos) }} × {{ money(detalle.precio_kg) }}/kg = <b>{{ money(detalle.importe) }}</b></p>
                <small>{{ detalle.operador }} · {{ fechaPesaje(detalle.fecha) }} · {{ detalle.estado }}</small>
                <p v-if="detalle.ticket_folio">Ticket {{ detalle.ticket_folio }} · Venta {{ detalle.venta_estado }}</p>
                <small v-if="Number(detalle.devuelto)">Devuelto {{ kilos(Math.round(detalle.devuelto * 1000)) }}</small>
            </section>
            <p v-for="evento in detalle.eventos" :key="evento.id" class="evento">
                {{ fechaPesaje(evento.fecha) }} · {{ nombres[evento.tipo] }}
                <span v-if="['anulacion','reimpresion'].includes(evento.tipo)"> · {{ evento.motivo }}</span>
            </p>
            <template v-if="detalle.estado === 'pendiente'">
                <form v-if="accion" class="mt-5" @submit.prevent="ejecutar(accion)">
                    <label for="motivo">Motivo de {{ accion === 'anular' ? 'anulación' : 'reimpresión' }}</label>
                    <AppInput id="motivo" v-model="motivo" required maxlength="255" size="lg" class="mt-2" />
                    <div class="acciones">
                        <AppButton variant="secondary" size="lg" :disabled="ocupado" @click="accion = ''; motivo = ''">Cancelar</AppButton>
                        <AppButton type="submit" :variant="accion === 'anular' ? 'danger' : 'primary'" size="lg"
                            :disabled="!motivo.trim() || ocupado">{{ accion === 'anular' ? 'Confirmar anulación' : 'Reimprimir etiqueta' }}</AppButton>
                    </div>
                </form>
                <div v-else class="acciones">
                    <AppButton v-if="primera" size="lg" :icon="Printer" :disabled="ocupado" @click="ejecutar('imprimir')">Imprimir etiqueta</AppButton>
                    <AppButton v-else-if="reimprimir" size="lg" :icon="Printer" :disabled="ocupado" @click="accion = 'reimprimir'">Reimprimir</AppButton>
                    <small v-else>Para otra copia, solicita una reimpresión al supervisor.</small>
                    <AppButton v-if="anular" variant="secondary" size="lg" :icon="Ban" :disabled="ocupado" @click="accion = 'anular'">Anular</AppButton>
                </div>
            </template>
        </template>
    </AppModal>
</template>

<style scoped>
.fila { display: grid; grid-template-columns: 1fr auto auto; gap: 14px; text-align: left; width: 100%; padding: 13px 6px; border-bottom: 1px solid var(--line); align-items: center; cursor: pointer; overflow-wrap: anywhere; }
.fila:hover { background: var(--surface-2); }
small, .evento { display: block; font-size: 14px; color: var(--muted); margin-top: 4px; overflow-wrap: anywhere; }
.resumen { margin: 12px 0 18px; background: var(--surface-2); padding: 16px; border-radius: var(--radius); overflow-wrap: anywhere; }
h3 { font-size: 20px; font-weight: 700; }
.acciones { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 20px; }
</style>
