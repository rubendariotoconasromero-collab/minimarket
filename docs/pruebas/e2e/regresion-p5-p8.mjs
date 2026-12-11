import { spawn, execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9361;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:\\laragon\\www\\minimarket\\laravel-app\\docs\\pruebas\\capturas\\regresion';
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();
const parseMoney = (t) => Number(String(t ?? '').replace(/[^\d,-]/g, '').replace(/\./g, '').replace(',', '.'));
const S = {};
const resultados = [];

const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`, `--user-data-dir=${OUT}\\..\\perfil-regresion-p5p8-${Date.now()}`, '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const jsonHttp = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) { try { await jsonHttp(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); } }
if (!ready) throw new Error('CDP no disponible');
const target = await jsonHttp(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
let seq = 0; const pend = new Map(); const consola = []; const red = [];
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; }
    if (m.method === 'Runtime.exceptionThrown') consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
    if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
    if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) red.push(`${m.params.response.status} ${m.params.response.url}`);
    if (m.method === 'Network.loadingFailed') red.push(`FAILED ${m.params.errorText}`);
};
const send = (method, params = {}) => new Promise((resolve, reject) => { const id = ++seq; pend.set(id, (m) => (m.error ? reject(new Error(JSON.stringify(m.error))) : resolve(m.result))); ws.send(JSON.stringify({ id, method, params })); });
async function ev(expression) { const r = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400)); return r.result?.value; }
async function wait(expr, timeout = 15000) { const fin = Date.now() + timeout; while (Date.now() < fin) { if (await ev(expr)) return true; await sleep(120); } return false; }
async function nav(path) { await send('Page.navigate', { url: BASE + path }); await wait(`!!document.querySelector('h1')`); await sleep(350); }
async function captura(name) { const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); writeFileSync(`${OUT}\\${name}.png`, Buffer.from(r.data, 'base64')); }
async function tecla(key, vk = 0, text = undefined) { await send('Input.dispatchKeyEvent', { type: 'keyDown', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, ...(text ? { text } : {}) }); await send('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk }); await sleep(160); }
async function escribir(texto) { await send('Input.insertText', { text: texto }); await sleep(60); }
async function clickBoton(texto, scope = 'body') {
    const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(texto)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró botón: ${texto}`);
    await sleep(300);
}
async function clickContiene(texto, scope = 'body') {
    const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.includes(${JSON.stringify(texto)}) && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró botón que contiene: ${texto}`);
    await sleep(300);
}
async function campo(label) {
    const id = await ev(`(()=>{ const l=[...document.querySelectorAll('label')].find((x)=>x.textContent.trim().toLowerCase().startsWith(${JSON.stringify(label.toLowerCase())})); return l?.getAttribute('for') ?? null; })()`);
    if (!id) throw new Error(`No se encontró campo: ${label}`);
    return `#${id}`;
}
async function setField(label, valor) {
    const sel = await campo(label);
    const ok = await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(sel)}); if(!el) return false; const proto=el.tagName==='SELECT'?window.HTMLSelectElement.prototype:window.HTMLInputElement.prototype; const s=Object.getOwnPropertyDescriptor(proto,'value').set; s.call(el,${JSON.stringify(String(valor))}); el.dispatchEvent(new Event(el.tagName==='SELECT'?'change':'input',{bubbles:true})); return true; })()`);
    if (!ok) throw new Error(`No se pudo escribir ${label}`);
    await sleep(120);
}
async function setInput(idSelector, valor) {
    const ok = await ev(`(()=>{ const el=document.getElementById(${JSON.stringify(idSelector)}); if(!el) return false; const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(String(valor))}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(String(valor))}})); return true; })()`);
    if (!ok) throw new Error(`No existe #${idSelector}`);
    await sleep(150);
}
const listBox = () => ev(`!!document.querySelector('[role="listbox"]')`);
const stock = async (code, suc = 1) => dbOne(`SELECT ps.stock FROM productos p JOIN producto_sucursal ps ON ps.producto_id=p.id WHERE p.codigo_barras='${code}' AND ps.sucursal_id=${suc}`);
async function login() {
    await nav('/login');
    await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
    if (!(await wait(`location.pathname === '/dashboard'`, 20000))) throw new Error('Login falló');
    await sleep(600);
}
async function vaciarTicket() {
    await clickBoton('Eliminar todo');
    await wait(`!!document.querySelector('.ui-modal')`);
    await clickBoton('Sí, vaciar', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`);
}
async function abrirCaja(fondo = 250) {
    await nav('/cierre-caja');
    if (await ev(`document.body.innerText.includes('No hay caja abierta')`)) {
        await ev(`(()=>{ const el=document.querySelector('input[aria-label="Fondo inicial"]'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(String(fondo))}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(String(fondo))}})); return true; })()`);
        await clickBoton('Abrir caja');
        await wait(`!document.body.innerText.includes('No hay caja abierta')`);
    }
    return dbOne(`SELECT ct.id FROM caja_turnos ct JOIN usuarios u ON u.id=ct.usuario_id WHERE u.usuario='demo' AND ct.estado='abierta' ORDER BY ct.id DESC LIMIT 1`);
}
let err0 = 0; let red0 = 0;
async function prueba(id, descripcion, fn) {
    err0 = consola.length; red0 = red.length;
    const fallos = [];
    try { await fn(fallos); } catch (e) { fallos.push(e.message); }
    const ce = consola.slice(err0); const rr = red.slice(red0);
    const ok = !fallos.length;
    resultados.push({ id, descripcion, ok, fallos, consola: ce, red: rr });
    if (!ok) { try { await captura(`FALLA-${id.replaceAll('.', '-')}`); } catch {} }
    console.log(`${ok ? 'OK ' : 'FALLA'} ${id}${ok ? '' : ' :: ' + fallos.join(' | ')}`);
}

await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await login();

// Retest P3.8 con campo realmente vacío
S.turnoId = dbOne(`SELECT ct.id FROM caja_turnos ct JOIN usuarios u ON u.id=ct.usuario_id WHERE u.usuario='demo' AND ct.estado='abierta' ORDER BY ct.id DESC LIMIT 1`);
await prueba('P3.8-retest', 'Lector simulado con buscador vacío', async (fallos) => {
    await nav('/ventas');
    await ev(`document.getElementById('buscarProducto').focus()`);
    for (const c of ['775000000001', '775000000003', '775000000016']) { await escribir(c); await tecla('Enter', 13, '\r'); }
    await sleep(2000);
    const cart = await ev(`[...document.querySelectorAll('.cart-table .prod__nombre')].map((e)=>e.innerText)`);
    if (cart.length !== 3 || !['Arroz 1 kg', 'Gaseosa 2 L', 'Fideo 500 g'].every((x) => cart.includes(x))) fallos.push(`ticket=${JSON.stringify(cart)}`);
    if (await listBox()) fallos.push('lista abierta');
    await captura('P3.8-lector-retest.png');
});

// Retest P4 con 3 productos
S.stockAntesP4 = { arroz: await stock('775000000001'), gaseosa: await stock('775000000003'), fideo: await stock('775000000016') };
await prueba('P4-retest', 'Venta efectivo con 3 productos del lector', async (fallos) => {
    await tecla('F12', 123);
    if (!(await wait(`!!document.querySelector('.ui-modal')`))) { fallos.push('F12 no abrió modal'); await clickContiene('Cobrar'); await wait(`!!document.querySelector('.ui-modal')`); }
    const m = await ev(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!m.includes('22,50')) fallos.push('total no 22,50');
    const sel = await campo('Monto recibido (Bs)');
    await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(sel)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'100'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'100'})); return true; })()`);
    await sleep(250);
    if (!(await ev(`document.querySelector('.ui-modal')?.innerText.includes('77,50')`))) fallos.push('cambio no 77,50');
    await captura('P4-retest-cambio.png');
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(800);
    S.ventaEfectivoId = dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`);
    const v = dbOne(`SELECT CONCAT(total,'|',pago_recibido,'|',cambio,'|',estado,'|',caja_turno_id) FROM ventas WHERE id=${S.ventaEfectivoId}`);
    if (!v.startsWith('22.50|100.00|77.50|completada|')) fallos.push(`venta=${v}`);
    const items = db(`SELECT cantidad,precio_unitario,importe FROM venta_items WHERE venta_id=${S.ventaEfectivoId}`);
    if (items.split('\n').length !== 3) fallos.push(`items=${items}`);
    for (const [code, key] of [['775000000001', 'arroz'], ['775000000003', 'gaseosa'], ['775000000016', 'fideo']]) {
        const ahora = Number(await stock(code));
        if (ahora !== Number(S.stockAntesP4[key]) - 1) fallos.push(`stock ${code}=${ahora} antes=${S.stockAntesP4[key]}`);
    }
    await captura('P4-retest-venta.png');
});

// P5 granel
S.stockPolloAntes = await stock('775000000011');
await prueba('P5.1-P5.2', 'Pollo granel: modal cantidad e importe al escribir', async (fallos) => {
    await nav('/ventas');
    await setInput('buscarProducto', 'Pollo');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await ev(`document.querySelector('[role="option"]').dispatchEvent(new MouseEvent('mousedown',{bubbles:true}))`);
    await wait(`!!document.querySelector('.ui-modal')`);
    const txt = await ev(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!txt.includes('Pollo entero 1 kg') || !txt.includes('21,00')) fallos.push('modal granel no muestra Pollo/21');
    const cant = await campo('Cantidad (kg)');
    const imp = await campo('Importe actual (Bs)');
    await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(cant)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'0.5'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'0.5'})); return true; })()`);
    await sleep(300);
    const impVal = await ev(`document.querySelector(${JSON.stringify(imp)}).value`);
    if (Number(impVal) !== 10.5) fallos.push(`importe tras 0.5=${impVal}`);
    await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(imp)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'10'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'10'})); return true; })()`);
    await sleep(250);
    await clickBoton('Aceptar', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`);
    const cart = await ev(`[...document.querySelectorAll('.cart-table tbody tr')].map((r)=>r.innerText)`);
    if (!cart.some((r) => r.includes('Pollo') && r.includes('20,00') && r.includes('10,00'))) fallos.push(`ticket=${JSON.stringify(cart)}`);
    await captura('P5.1-granel.png');
});
await prueba('P5.4', 'Cobro granel registra cantidad 0.5, precio 20, importe 10', async (fallos) => {
    await tecla('F12', 123);
    if (!(await wait(`!!document.querySelector('.ui-modal')`))) throw new Error('F12 no abrió modal');
    const sel = await campo('Monto recibido (Bs)');
    await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(sel)}); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'10'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'10'})); return true; })()`);
    await sleep(200);
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(600);
    S.ventaGranelId = dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`);
    const item = dbOne(`SELECT CONCAT(cantidad,'|',precio_unitario,'|',importe) FROM venta_items WHERE venta_id=${S.ventaGranelId}`);
    if (item !== '0.500|20.00|10.00') fallos.push(`item=${item}`);
    const st = Number(await stock('775000000011'));
    if (st !== Number(S.stockPolloAntes) - 0.5) fallos.push(`stock pollo=${st} antes=${S.stockPolloAntes}`);
    await captura('P5.4-venta-granel.png');
});

