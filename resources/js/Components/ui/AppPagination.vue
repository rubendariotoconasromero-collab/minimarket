<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    links: { type: Array, default: () => [] },
    from: { type: Number, default: 0 },
    to: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
});

function decodificar(texto) {
    return String(texto ?? '')
        .replace(/<[^>]*>/g, '')
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'")
        .replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(Number(n)))
        .trim();
}

const paginas = computed(() => props.links.map((l) => {
    const texto = decodificar(l.label);
    const esAnterior = /previous|anterior|«/i.test(texto);
    const esSiguiente = /next|siguiente|»/i.test(texto);
    const tipo = esAnterior ? 'prev' : esSiguiente ? 'next' : 'page';
    const etiqueta = tipo === 'prev' ? 'Anterior' : tipo === 'next' ? 'Siguiente' : texto;
    return { ...l, tipo, etiqueta };
}));

const mostrarResumen = computed(() => props.total > 0);
</script>

<template>
    <nav v-if="links.length" class="ui-pager" aria-label="Paginación">
        <span v-if="mostrarResumen" class="ui-pager__info num">Mostrando {{ from }}–{{ to }} de {{ total }}</span>
        <span class="ui-pager__links">
            <template v-for="(l, i) in paginas" :key="i">
                <Link
                    v-if="l.url"
                    :href="l.url"
                    preserve-scroll
                    class="ui-pager__btn"
                    :class="{ 'ui-pager__btn--active': l.active }"
                    :aria-current="l.active ? 'page' : undefined"
                    :aria-label="l.tipo === 'prev' ? 'Anterior' : l.tipo === 'next' ? 'Siguiente' : undefined"
                >
                    <ChevronLeft v-if="l.tipo === 'prev'" :size="16" aria-hidden="true" />
                    <ChevronRight v-else-if="l.tipo === 'next'" :size="16" aria-hidden="true" />
                    <span v-if="l.tipo === 'page'">{{ l.etiqueta }}</span>
                    <span v-else class="ui-pager__texto">{{ l.etiqueta }}</span>
                </Link>
                <span v-else-if="l.active" class="ui-pager__btn ui-pager__btn--active" aria-current="page">
                    <ChevronLeft v-if="l.tipo === 'prev'" :size="16" aria-hidden="true" />
                    <ChevronRight v-else-if="l.tipo === 'next'" :size="16" aria-hidden="true" />
                    <span v-if="l.tipo === 'page'">{{ l.etiqueta }}</span>
                    <span v-else class="ui-pager__texto">{{ l.etiqueta }}</span>
                </span>
                <span v-else class="ui-pager__btn ui-pager__btn--disabled" aria-disabled="true">
                    <ChevronLeft v-if="l.tipo === 'prev'" :size="16" aria-hidden="true" />
                    <ChevronRight v-else-if="l.tipo === 'next'" :size="16" aria-hidden="true" />
                    <span v-if="l.tipo === 'page'">{{ l.etiqueta }}</span>
                    <span v-else class="ui-pager__texto">{{ l.etiqueta }}</span>
                </span>
            </template>
        </span>
    </nav>
</template>

<style scoped>
.ui-pager { display: flex; gap: 8px; align-items: center; justify-content: space-between; flex-wrap: wrap; margin-top: 12px; }
.ui-pager__info { font-size: 12.5px; color: var(--muted); font-weight: 600; }
.ui-pager__links { display: inline-flex; gap: 6px; flex-wrap: wrap; margin-left: auto; }
.ui-pager__btn {
    display: inline-flex; align-items: center; gap: 4px; padding: 7px 12px; border-radius: 10px;
    border: 1px solid var(--line-strong); background: var(--surface); color: var(--fg);
    font-size: 12.5px; font-weight: 700; text-decoration: none; min-height: 36px;
}
.ui-pager__btn:hover { background: var(--surface-2); text-decoration: none; }
.ui-pager__btn:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.ui-pager__btn--active { background: var(--brand-solid); border-color: var(--brand-solid); color: var(--brand-fg); }
.ui-pager__btn--disabled { opacity: .45; cursor: not-allowed; }
@media (max-width: 480px) { .ui-pager__texto { display: none; } }
</style>
