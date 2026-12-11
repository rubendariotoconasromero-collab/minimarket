<script>
import AppLayout from '../../Layouts/AppLayout.vue';
export default { layout: AppLayout };
</script>

<script setup>
import { Barcode, Minus, Plus, Printer, Search } from 'lucide-vue-next';
import JsBarcode from 'jsbarcode';
import { computed, nextTick, ref } from 'vue';
import AppCheckbox from '../../Components/ui/AppCheckbox.vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';
import AppSelect from '../../Components/ui/AppSelect.vue';
import AppTable from '../../Components/ui/AppTable.vue';
import PageHeader from '../../Components/ui/PageHeader.vue';
import { apiGet, buscarProductos, money } from '../../lib/api';

const buscar = ref('');
const resultados = ref([]);
const mostrarResultados = ref(false);
let timer = null;

const producto = ref(null);
const variantes = ref([]);
const varianteSel = ref('');
const ancho = ref(40);
const alto = ref(25);
const cantidad = ref(1);
const mostrarPrecio = ref(true);

async function buscarProducto() {
    resultados.value = await buscarProductos(buscar.value, { limit: 15 });
    mostrarResultados.value = true;
}
function onEscribir() { clearTimeout(timer); timer = setTimeout(buscarProducto, 220); }

async function seleccionar(p) {
    producto.value = p;
    mostrarResultados.value = false;
    buscar.value = p.descripcion;
    varianteSel.value = '';
    variantes.value = [{ valor: '', etiqueta: 'Precio normal', precio: Number(p.precio_venta) }];
    if (Number(p.precio_mayoreo) > 0) variantes.value.push({ valor: '__mayoreo', etiqueta: 'Mayoreo', precio: Number(p.precio_mayoreo) });
    try {
        const det = await apiGet(`/api/productos/${p.id}`);
        (det.precios_extra || []).forEach((x, i) => {
            variantes.value.push({ valor: 'x' + i, etiqueta: `${x.nombre} (x${x.multiplicador})`, precio: Number(x.precio) });
        });
    } catch (_) {}
    await nextTick();
    dibujarBarras();
}

const precioActual = computed(() => {
    const v = variantes.value.find((x) => x.valor === varianteSel.value);
    return v ? v.precio : Number(producto.value?.precio_venta || 0);
});

function barrasFake(code) {
    const digits = String(code || '000000').split('');
    let bars = '';
    digits.forEach((d, i) => {
        const w = (parseInt(d, 10) % 4) + 1;
        bars += `<i style="width:${w}px"></i><i style="width:1px;background:transparent"></i>`;
        if (i % 3 === 0) bars += `<i style="width:2px;background:transparent"></i>`;
    });
    return bars;
}

function dibujarBarras() {
    if (!producto.value?.codigo_barras) return;
    document.querySelectorAll('.et-barcode').forEach((svg) => {
        try { JsBarcode(svg, String(producto.value.codigo_barras), { format: 'CODE128', height: 34, displayValue: false, margin: 0 }); } catch (_) {}
    });
}

function cambiarCantidadEtiquetas(delta) {
    cantidad.value = Math.max(1, Math.min(500, (parseInt(cantidad.value) || 1) + delta));
}

function imprimir() {
    window.print();
}

const columnas = [
    { key: 'tamano', label: 'Tamaño' },
    { key: 'cantidad', label: 'Cantidad', align: 'right' },
    { key: 'precio', label: 'Precio', align: 'right' },
];
const filasResumen = computed(() => [{
    tamano: `${ancho.value}×${alto.value} mm`,
    cantidad: cantidad.value,
    precio: producto.value ? money(precioActual.value) : '—',
}]);
</script>

