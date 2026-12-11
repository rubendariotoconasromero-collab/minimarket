// Decide qué hacer con el texto enviado por Enter en un buscador de productos.
// Un código que no existe no debe agregar un producto parecido.
export function resolverEnter(texto, resultados) {
    const buscado = String(texto ?? '').trim();
    const filas = Array.isArray(resultados) ? resultados : [];

    if (!buscado) return { tipo: 'no-encontrado' };

    const exacto = filas.find((p) => String(p?.codigo_barras ?? '').trim() === buscado);
    if (exacto) return { tipo: 'producto', producto: exacto };

    if (/^\d+$/.test(buscado)) return { tipo: 'no-encontrado' };

    if (filas.length === 1) return { tipo: 'producto', producto: filas[0] };
    if (filas.length > 1) return { tipo: 'lista' };

    return { tipo: 'no-encontrado' };
}