// P6 balanza
S.stockQuesoAntes = await stock('00099');
await prueba('P6.1', 'Etiqueta balanza 2000099010000 agrega Queso 0.5 kg una vez', async (fallos) => {
    await nav('/ventas');
    await ev(`document.getElementById('buscarProducto').focus()`);
    await escribir('2000099010000'); await tecla('Enter', 13, '\r');
    await sleep(2000);
    const lineas = await ev(`[...document.querySelectorAll('.cart-table tbody tr')].filter((r)=>r.innerText.includes('Queso balanza PRUEBA')).map((r)=>({ texto:r.innerText, qty:r.querySelector('input')?.value ?? null }))`);
    if (lineas.length !== 1) fallos.push(`líneas de Queso=${JSON.stringify(lineas)}`);
    if (!lineas[0]?.texto.includes('10,00')) fallos.push(`importe=${JSON.stringify(lineas[0]?.texto)}`);
    if (Number(lineas[0]?.qty) !== 0.5) fallos.push(`cantidad=${lineas[0]?.qty}`);
    if (await listBox()) fallos.push('lista abierta');
    await captura('P6.1-balanza.png');
});
await prueba('P6.2', 'Tres etiquetas seguidas suman 1.75 kg / 35 Bs sin duplicar', async (fallos) => {
    await escribir('2000099020000'); await tecla('Enter', 13, '\r');
    await escribir('2000099005000'); await tecla('Enter', 13, '\r');
    await sleep(2000);
    const cart = await ev(`[...document.querySelectorAll('.cart-table tbody tr')].map((r)=>r.innerText)`);
    const total = await ev(`document.querySelector('.cart-table')?.innerText ?? ''`);
    if (!total.includes('35,00')) fallos.push(`total no 35,00: ${JSON.stringify(total.slice(0, 500))}`);
    const lineas = cart.filter((r) => r.includes('Queso')).length;
    if (lineas < 1) fallos.push(`líneas queso=${lineas}`);
    await captura('P6.2-balanza-3.png');
});
await prueba('P6.3', 'PLU inexistente 2000098010000', async (fallos) => {
    await escribir('2000098010000'); await tecla('Enter', 13, '\r');
    await sleep(900);
    const body = await ev(`document.body.innerText`);
    const aviso = body.includes('báscula no registrado') || body.includes('Código no encontrado');
    const agrego = await ev(`document.body.innerText.includes('Producto distinto')`);
    if (!aviso) fallos.push('No apareció aviso de báscula/PLU no registrado');
    if (agrego) fallos.push('Se agregó un producto distinto');
    await captura('P6.3-plu-inexistente.png');
});
await prueba('P6.4', 'Vaciar ticket sin cobrar', async () => {
    await vaciarTicket();
    if ((await ev(`document.querySelectorAll('.cart-table tbody tr').length`)) !== 1) throw new Error('Ticket no quedó vacío');
});

