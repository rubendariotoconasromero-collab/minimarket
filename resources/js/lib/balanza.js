export const IP_BALANZA = '192.168.1.6';
const VIGENCIA_MS = 1000;

export function usaServidor() {
    return location.protocol === 'https:';
}

// Desde HTTPS se consulta al mismo origen. Cada consulta termina antes de iniciar la siguiente.
function consultarServidor(recibir, fallo, sucursalId) {
    const solicitud = new AbortController();
    let siguiente;
    async function consultar() {
        const inicio = Date.now();
        try {
            const url = '/api/balanza/peso' + (sucursalId ? '?sucursal_id=' + sucursalId : '');
            const respuesta = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: solicitud.signal,
                cache: 'no-store',
                redirect: 'error',
            });
            if (!respuesta.ok) { fallo(); return; }
            const datos = await respuesta.json();
            if (solicitud.signal.aborted) return;
            recibir(datos, inicio);
            if (!solicitud.signal.aborted) siguiente = setTimeout(consultar, 300);
        } catch {
            if (!solicitud.signal.aborted) fallo();
        }
    }
    consultar();
    return () => {
        clearTimeout(siguiente);
        solicitud.abort();
    };
}

function conectarDirecto(ip, recibir, fallo) {
    const socket = new WebSocket(`ws://${ip}:5000/ws`);
    socket.onclose = socket.onerror = fallo;
    socket.onmessage = ({ data }) => {
        try { recibir(JSON.parse(data), Date.now()); }
        catch { fallo(); }
    };
    return () => {
        socket.onmessage = socket.onclose = socket.onerror = null;
        socket.close();
    };
}

// Una conexión abierta puede repetir el contador si el puerto deja de recibir datos.
export function escucharPeso(ip, actualizar, { sucursalId } = {}) {
    let detener;
    let espera;
    let reintento;

    function desconectar() {
        clearTimeout(espera);
        detener?.();
        detener = null;
    }

    function reconectar() {
        desconectar();
        actualizar({ estado: 'Sin conexión. Reintentando…' });
        reintento = setTimeout(conectar, 2000);
    }

    function conectar() {
        let contador = null;
        function recibir(lectura, inicio) {
            const vence = inicio + VIGENCIA_MS;
            if (Date.now() >= vence || !Number.isSafeInteger(lectura?.lecturas) || lectura.unidad !== 'kg') {
                reconectar();
                return;
            }
            const { conectada, estable, gramos, lecturas } = lectura;
            if (conectada !== true || !Number.isSafeInteger(gramos) || gramos < 0) {
                actualizar({ estado: gramos < 0 ? 'Ajusta el cero de la balanza' : 'Sin señal de la balanza' });
                contador = null;
                return;
            }
            if (contador === lecturas) return;
            clearTimeout(espera);
            espera = setTimeout(reconectar, vence - Date.now());
            // Exigir un avance del contador después de abrir o recuperar la conexión.
            const confirmada = contador !== null && lecturas > contador && estable === true;
            const lista = confirmada && gramos > 0;
            contador = lecturas;
            actualizar({
                kg: gramos / 1000,
                gramos,
                ceroEstable: confirmada && gramos === 0,
                estado: gramos === 0 ? 'Coloca el producto' : lista ? 'Peso estable' : 'Esperando peso estable…',
                vence: lista ? vence : 0,
            });
        }
        espera = setTimeout(reconectar, 3000);
        try {
            detener = sucursalId || usaServidor()
                ? consultarServidor(recibir, reconectar, sucursalId)
                : conectarDirecto(ip, recibir, reconectar);
        } catch {
            reconectar();
        }
    }

    actualizar({ estado: 'Conectando con la balanza…' });
    conectar();
    return () => {
        clearTimeout(reintento);
        desconectar();
    };
}
