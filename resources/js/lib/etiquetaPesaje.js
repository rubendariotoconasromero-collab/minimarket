import JsBarcode from 'jsbarcode';

export function kilos(gramos) {
    return (gramos / 1000).toFixed(3).replace('.', ',') + ' kg';
}

const fechaLocal = new Intl.DateTimeFormat('es-BO', {
    timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: '2-digit',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
});

export function fechaPesaje(fecha) {
    return fechaLocal.format(new Date(fecha)).replace(',', '');
}

export function barrasPesaje(codigo) {
    if (!/^98(?:[0-9]{2}){2,7}$/.test(codigo)) throw new Error('Folio de pesaje inválido.');
    const destino = {};
    JsBarcode(destino, codigo, { format: 'CODE128C', displayValue: false });
    return destino.encodings.map(e => e.data).join('');
}

function elemento(tipo, atributos) {
    const nodo = document.createElementNS('http://www.w3.org/2000/svg', tipo);
    for (const [nombre, valor] of Object.entries(atributos)) nodo.setAttribute(nombre, valor);
    return nodo;
}

// L60 de 40 × 30 mm. La cola compartida tiene otro origen que la USB de la prueba v4.
export function imprimirEtiqueta(pesaje, negocio, perfil = 'balanza') {
    const patron = barrasPesaje(pesaje.codigo);
    const medio = perfil === 'red' ? 23 : 29;
    const bajar = perfil === 'red' ? 4.5 : 0;
    const modulo = 0.25;
    const inicio = Math.min(medio - patron.length * modulo / 2, 39.5 - patron.length * modulo);
    const svg = elemento('svg', {
        id: 'etiquetaPesaje', width: '40mm', height: '30mm', viewBox: '0 0 40 30',
        'font-family': 'Arial,sans-serif', 'text-anchor': 'middle', fill: 'black',
    });
    const estilo = document.createElement('style');
    estilo.textContent = [
        '@page { size: 40mm 30mm; margin: 0; }',
        '@media screen { #etiquetaPesaje { position: absolute; right: 100%; visibility: hidden; } }',
        '@media print { html, body { margin: 0 !important; padding: 0 !important; background: white !important; }',
        'body > :not(#etiquetaPesaje) { display: none !important; }',
        '#etiquetaPesaje { display: block; width: 40mm; height: 30mm; max-width: none; break-inside: avoid; } }',
    ].join('\n');
    document.head.append(estilo);
    document.body.append(svg);
    function linea(y, tamano, valor, negrita = false) {
        const nodo = elemento('text', { x: medio, y: y + bajar, 'font-size': tamano, 'font-weight': negrita ? 700 : 400 });
        nodo.textContent = valor;
        svg.append(nodo);
        if (nodo.getComputedTextLength?.() > 21) {
            nodo.setAttribute('textLength', '21');
            nodo.setAttribute('lengthAdjust', 'spacingAndGlyphs');
        }
    }
    try {
        const producto = pesaje.descripcion.toUpperCase();
        if (producto.length > 22) {
            linea(1.95, 1.65, producto.slice(0, 22), true);
            linea(4.15, 1.65, producto.length > 44 ? producto.slice(22, 43) + '…' : producto.slice(22), true);
        } else {
            linea(1.95, 1.65, negocio.slice(0, 24), true);
            linea(4.15, producto.length > 14 ? 1.62 : 2.18, producto, true);
        }
        const bs = n => 'Bs ' + Number(n).toFixed(2).replace('.', ',');
        linea(6.15, 1.85, kilos(pesaje.gramos) + ' × ' + bs(pesaje.precio_kg) + '/kg');
        linea(8.65, 2.82, bs(pesaje.importe), true);
        linea(10.45, 1.55, fechaPesaje(pesaje.fecha) + ' · ' + pesaje.operador.slice(0, 8));
        const barras = elemento('g', { 'shape-rendering': 'crispEdges' });
        for (const tramo of patron.matchAll(/1+/g)) {
            barras.append(elemento('rect', {
                x: inicio + tramo.index * modulo, y: 11 + bajar, width: tramo[0].length * modulo, height: 6.25,
            }));
        }
        svg.append(barras);
        linea(19.85, 2.45, pesaje.codigo);
        svg.lastChild.setAttribute('font-family', 'monospace');
        window.print();
    } finally {
        svg.remove();
        estilo.remove();
    }
}
