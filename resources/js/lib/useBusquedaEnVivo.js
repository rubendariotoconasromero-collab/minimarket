import { getCurrentInstance, onBeforeUnmount, ref } from 'vue';

// Núcleo de los buscadores con lista: debounce, secuencia y estados.
// Sin UI: AppCombobox (u otro componente) decide cómo pintar resultados.
export function useBusquedaEnVivo({
    buscar,
    debounce = 220,
    minChars = 1,
} = {}) {
    const consulta = ref('');
    const resultados = ref([]);
    const abierto = ref(false);
    const cargando = ref(false);
    const buscado = ref(false);

    let timer = null;
    let generacion = 0;

    function cancelarTimer() {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    function invalidar() {
        generacion += 1;
        cancelarTimer();
        return generacion;
    }

    function cerrar() {
        invalidar();
        abierto.value = false;
        cargando.value = false;
    }

    function limpiar() {
        invalidar();
        consulta.value = '';
        resultados.value = [];
        abierto.value = false;
        cargando.value = false;
        buscado.value = false;
    }

    function abrir() {
        if (consulta.value.trim().length >= minChars) {
            abierto.value = true;
        }
    }

    async function ejecutar(texto, token) {
        try {
            const respuesta = await buscar(texto);
            if (token !== generacion || !abierto.value) return;
            resultados.value = Array.isArray(respuesta) ? respuesta : [];
            buscado.value = true;
        } catch {
            if (token !== generacion) return;
            resultados.value = [];
            buscado.value = true;
        } finally {
            if (token === generacion) cargando.value = false;
        }
    }

    function mostrar(texto, filas) {
        invalidar();
        consulta.value = String(texto ?? '');
        resultados.value = Array.isArray(filas) ? filas : [];
        abierto.value = true;
        cargando.value = false;
        buscado.value = true;
    }

    function alEscribir(texto) {
        consulta.value = String(texto ?? '');
        invalidar();
        resultados.value = [];
        buscado.value = false;
        cargando.value = false;

        const limpio = consulta.value.trim();
        if (limpio.length < minChars) {
            abierto.value = false;
            return;
        }

        abierto.value = true;
        cargando.value = true;
        const token = generacion;
        timer = setTimeout(() => {
            timer = null;
            ejecutar(limpio, token);
        }, debounce);
    }

    if (getCurrentInstance()) {
        onBeforeUnmount(cerrar);
    }

    return {
        consulta,
        resultados,
        abierto,
        cargando,
        buscado,
        mostrar,
        alEscribir,
        abrir,
        cerrar,
        limpiar,
    };
}
