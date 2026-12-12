import { apiGet } from './api';

// El generador de folios usa CODE128C, con un número par de cifras. EAN-13 sigue su propio flujo.
export function esCodigoPesaje(codigo) {
    return /^98(?:[0-9]{2}){2,7}$/.test(String(codigo ?? '').trim());
}

export async function consultarBolsa(codigo, sucursal) {
    if (!esCodigoPesaje(codigo)) throw new Error('El formato del folio de pesaje es inválido.');
    const url = '/api/ventas/pesajes/' + encodeURIComponent(codigo)
        + (sucursal ? '?sucursal_id=' + sucursal : '');
    let datos;
    try {
        datos = await apiGet(url, { signal: AbortSignal.timeout?.(8000) });
    } catch (e) {
        if ([403, 404, 409].includes(e.status)) throw e;
        if (e.status === 401) throw new Error('Vuelve a iniciar sesión para verificar la etiqueta.');
        throw new Error('No se pudo verificar la etiqueta ' + codigo + '. Comprueba la conexión y reintenta.');
    }

    if (datos?.codigo === codigo && datos.tipo === 'producto') return null;
    if (datos?.codigo !== codigo || datos.tipo !== 'pesaje' || datos.estado !== 'pendiente'
        || !Number.isInteger(datos.producto_id) || !Number.isInteger(datos.gramos) || datos.gramos <= 0
        || !(Number(datos.precio_kg) > 0) || !(Number(datos.importe) > 0)) {
        throw new Error('No se pudo validar el folio ' + codigo + '.');
    }

    return {
        pesaje_codigo: codigo, gramos: datos.gramos, importe_pesaje: Number(datos.importe),
        producto_id: datos.producto_id, descripcion: datos.descripcion, tipo_venta: 'granel',
        precio: Number(datos.precio_kg), cantidad: datos.gramos / 1000, descuento: 0,
    };
}