<template>
    <div>
        <PageHeader title="Impresión de código" subtitle="Generar etiquetas para impresora térmica" :icon="Barcode" />

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <div class="buscador">
                    <AppField label="Buscar producto">
                        <AppInput v-model="buscar" type="text" placeholder="Buscar producto…" autocomplete="off" @input="onEscribir">
                            <template #prefix><Search :size="16" /></template>
                        </AppInput>
                    </AppField>
                    <div v-if="mostrarResultados" class="resultados">
                        <button v-for="p in resultados" :key="p.id" type="button" class="resultado" @click="seleccionar(p)">
                            <span class="resultado__info">
                                <b>{{ p.descripcion }}</b>
                                <span class="muted text-xs">{{ p.codigo_barras || '' }}</span>
                            </span>
                            <b class="num text-success-text">{{ money(p.precio_venta) }}</b>
                        </button>
                        <p v-if="!resultados.length" class="vacio">Sin resultados</p>
                    </div>
                </div>

                <AppField label="Seleccionar talla / color (precio especial)" class="mt-3">
                    <AppSelect v-model="varianteSel" @change="dibujarBarras">
                        <option v-for="v in variantes" :key="v.valor" :value="v.valor">{{ v.etiqueta }} · {{ money(v.precio) }}</option>
                    </AppSelect>
                </AppField>

                <h3 class="card-title mt-4">Configuración de etiqueta</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <AppField label="Ancho (mm)"><AppInput v-model="ancho" type="number" min="15" max="100" /></AppField>
                    <AppField label="Alto (mm)"><AppInput v-model="alto" type="number" min="10" max="80" /></AppField>
                </div>
                <AppField label="Cantidad de etiquetas" class="mt-3">
                    <span class="qty">
                        <AppButton variant="secondary" icon-only :icon="Minus" aria-label="Disminuir etiquetas" @click="cambiarCantidadEtiquetas(-1)" />
                        <AppInput v-model="cantidad" type="number" min="1" max="500" class="qty__input" aria-label="Cantidad de etiquetas" />
                        <AppButton variant="secondary" icon-only :icon="Plus" aria-label="Aumentar etiquetas" @click="cambiarCantidadEtiquetas(1)" />
                    </span>
                </AppField>
                <AppCheckbox v-model="mostrarPrecio" label="Mostrar precio en etiqueta" class="mt-3" />

                <AppButton block size="lg" class="mt-4" :icon="Printer" :disabled="!producto" @click="imprimir">Generar PDF e imprimir</AppButton>
            </section>

            <section class="card">
                <h3 class="card-title">Vista previa de etiqueta</h3>
                <div id="etPreview" class="preview-wrap">
                    <div v-if="!producto" class="muted">Seleccione un producto para ver la vista previa</div>
                    <div v-else class="sku-label" :style="{ width: Math.round(ancho * 3.78) + 'px' }">
                        <div class="truncate text-[11px] font-bold">{{ producto.descripcion }}</div>
                        <svg v-if="producto.codigo_barras" class="et-barcode mx-auto"></svg>
                        <div v-else class="bars" v-html="barrasFake(producto.id)"></div>
                        <div class="text-[9px] tracking-widest">{{ producto.codigo_barras || '' }}</div>
                        <div v-if="mostrarPrecio" class="text-xs font-extrabold">{{ money(precioActual) }}</div>
                    </div>
                </div>
                <div class="mt-4">
                    <AppTable :columns="columnas" :rows="filasResumen" dense />
                </div>
            </section>
        </div>

        <div id="labelSheet" class="mt-5 flex flex-wrap gap-3">
            <template v-if="producto">
                <div v-for="n in Math.min(500, Math.max(1, parseInt(cantidad) || 1))" :key="n" class="sku-label" :style="{ width: Math.round(ancho * 3.78) + 'px' }">
                    <div class="truncate text-[11px] font-bold">{{ producto.descripcion }}</div>
                    <div class="bars" v-html="barrasFake(producto.codigo_barras || producto.id)"></div>
                    <div class="text-[9px] tracking-widest">{{ producto.codigo_barras || '' }}</div>
                    <div v-if="mostrarPrecio" class="text-xs font-extrabold">{{ money(precioActual) }}</div>
                </div>
            </template>
        </div>
    </div>
</template>

<style>
/* Zona imprimible: colores fijos blanco/negro para papel (no usar tokens) */
.sku-label { border: 1px dashed #64748b; border-radius: 8px; background: #fff; color: #111; padding: 8px; text-align: center; }
.sku-label .bars { display: flex; justify-content: center; gap: 1px; height: 44px; align-items: stretch; margin: 6px 0; }
.sku-label .bars i { background: #111; display: block; }
/* Alcance limitado: si la página actual no tiene #labelSheet, no oculta nada al imprimir. */
@media print {
    body:has(#labelSheet) * { visibility: hidden; }
    body:has(#labelSheet) #labelSheet,
    body:has(#labelSheet) #labelSheet * { visibility: visible; }
    body:has(#labelSheet) #labelSheet { position: absolute; left: 0; top: 0; }
}
</style>

<style scoped>
.card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-lg); padding: 18px; box-shadow: var(--shadow-sm); }
.card-title { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.buscador { position: relative; }
.resultados {
    position: absolute; left: 0; right: 0; top: 100%; z-index: 30; margin-top: 4px; max-height: 256px; overflow-y: auto;
    background: var(--surface); border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow-lg); padding: 6px;
}
.resultado {
    display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%;
    text-align: left; padding: 9px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--fg); font: inherit; font-size: 13px; cursor: pointer;
}
.resultado:hover { background: var(--surface-2); }
.resultado__info { display: flex; flex-direction: column; gap: 2px; }
.vacio { margin: 0; padding: 10px; color: var(--muted); font-size: 13px; }
.preview-wrap { display: flex; justify-content: center; padding: 12px 0; }
.qty { display: inline-flex; align-items: center; gap: 4px; }
.qty__input { width: 90px; text-align: center; }
.muted { color: var(--muted); }
.text-xs { font-size: 12px; }
.num { font-variant-numeric: tabular-nums; }
</style>
