import { spawn, execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9364;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas';
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();
const S = {};
const resultados = [];

const edge = spawn(EDGE, ['--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${PORT}`, '--user-data-dir=C:/laragon/www/minimarket/laravel-app/docs/pruebas/perfil-resto', '--window-size=1366,900', 'about:blank'], { stdio: 'ignore' });
const json = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) { try { await json(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); } }
if (!ready) throw new Error('CDP no disponible');
const target = await json(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => { ws.onopen = r; });
let seq = 0; const pend = new Map(); const consola = []; const red = [];
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; }
    if (m.method === 'Runtime.exceptionThrown') consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
    if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
    if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) red.push(`${m.params.response.status} ${m.params.response.url}`);
    if (m.method === 'Network.loadingFailed') red.push(`FAILED ${m.params.errorText}`);
};
const send = (method, params = {}) => new Promise((res, rej) => { const id = ++seq; pend.set(id, (m) => (m.error ? rej(new Error(JSON.stringify(m.error))) : res(m.result))); ws.send(JSON.stringify({ id, method, params })); });
const ev = async (x) => { const r = await send('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 300)); return r.result?.value; };
const wait = async (x, t = 15000) => { const fin = Date.now() + t; while (Date.now() < fin) { if (await ev(x)) return true; await sleep(120); } return false; };
const ancho = (w, h = w === 390 ? 844 : w === 768 ? 1024 : 900) => send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 1, mobile: w < 768 });
const nav = async (p) => { await send('Page.navigate', { url: BASE + p }); await wait(`!!document.querySelector('h1')`); await sleep(400); };
const captura = async (n) => { const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); writeFileSync(`${OUT}/${n}.png`, Buffer.from(r.data, 'base64')); };
const tecla = async (key, vk = 0, text) => { await send('Input.dispatchKeyEvent', { type: 'keyDown', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, ...(text ? { text } : {}) }); await send('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk }); await sleep(160); };
const listBox = () => ev(`!!document.querySelector('[role="listbox"]')`);
const opciones = () => ev(`[...document.querySelectorAll('[role="option"]')].map((o)=>o.innerText)`);
async function clickBoton(texto, scope = 'body') { const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(texto)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`); if (!ok) throw new Error('boton ' + texto); await sleep(300); }
async function clickContiene(texto, scope = 'body') { const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.includes(${JSON.stringify(texto)}) && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`); if (!ok) throw new Error('boton contiene ' + texto); await sleep(300); }
const scope = (modal) => modal ? '.ui-modal' : 'body';
async function inputPh(placeholder, modal = false, accion = 'set', texto = '') {
    return ev(`(()=>{
        const cont=${modal ? "document.querySelector('.ui-modal')" : 'document'};
        const el=[...(cont?.querySelectorAll('input') ?? [])].find((i)=>i.placeholder===${JSON.stringify(placeholder)} && i.getClientRects().length);
        if(!el) return false;
        if(${JSON.stringify(accion)}==='focus'){ el.focus(); return true; }
        el.focus();
        const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set;
        s.call(el,${JSON.stringify(texto)});
        el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(texto)}}));
        return true;
    })()`);
}
async function limpiarPh(placeholder, modal = false) { return inputPh(placeholder, modal, 'set', ''); }
async function tipoPh(placeholder, texto, modal = false) { if (!(await inputPh(placeholder, modal, 'set', texto))) throw new Error('input ' + placeholder); await sleep(100); }
async function elegir(i = 0) { const ok = await ev(`(()=>{ const o=document.querySelectorAll('[role="option"]')[${i}]; if(!o) return false; o.dispatchEvent(new MouseEvent('mousedown',{bubbles:true})); return true; })()`); if (!ok) throw new Error('sin opción'); await sleep(300); }
async function chequearCierreBasico(placeholder, query, modal = false) {
    await limpiarPh(placeholder, modal);
    await inputPh(placeholder, modal, 'focus');
    await sleep(350);
    if (await listBox()) throw new Error('lista abierta al enfocar vacío');
    await tipoPh(placeholder, query, modal);
    if (!(await wait(`!!document.querySelector('[role="listbox"]')`))) throw new Error('no abrió al escribir');
    await tecla('Escape', 27);
    if (await listBox()) throw new Error('Escape no cerró');
    await tipoPh(placeholder, query, modal);
    await wait(`!!document.querySelector('[role="listbox"]')`);
    await ev(`(()=>{ const t=${modal ? "document.querySelector('.ui-modal__title')" : 'document.querySelector(\'.card\')'}; t?.dispatchEvent(new PointerEvent('pointerdown',{bubbles:true})); return true; })()`);
    await sleep(250);
    if (await listBox()) throw new Error('clic afuera no cerró');
}
async function probar(id, desc, fn) {
    const c0 = consola.length; const r0 = red.length; const fallos = [];
    try { await fn(fallos); } catch (e) { fallos.push(e.message); }
    const ok = !fallos.length;
    resultados.push({ id, desc, ok, fallos, consola: consola.slice(c0), red: red.slice(r0) });
    if (!ok) { try { await captura(`FALLA-${id.replaceAll('.', '-')}`); } catch {} }
    console.log(`${ok ? 'OK ' : 'FALLA'} ${id}${ok ? '' : ' :: ' + fallos.join(' | ')}`);
}

await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await ancho(1366);
await nav('/login');
await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
await wait(`location.pathname === '/dashboard'`, 20000);
await sleep(600);

// P4 controlado: tres productos cargados con pausa, cobro en efectivo
S.stockAntesP4Control = dbOne(`SELECT ps.stock FROM productos p JOIN producto_sucursal ps ON ps.producto_id=p.id WHERE p.codigo_barras='775000000001' AND ps.sucursal_id=1`);
await probar('P4-control', 'Cobro en efectivo con 3 productos preparados manualmente', async (f) => {
    await nav('/ventas');
    await ev(`document.getElementById('buscarProducto').focus()`);
    for (const c of ['775000000001', '775000000003', '775000000016']) {
        await ev(`(()=>{ const el=document.getElementById('buscarProducto'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,${JSON.stringify(c)}); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:${JSON.stringify(c)}})); return true; })()`);
        await tecla('Enter', 13, '\r');
        await sleep(900);
    }
    const cart = await ev(`[...document.querySelectorAll('.cart-table .prod__nombre')].map((e)=>e.innerText)`);
    if (cart.length !== 3) throw new Error(`ticket=${JSON.stringify(cart)}`);
    await tecla('F12', 123);
    await wait(`!!document.querySelector('.ui-modal')`);
    const txt = await ev(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!txt.includes('22,50')) f.push('total no 22,50');
    const ok = await ev(`(()=>{ const el=[...document.querySelectorAll('.ui-modal input')].find((i)=>i.placeholder==='0.00'); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'100'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'100'})); return true; })()`);
    if (!ok) throw new Error('sin monto recibido');
    await sleep(300);
    if (!(await ev(`document.querySelector('.ui-modal')?.innerText.includes('77,50')`))) f.push('cambio no 77,50');
    await captura('P4-control-cambio.png');
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(800);
    S.ventaP4Control = dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`);
    const v = dbOne(`SELECT CONCAT(total,'|',pago_recibido,'|',cambio,'|',estado) FROM ventas WHERE id=${S.ventaP4Control}`);
    if (!v.startsWith('22.50|100.00|77.50|completada')) f.push(`venta=${v}`);
    const st = Number(dbOne(`SELECT ps.stock FROM productos p JOIN producto_sucursal ps ON ps.producto_id=p.id WHERE p.codigo_barras='775000000001' AND ps.sucursal_id=1`));
    if (st !== Number(S.stockAntesP4Control) - 1) f.push(`stock arroz=${st}`);
    await captura('P4-control-venta.png');
});

// P9.1 POS cliente
await probar('P9.1', 'POS: cliente Maria Lopez', async (f) => {
    await nav('/pos');
    const ph = 'Buscar cliente…';
    await chequearCierreBasico(ph, 'Maria');
    await tipoPh(ph, 'Maria');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    const cliente = await ev(`document.querySelector('.pos-cliente-actual__nombre')?.innerText ?? ''`);
    if (!cliente.includes('Maria Lopez')) f.push(`cliente=${cliente}`);
    if (await listBox()) f.push('lista abierta');
    await sleep(1500);
    if (await listBox()) f.push('lista reabierta');
    await captura('P9.1-pos-cliente.png');
});

// P9.2/P9.3 Cotizaciones
await probar('P9.2', 'Cotizaciones: producto', async (f) => {
    await nav('/cotizaciones?tab=nueva');
    const ph = 'Buscar producto…';
    await chequearCierreBasico(ph, 'ar');
    await tipoPh(ph, 'ar');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    if (!(await ev(`document.body.innerText.includes('Arroz 1 kg')`))) f.push('no se agregó Arroz');
    if (await listBox()) f.push('lista abierta');
    await sleep(1500);
    if (await listBox()) f.push('lista reabierta');
    await captura('P9.2-cotizaciones-producto.png');
});
await probar('P9.3', 'Cotizaciones: cliente registrado y texto libre', async (f) => {
    const ph = 'Buscar cliente o escribe el nombre…';
    await chequearCierreBasico(ph, 'Maria');
    await tipoPh(ph, 'Maria');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    const val = await ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder==='Buscar cliente o escribe el nombre…' && i.getClientRects().length); return el?.value ?? null; })()`);
    if (!val?.includes('Maria Lopez')) f.push(`cliente=${val}`);
    await limpiarPh(ph);
    await tipoPh(ph, 'Cliente inventado');
    await sleep(500);
    const libre = await ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder==='Buscar cliente o escribe el nombre…' && i.getClientRects().length); return el?.value ?? null; })()`);
    if (libre !== 'Cliente inventado') f.push(`texto libre=${libre}`);
    await captura('P9.3-cotizaciones-cliente.png');
});

// P9.4 Compras modal
await probar('P9.4', 'Compras modal: producto y doble Escape', async (f) => {
    await nav('/compras?tab=ordenes');
    await clickBoton('Nueva orden de compra');
    await wait(`!!document.querySelector('.ui-modal')`);
    const ph = 'Buscar / escanear…';
    await chequearCierreBasico(ph, 'ar', true);
    await tipoPh(ph, 'ar', true);
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    if (!(await ev(`document.querySelector('.ui-modal')?.innerText.includes('Arroz')`))) f.push('no se agregó');
    await tipoPh(ph, 'ar', true);
    await wait(`!!document.querySelector('[role="listbox"]')`);
    await tecla('Escape', 27);
    if (await listBox()) f.push('primer Escape no cerró lista');
    if (!(await ev(`!!document.querySelector('.ui-modal')`))) f.push('primer Escape cerró modal');
    await tecla('Escape', 27);
    await sleep(200);
    if (await ev(`!!document.querySelector('.ui-modal')`)) f.push('segundo Escape no cerró modal');
    await captura('P9.4-compras-modal.png');
});

// P9.5 Ajustes
await probar('P9.5', 'Ajustes: producto al conteo', async (f) => {
    await nav('/ajustes-inventario');
    const ph = 'Buscar producto o escanear código…';
    await chequearCierreBasico(ph, 'ar');
    await tipoPh(ph, 'ar');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    if (!(await ev(`document.body.innerText.includes('Arroz 1 kg')`))) f.push('no se agregó fila');
    await captura('P9.5-ajustes.png');
});

// P9.6 Traslados
await probar('P9.6', 'Traslados: producto', async (f) => {
    await nav('/traslados');
    const ph = 'Buscar producto…';
    await chequearCierreBasico(ph, 'ar');
    await tipoPh(ph, 'ar');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    if (!(await ev(`document.body.innerText.includes('Arroz 1 kg')`))) f.push('no se agregó');
    await captura('P9.6-traslados.png');
});

// P9.7 Bajas comercial
await probar('P9.7', 'Bajas comercial: nombre queda escrito', async (f) => {
    await nav('/bajas');
    const ph = 'Buscar producto…';
    await chequearCierreBasico(ph, 'ar');
    await tipoPh(ph, 'ar');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    const val = await ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder==='Buscar producto…' && i.getClientRects().length); return el?.value ?? null; })()`);
    if (val !== 'Arroz 1 kg') f.push(`input=${val}`);
    await captura('P9.7-bajas-comercial.png');
});