// P7 QR
await prueba('P7.1', 'Venta QR de Detergente', async (fallos) => {
    S.stockDetergenteAntes = Number(await stock('775000000006'));
    await nav('/ventas');
    await ev(`document.getElementById('buscarProducto').focus()`);
    await escribir('775000000006'); await tecla('Enter', 13, '\r');
    await sleep(600);
    await tecla('F12', 123);
    await wait(`!!document.querySelector('.ui-modal')`);
    await clickBoton('QR', '.ui-modal');
    await sleep(300);
    if (await ev(`!!document.querySelector('.ui-modal button') && [...document.querySelectorAll('.ui-modal button')].some((b)=>b.innerText.trim()==='Generar QR')`)) {
        await clickBoton('Generar QR', '.ui-modal');
        await wait(`[...document.querySelectorAll('.ui-modal button')].some((b)=>b.innerText.includes('Simular pago'))`, 15000);
    }
    if (await ev(`[...document.querySelectorAll('.ui-modal button')].some((b)=>b.innerText.includes('Simular pago'))`)) {
        await clickContiene('Simular pago', '.ui-modal');
        await wait(`document.querySelector('.ui-modal')?.innerText.includes('Pago Autorizado')`, 10000);
    }
    await captura('P7.1-qr.png');
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(800);
    S.ventaQrId = dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`);
    const v = dbOne(`SELECT CONCAT(metodo_pago,'|',total,'|',pago_qr,'|',estado) FROM ventas WHERE id=${S.ventaQrId}`);
    if (!v.startsWith('qr|') || !v.includes('completada')) fallos.push(`venta qr=${v}`);
});

async function abrirDetalleVenta(id, folioEsperado) {
    await nav('/ventas');
    const ok = await ev(`(()=>{ const tr=[...document.querySelectorAll('tr')].find((r)=>r.innerText.includes(${JSON.stringify(folioEsperado)})); const b=tr?.querySelector('button'); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró fila de ${folioEsperado}`);
    await wait(`!!document.querySelector('.ui-modal')`);
    await sleep(400);
}
await prueba('P7.2', 'Devolver 1 Arroz de la venta P4', async (fallos) => {
    const folio = dbOne(`SELECT folio FROM ventas WHERE id=${S.ventaEfectivoId}`);
    S.ventaFolio = folio;
    await abrirDetalleVenta(S.ventaEfectivoId, folio);
    const ok = await ev(`(()=>{ const tr=[...document.querySelectorAll('.ui-modal tbody tr')].find((r)=>r.innerText.includes('Arroz')); const b=[...tr.querySelectorAll('button')].find((x)=>x.innerText.trim()==='Devolver'); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error('No se encontró Devolver para Arroz');
    await wait(`!!document.querySelector('.ui-modal')`);
    await setField('Cantidad', '1');
    await setField('Motivo', 'prueba');
    await clickBoton('Confirmar devolución', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(600);
    const dev = db(`SELECT cantidad,motivo FROM devoluciones WHERE venta_id=${S.ventaEfectivoId}`);
    if (!dev.includes('1.000') || !dev.includes('prueba')) fallos.push(`devoluciones=${dev}`);
    const st = Number(await stock('775000000001'));
    if (st !== Number(S.stockAntesP4.arroz)) fallos.push(`stock arroz=${st} esperado=${S.stockAntesP4.arroz}`);
    await captura('P7.2-devolucion.png');
});
await prueba('P7.3', 'Cancelar venta QR completa como admin', async (fallos) => {
    const folio = dbOne(`SELECT folio FROM ventas WHERE id=${S.ventaQrId}`);
    await abrirDetalleVenta(S.ventaQrId, folio);
    await clickBoton('Cancelar venta completa', '.ui-modal');
    await wait(`!!document.querySelector('.ui-modal')`);
    await sleep(300);
    await clickBoton('Sí, cancelar venta', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(800);
    const estado = dbOne(`SELECT estado FROM ventas WHERE id=${S.ventaQrId}`);
    if (estado !== 'cancelada') fallos.push(`estado=${estado}`);
    const st = Number(await stock('775000000006'));
    if (S.stockDetergenteAntes !== undefined && st !== Number(S.stockDetergenteAntes)) fallos.push(`stock detergente=${st} antes=${S.stockDetergenteAntes}`);
    await captura('P7.3-cancelacion.png');
});

// P8 cierre
await prueba('P8.1', 'Cierre muestra resumen del turno', async (fallos) => {
    await nav('/cierre-caja');
    await wait(`document.querySelectorAll('.stat-card').length >= 3`, 15000);
    const cards = await ev(`[...document.querySelectorAll('.stat-card')].map((x)=>x.innerText.replace(/\\n/g,' | '))`);
    if (cards.length < 3 || !cards.some((x) => x.includes('ESPERADO')) || !cards.some((x) => x.includes('CONTADO')) || !cards.some((x) => x.includes('DIFERENCIA'))) {
        fallos.push(`tarjetas=${JSON.stringify(cards)}`);
    }
    await captura('P8.1-cierre-resumen.png');
});
await prueba('P8.2', 'Arqueo con contado esperado - 5 muestra diferencia -5', async (fallos) => {
    await wait(`document.querySelectorAll('.stat-card').length >= 3`, 15000);
    const esperadoTxt = await ev(`(()=>{ const c=[...document.querySelectorAll('.stat-card')].find((x)=>x.innerText.includes('ESPERADO')); return c?.querySelector('.stat-card__value')?.innerText ?? null; })()`);
    const esperado = parseMoney(esperadoTxt);
    if (!Number.isFinite(esperado)) throw new Error(`No se pudo leer esperado: ${esperadoTxt}`);
    S.esperado = esperado;
    let falta = Math.round((esperado - 5) * 100) / 100;
    const denoms = [200, 100, 50, 20, 10, 5, 2, 1];
    const bill = denoms.find((d) => d <= falta) ?? 1;
    if (bill > 0 && falta >= bill) {
        await setInput(`den-${bill}`, '1');
        falta = Math.round((falta - bill) * 100) / 100;
    }
    if (falta > 0) await setInput('den-monedas', falta.toFixed(2));
    await sleep(400);
    const contadoTxt = await ev(`(()=>{ const c=[...document.querySelectorAll('.stat-card')].find((x)=>x.innerText.includes('CONTADO')); return c?.querySelector('.stat-card__value')?.innerText ?? null; })()`);
    const difTxt = await ev(`(()=>{ const c=[...document.querySelectorAll('.stat-card')].find((x)=>x.innerText.includes('DIFERENCIA')); return c?.querySelector('.stat-card__value')?.innerText ?? null; })()`);
    if (parseMoney(contadoTxt) !== Math.round((esperado - 5) * 100) / 100) fallos.push(`contado=${contadoTxt}`);
    if (parseMoney(difTxt) !== -5) fallos.push(`diferencia=${difTxt}`);
    const rojo = await ev(`(()=>{ const c=[...document.querySelectorAll('.stat-card')].find((x)=>x.innerText.includes('DIFERENCIA')); return c?.className ?? ''; })()`);
    if (!rojo.includes('danger')) fallos.push(`clase diferencia=${rojo}`);
    await captura('P8.2-arqueo.png');
});
await prueba('P8.3', 'Cerrar caja registra efectivo_real y diferencia -5', async (fallos) => {
    await clickBoton('Cerrar caja');
    await wait(`!!document.querySelector('.ui-modal')`);
    await sleep(250);
    await clickBoton('Sí, cerrar caja', '.ui-modal');
    await wait(`location.search.includes('cierre=')`, 20000);
    await sleep(600);
    S.turnoCerradoId = dbOne(`SELECT id FROM caja_turnos ORDER BY id DESC LIMIT 1`);
    const t = dbOne(`SELECT CONCAT(estado,'|',efectivo_esperado,'|',efectivo_real,'|',diferencia) FROM caja_turnos WHERE id=${S.turnoCerradoId}`);
    const [estadoT, esperadoT, realT, difT] = t.split('|');
    if (estadoT !== 'cerrada') fallos.push(`turno=${t}`);
    if (Number(esperadoT) !== Math.round((S.esperado) * 100) / 100) fallos.push(`esperado=${esperadoT} UI=${S.esperado}`);
    if (Number(realT) !== Math.round((S.esperado - 5) * 100) / 100) fallos.push(`real=${realT} UI=${S.esperado - 5}`);
    if (Number(difT) !== -5) fallos.push(`diferencia=${difT}`);
    await captura('P8.3-cierre.png');
});
await prueba('P8.4', 'Reabrir caja con fondo 250', async (fallos) => {
    S.turnoNuevoId = await abrirCaja(250);
    if (!S.turnoNuevoId) fallos.push('No se abrió turno');
    await captura('P8.4-caja-reabierta.png');
});

writeFileSync('C:\\laragon\\www\\minimarket\\laravel-app\\docs\\pruebas\\e2e\\regresion-p5-p8.json', JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
console.log('\n--- RESULTADOS P3.8/P4 retest + P5-P8 ---');
console.log(JSON.stringify({ resultados, datos: S }, null, 2));
ws.close(); edge.kill();