// P9.8 Bajas modal
await probar('P9.8', 'Bajas modal: nombre y doble Escape', async (f) => {
    await clickBoton('+ Nueva baja');
    await wait(`!!document.querySelector('.ui-modal')`);
    const ph = 'Buscar producto…';
    await chequearCierreBasico(ph, 'ar', true);
    await tipoPh(ph, 'ar', true);
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(300);
    const val = await ev(`(()=>{ const el=document.querySelector('.ui-modal input[placeholder="Buscar producto…"]'); return el?.value ?? null; })()`);
    if (val !== 'Arroz 1 kg') f.push(`input=${val}`);
    await tipoPh(ph, 'ar', true);
    await wait(`!!document.querySelector('[role="listbox"]')`);
    await tecla('Escape', 27);
    if (await listBox()) f.push('primer Escape no cerró lista');
    if (!(await ev(`!!document.querySelector('.ui-modal')`))) f.push('primer Escape cerró modal');
    await tecla('Escape', 27);
    await sleep(200);
    if (await ev(`!!document.querySelector('.ui-modal')`)) f.push('segundo Escape no cerró modal');
    await captura('P9.8-bajas-modal.png');
});

// P9.9 Etiquetas
await probar('P9.9', 'Etiquetas: producto y vista previa', async (f) => {
    await nav('/etiquetas');
    const ph = 'Buscar producto…';
    await chequearCierreBasico(ph, 'ar');
    await tipoPh(ph, 'ar');
    await wait(`document.querySelectorAll('[role="option"]').length > 0`);
    await elegir(0);
    await sleep(500);
    const val = await ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder==='Buscar producto…' && i.getClientRects().length); return el?.value ?? null; })()`);
    if (val !== 'Arroz 1 kg') f.push(`input=${val}`);
    if (!(await ev(`document.body.innerText.includes('Arroz 1 kg')`))) f.push('sin vista previa');
    await captura('P9.9-etiquetas.png');
});

// P10.1 sucursal
await probar('P10.1', 'Cambiar a Sucursal Norte y volver', async (f) => {
    await nav('/dashboard');
    const cambiar = async (id) => ev(`(()=>{ const s=document.querySelector('select[aria-label="Sucursal activa"]'); if(!s) return false; const set=Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype,'value').set; set.call(s,${JSON.stringify(String(id))}); s.dispatchEvent(new Event('change',{bubbles:true})); return true; })()`);
    if (!(await cambiar(2))) throw new Error('sin selector de sucursal');
    await sleep(1500);
    if (!(await ev(`document.body.innerText.includes('Sucursal Norte')`))) f.push('no muestra Norte');
    await nav('/inventario');
    const norte = await ev(`fetch('/api/buscar-productos?q=775000000001').then((r)=>r.json()).then((d)=>d[0]?.existencia ?? null)`);
    if (Number(norte) !== 48) f.push(`stock Norte=${norte}`);
    await nav('/dashboard');
    await cambiar(1);
    await sleep(1200);
    if (!(await ev(`document.body.innerText.includes('Sucursal Centro')`))) f.push('no volvió a Centro');
    await captura('P10.1-sucursal-norte.png');
});

// P10.2 atajos
await probar('P10.2', 'Atajos F1/F4/F5/F9 desde Dashboard', async (f) => {
    const rutas = [];
    for (const [key, vk, esperado] of [['F1', 112, '/ventas'], ['F4', 115, '/productos'], ['F5', 116, '/inventario'], ['F9', 120, '/reportes']]) {
        await nav('/dashboard');
        await ev(`document.querySelector('h1')?.click()`);
        await tecla(key, vk);
        await sleep(1000);
        const p = await ev(`location.pathname`);
        rutas.push(`${key}:${p}`);
        if (p !== esperado) f.push(`${key} fue a ${p}`);
    }
    S.atajos = rutas;
});

// P10.3 sidebar
await probar('P10.3', 'Contraer menú y persistir tras recargar', async (f) => {
    await nav('/dashboard');
    const b = await ev(`!!document.querySelector('button[aria-label="Contraer menú"]')`);
    if (!b) throw new Error('sin botón contraer');
    await ev(`document.querySelector('button[aria-label="Contraer menú"]').click()`);
    await sleep(300);
    const save = await ev(`localStorage.getItem('mm_sidebar')`);
    if (save !== '1') f.push(`localStorage=${save}`);
    await send('Page.reload');
    await wait(`!!document.querySelector('h1')`);
    await sleep(400);
    const col = await ev(`document.querySelector('.sidebar')?.className.includes('collapsed')`);
    if (!col) f.push('no quedó contraído');
    const aria = await ev(`document.querySelector('.sidebar a[href="/ventas"]')?.getAttribute('aria-label')`);
    if (!aria) f.push('sin nombre accesible al pasar mouse');
    const exp = await ev(`!!document.querySelector('button[aria-label="Expandir menú"]')`);
    if (!exp) f.push('sin botón expandir');
    else { await ev(`document.querySelector('button[aria-label="Expandir menú"]').click()`); await sleep(300); }
    await captura('P10.3-sidebar-contraido.png');
});

// P10.4 tema claro
await probar('P10.4', 'Tema claro persiste tras recargar', async (f) => {
    await nav('/dashboard');
    const oscuro = await ev(`document.documentElement.classList.contains('light')`);
    if (!oscuro) {
        await ev(`(()=>{ const b=[...document.querySelectorAll('.topbar button')].find((x)=>x.getAttribute('aria-label')?.includes('modo claro')); b?.click(); return true; })()`);
        await sleep(400);
    }
    if (!(await ev(`document.documentElement.classList.contains('light')`))) f.push('no quedó claro');
    await send('Page.reload');
    await wait(`!!document.querySelector('h1')`);
    await sleep(300);
    if (!(await ev(`document.documentElement.classList.contains('light')`))) f.push('no persistió claro');
    for (const [nombre, ruta] of [['dashboard', '/dashboard'], ['ventas', '/ventas'], ['productos', '/productos'], ['configuracion', '/configuracion']]) {
        await nav(ruta);
        await sleep(300);
        await captura(`P10.4-${nombre}-claro.png`);
        const card = await ev(`(()=>{ const c=document.querySelector('.card'); return c?getComputedStyle(c).backgroundColor:null; })()`);
        if (card && card !== 'rgb(255, 255, 255)') f.push(`${nombre} card=${card}`);
    }
});

// P10.5 Reportes tema/tooltip
await probar('P10.5', 'Gráficos cambian de tema y tooltip legible', async (f) => {
    await nav('/reportes');
    await wait(`document.querySelectorAll('canvas').length > 0`);
    await sleep(500);
    const hash1 = await ev(`(()=>{ const c=document.querySelector('canvas'); return c ? c.toDataURL().slice(-80) : null; })()`);
    await captura('P10.5-reportes-claro.png');
    const box = await ev(`(()=>{ const c=document.querySelector('canvas'); const r=c?.getBoundingClientRect(); return r ? {x:r.x+r.width/2,y:r.y+r.height/2} : null; })()`);
    if (box) { await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y }); await sleep(400); await captura('P10.5-tooltip-claro.png'); }
    await ev(`(()=>{ const b=[...document.querySelectorAll('.topbar button')].find((x)=>x.getAttribute('aria-label')?.includes('modo oscuro')); b?.click(); return true; })()`);
    await sleep(800);
    const hash2 = await ev(`(()=>{ const c=document.querySelector('canvas'); return c ? c.toDataURL().slice(-80) : null; })()`);
    if (hash1 === hash2) f.push('canvas no cambió con el tema');
    if (box) { await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y }); await sleep(400); }
    await captura('P10.5-tooltip-oscuro.png');
});

// P10.6 todas las páginas
await probar('P10.6', 'Recorrer todas las páginas sin errores de consola/HTTP', async (f) => {
    const paginas = ['/dashboard', '/ventas', '/pos', '/cierre-caja', '/productos', '/inventario', '/inventario/historial', '/ajustes-inventario', '/clientes', '/creditos', '/gastos', '/cotizaciones', '/facturas', '/compras', '/traslados', '/bajas', '/etiquetas', '/reportes', '/configuracion', '/sucursales', '/cola-offline'];
    const c0 = consola.length; const r0 = red.length;
    for (const p of paginas) {
        await nav(p);
        await sleep(250);
    }
    const errores = consola.slice(c0);
    const http = red.slice(r0);
    if (errores.length) f.push(`consola: ${errores.slice(0, 3).join(' | ')}`);
    if (http.length) f.push(`http: ${http.slice(0, 3).join(' | ')}`);
    S.paginasRevisadas = paginas.length;
});

// P11.1 drawer 390
await probar('P11.1', 'Drawer móvil abre y cierra con Escape/X/fondo', async (f) => {
    await ancho(390);
    await nav('/dashboard');
    const abrir = () => ev(`(()=>{ const b=[...document.querySelectorAll('button')].find((x)=>x.getAttribute('aria-label')?.includes('Abrir menú')); b?.click(); return !!b; })()`);
    const abierto = () => ev(`!!document.querySelector('.sidebar--open')`);
    const cerrado = () => ev(`!document.querySelector('.sidebar--open')`);
    if (!(await abrir())) throw new Error('sin hamburguesa');
    await sleep(400);
    if (!(await abierto())) f.push('no abrió');
    if (!(await ev(`!!document.querySelector('.drawer-sucursal select')`))) f.push('sin selector sucursal');
    await tecla('Escape', 27); await sleep(300);
    if (!(await cerrado())) f.push('Escape no cerró');
    await abrir(); await sleep(300);
    await ev(`document.querySelector('.brand-close')?.click()`); await sleep(300);
    if (!(await cerrado())) f.push('X no cerró');
    await abrir(); await sleep(300);
    await ev(`document.querySelector('.sidebar-backdrop')?.click()`); await sleep(300);
    if (!(await cerrado())) f.push('fondo no cerró');
    await tecla('Tab', 9);
    if (await ev(`!!document.activeElement?.closest('.sidebar')`)) f.push('Tab entró al sidebar cerrado');
    await captura('P11.1-drawer-390.png');
});

// P11.2 responsive
await probar('P11.2', 'Sin scroll horizontal en 390 y 768', async (f) => {
    for (const w of [390, 768]) {
        await ancho(w);
        for (const [nombre, ruta] of [['ventas', '/ventas'], ['pos', '/pos'], ['productos', '/productos'], ['inventario', '/inventario'], ['reportes', '/reportes'], ['cierre', '/cierre-caja']]) {
            await nav(ruta);
            const info = await ev(`({ sw: document.documentElement.scrollWidth, iw: innerWidth })`);
            if (info.sw > info.iw + 1) f.push(`${nombre}@${w}: ${info.sw}>${info.iw}`);
            await captura(`P11.2-${nombre}-${w}.png`);
        }
    }
});

// P11.3 búsqueda móvil
await probar('P11.3', 'Ventas 390: tocar fuera cierra lista', async (f) => {
    await ancho(390);
    await nav('/ventas');
    await ev(`(()=>{ const el=document.getElementById('buscarProducto'); el.focus(); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'a'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'a'})); return true; })()`);
    await wait(`!!document.querySelector('[role="listbox"]')`);
    await ev(`document.body.dispatchEvent(new PointerEvent('pointerdown',{bubbles:true}))`);
    await sleep(250);
    if (await listBox()) f.push('no cerró al tocar fuera');
    await captura('P11.3-ventas-390.png');
});

// P12 pantalla cliente
await probar('P12.1', 'Pantalla del cliente con producto y total', async (f) => {
    await ancho(1366);
    await nav('/pos');
    await clickBoton('Pantalla cliente');
    await sleep(800);
    let pantalla = null;
    for (let i = 0; i < 20; i++) {
        const targets = await json(`http://127.0.0.1:${PORT}/json/list`);
        pantalla = targets.find((t) => t.url.includes('/pantalla-cliente/'));
        if (pantalla) break;
        await sleep(250);
    }
    if (!pantalla) throw new Error('No se abrió la pantalla');
    const sws = new WebSocket(pantalla.webSocketDebuggerUrl);
    await new Promise((r) => { sws.onopen = r; });
    let sseq = 0; const spend = new Map();
    sws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.id && spend.has(m.id)) { spend.get(m.id)(m); spend.delete(m.id); } };
    const ssend = (method, params = {}) => new Promise((res, rej) => { const id = ++sseq; spend.set(id, (m) => (m.error ? rej(new Error(JSON.stringify(m.error))) : res(m.result))); sws.send(JSON.stringify({ id, method, params })); });
    const sev = async (x) => { const r = await ssend('Runtime.evaluate', { expression: x, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error('screen eval'); return r.result?.value; };
    await ssend('Page.enable'); await ssend('Runtime.enable');
    await ssend('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
    await ssend('Page.reload');
    await sleep(1200);
    // agregar producto en POS
    await ev(`(()=>{ const el=[...document.querySelectorAll('input')].find((i)=>i.placeholder?.includes('Buscar producto por nombre o código')); const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(el,'Arroz'); el.dispatchEvent(new InputEvent('input',{bubbles:true,data:'Arroz'})); return true; })()`);
    await wait(`[...document.querySelectorAll('.prod-card')].some((b)=>b.innerText.includes('Arroz'))`);
    await ev(`(()=>{ const b=[...document.querySelectorAll('.prod-card')].find((x)=>x.innerText.includes('Arroz')); b?.click(); return true; })()`);
    await sleep(2500);
    const info = await sev(`(()=>({ texto: document.body.innerText, controles: document.querySelectorAll('button,a,input,select,textarea').length, dark: getComputedStyle(document.body).backgroundColor, totalSize: parseFloat(getComputedStyle(document.querySelector('.total__amount')).fontSize) }))()`);
    if (!info.texto.includes('Detalle de su compra')) f.push('sin detalle');
    if (!info.texto.includes('Arroz 1 kg')) f.push('sin producto');
    if (info.controles !== 0) f.push(`controles=${info.controles}`);
    if (info.totalSize < 64) f.push(`totalSize=${info.totalSize}`);
    const shot = await ssend('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    writeFileSync(`${OUT}/P12.1-pantalla-cliente.png`, Buffer.from(shot.data, 'base64'));
    ws.close(); sws.close();
});

console.log('\n--- RESULTADOS P4-control + P9-P12 ---');
console.log(JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/ultima-ejecucion-3.json', JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
edge.kill();
