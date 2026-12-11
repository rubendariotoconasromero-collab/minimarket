import { spawn, execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9369;
const BASE = 'http://127.0.0.1:8002';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas/carga-inicial';
const CSV = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/carga-inicial-import.csv';

const env = Object.fromEntries(
    readFileSync('.env.prueba-produccion', 'utf8')
        .split(/\r?\n/)
        .filter((line) => /^[A-Z0-9_]+=/.test(line))
        .map((line) => {
            const i = line.indexOf('=');
            let value = line.slice(i + 1);
            if (value.startsWith('"') && value.endsWith('"')) value = value.slice(1, -1);
            return [line.slice(0, i), value];
        })
);
const DBNAME = env.DB_DATABASE;
if (!DBNAME?.startsWith('minimarket_prueba_')) throw new Error('DB de prueba inesperada: ' + DBNAME);

const S = {};
const resultados = [];
const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', DBNAME, '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();
const moneyNum = (t) => Number(String(t ?? '').replace(/[^\d,-]/g, '').replace(/\./g, '').replace(',', '.'));

mkdirSync(OUT, { recursive: true });
writeFileSync(CSV, 'codigo_barras,descripcion,precio_costo,precio_venta,precio_mayoreo,stock_inicial\n900000000101,Producto Importado 1,3,6,5,2\n900000000102,Producto Importado 2,4,8,7,2\n900000000103,Producto Importado 3,5,10,9,2\n', 'utf8');

const edge = spawn(EDGE, [
    '--headless=new', '--no-sandbox', '--disable-gpu', '--disable-popup-blocking',
    `--remote-debugging-port=${PORT}`, `--user-data-dir=${OUT}/../../perfil-carga-inicial-${Date.now()}`,
    '--window-size=1366,900', 'about:blank',
], { stdio: 'ignore' });

const jsonHttp = async (url, method = 'GET') => (await fetch(url, { method })).json();
let ready = false;
for (let i = 0; i < 50; i++) {
    try { await jsonHttp(`http://127.0.0.1:${PORT}/json/version`); ready = true; break; } catch { await sleep(200); }
}
if (!ready) throw new Error('CDP no disponible');
const target = await jsonHttp(`http://127.0.0.1:${PORT}/json/new?about:blank`, 'PUT');
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });

let seq = 0;
const pend = new Map();
const consola = [];
const red = [];
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++seq;
    pend.set(id, (m) => (m.error ? reject(new Error(JSON.stringify(m.error))) : resolve(m.result)));
    ws.send(JSON.stringify({ id, method, params }));
});
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; }
    if (m.method === 'Runtime.exceptionThrown') consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
    if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') {
        consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
    }
    if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) red.push(`${m.params.response.status} ${m.params.response.url}`);
};
const ev = async (script) => {
    const r = await send('Runtime.evaluate', { expression: script, returnByValue: true, awaitPromise: true });
    if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 400));
    return r.result?.value;
};
const wait = async (expr, timeout = 15000) => {
    const end = Date.now() + timeout;
    while (Date.now() < end) {
        if (await ev(expr)) return true;
        await sleep(120);
    }
    return false;
};
const nav = async (path) => {
    await send('Page.navigate', { url: BASE + path });
    await wait(`!!document.querySelector('h1')`);
    await sleep(400);
};
const captura = async (name) => {
    const r = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    writeFileSync(`${OUT}/${name}.png`, Buffer.from(r.data, 'base64'));
};
const clickBoton = async (texto, scope = 'body') => {
    const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(texto)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró botón: ${texto}`);
    await sleep(300);
};
const setValue = async (selector, valor) => {
    const ok = await ev(`(()=>{ const el=document.querySelector(${JSON.stringify(selector)}); if(!el) return false; el.focus(); const proto=el.tagName==='SELECT'?window.HTMLSelectElement.prototype:window.HTMLInputElement.prototype; const s=Object.getOwnPropertyDescriptor(proto,'value').set; s.call(el,${JSON.stringify(String(valor))}); el.dispatchEvent(new Event(el.tagName==='SELECT'?'change':'input',{bubbles:true})); return true; })()`);
    if (!ok) throw new Error(`No existe ${selector}`);
    await sleep(120);
};
const campo = async (label) => {
    const id = await ev(`(()=>{ const l=[...document.querySelectorAll('label')].find((x)=>x.textContent.trim().toLowerCase().startsWith(${JSON.stringify(label.toLowerCase())})); return l?.getAttribute('for') ?? null; })()`);
    if (!id) throw new Error(`No se encontró campo: ${label}`);
    return `#${id}`;
};
const setField = async (label, valor) => setValue(await campo(label), valor);
const subirArchivo = async (selector, ruta) => {
    const doc = await send('DOM.getDocument', { depth: -1 });
    const q = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector });
    if (!q.nodeId) throw new Error(`Sin input de archivo: ${selector}`);
    await send('DOM.setFileInputFiles', { files: [ruta.replaceAll('/', '\\')], nodeId: q.nodeId });
    await ev(`document.querySelector(${JSON.stringify(selector)}).dispatchEvent(new Event('change',{bubbles:true}))`);
    await sleep(300);
};
const login = async () => {
    await nav('/login');
    await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),${JSON.stringify(env.ADMIN_USUARIO)}); set(document.getElementById('contrasena'),${JSON.stringify(env.ADMIN_PASSWORD)}); document.querySelector('form').requestSubmit(); return true; })()`);
    if (!(await wait(`location.pathname === '/dashboard'`, 20000))) throw new Error('Login de producción falló');
    await sleep(600);
};
async function probar(id, descripcion, fn) {
    const fallos = [];
    try { await fn(fallos); } catch (e) { fallos.push(e.message); }
    resultados.push({ id, descripcion, ok: !fallos.length, fallos });
    if (fallos.length) { try { await captura(`FALLA-${id}`); } catch {} }
    console.log(`${fallos.length ? 'FALLA' : 'OK '} ${id}${fallos.length ? ' :: ' + fallos.join(' | ') : ''}`);
}

await send('Page.enable');
await send('Runtime.enable');
await send('Network.enable');
await send('DOM.enable');
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });

await probar('Paso5-login', 'Login de producción sin credenciales demo y con nombre del negocio', async (fallos) => {
    await nav('/login');
    const texto = await ev(`document.body.innerText`);
    if (texto.includes('demo/demo') || texto.includes('admin/admin')) fallos.push('muestra credenciales demo');
    if (!texto.includes(env.NEGOCIO_NOMBRE)) fallos.push('no muestra el nombre del negocio');
    if (!(await ev(`document.title.includes(${JSON.stringify(env.NEGOCIO_NOMBRE)})`))) fallos.push(`title=${await ev('document.title')}`);
    await captura('Paso5-login.png');
    await login();
});

await probar('Paso5-dashboard', 'Dashboard vacío y menú con nombre del negocio', async (fallos) => {
    const texto = await ev(`document.body.innerText`);
    if (!texto.includes(env.NEGOCIO_NOMBRE)) fallos.push('menú sin nombre del negocio');
    if (!(await ev(`document.title.includes(${JSON.stringify(env.NEGOCIO_NOMBRE)})`))) fallos.push(`title=${await ev('document.title')}`);
    if (Number(dbOne('SELECT COUNT(*) FROM productos')) !== 0) fallos.push('hay productos iniciales');
    if (Number(dbOne('SELECT COUNT(*) FROM ventas')) !== 0) fallos.push('hay ventas iniciales');
    await captura('Paso5-dashboard.png');
});

await probar('Paso5-qr', 'QR deshabilitado y sin simulación en el cobro', async (fallos) => {
    await nav('/configuracion?tab=pagos_qr');
    const habilitado = await ev(`(()=>{ const i=document.querySelector('input[aria-label="Habilitar pagos QR"]'); return i ? i.checked : null; })()`);
    if (habilitado !== false) fallos.push(`QR habilitado=${habilitado}`);
    await captura('Paso5-qr-config.png');
});

await probar('Paso5-producto', 'Crear producto desde Productos', async (fallos) => {
    await nav('/productos');
    await clickBoton('Nuevo');
    await wait(`!!document.querySelector('.ui-modal')`);
    await setField('Descripción *', 'Producto Carga Inicial');
    await setField('Código de barras', '900000000001');
    await setField('Costo (Bs)', '5');
    await setField('Precio venta (Bs)', '10');
    await setField('Existencia actual (solo al crear)', '5');
    await clickBoton('Guardar producto', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(600);
    S.productoId = Number(dbOne(`SELECT id FROM productos WHERE codigo_barras='900000000001'`));
    if (!S.productoId) fallos.push('producto no creado');
    await captura('Paso5-producto.png');
});

await probar('Paso5-caja-venta', 'Abrir caja, vender en efectivo y verificar QR sin simulación', async (fallos) => {
    await nav('/cierre-caja');
    if (await ev(`document.body.innerText.includes('No hay caja abierta')`)) {
        await setValue('input[aria-label="Fondo inicial"]', '0');
        await clickBoton('Abrir caja');
        await wait(`!document.body.innerText.includes('No hay caja abierta')`, 10000);
    }
    S.turnoId = Number(dbOne(`SELECT id FROM caja_turnos WHERE estado='abierta' ORDER BY id DESC LIMIT 1`));
    if (!S.turnoId) fallos.push('no se abrió caja');
    await captura('Paso5-caja.png');

    await nav('/ventas');
    await ev(`document.getElementById('buscarProducto').focus()`);
    await send('Input.insertText', { text: '900000000001' });
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, nativeVirtualKeyCode: 13, text: '\r' });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13, nativeVirtualKeyCode: 13 });
    await wait(`[...document.querySelectorAll('.cart-table .prod__nombre')].some((x)=>x.innerText.includes('Producto Carga Inicial'))`, 8000);
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'F12', code: 'F12', windowsVirtualKeyCode: 123, nativeVirtualKeyCode: 123 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'F12', code: 'F12', windowsVirtualKeyCode: 123, nativeVirtualKeyCode: 123 });
    await wait(`!!document.querySelector('.ui-modal')`, 8000);
    const modal = await ev(`document.querySelector('.ui-modal')?.innerText ?? ''`);
    if (!modal.includes('10,00')) fallos.push('total no 10,00');
    if (modal.includes('Simular pago')) fallos.push('aparece botón Simular pago');
    await setField('Monto recibido (Bs)', '10');
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(700);
    S.ventaId = Number(dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`));
    const venta = dbOne(`SELECT CONCAT(total,'|',pago_recibido,'|',cambio,'|',estado) FROM ventas WHERE id=${S.ventaId}`);
    if (!venta.startsWith('10.00|10.00|0.00|completada')) fallos.push(`venta=${venta}`);
    await captura('Paso5-venta.png');
});

await probar('Paso5-cierre', 'Cerrar caja con arqueo', async (fallos) => {
    await nav('/cierre-caja');
    const esperadoTxt = await ev(`(()=>{ const c=[...document.querySelectorAll('.stat-card')].find((x)=>x.innerText.includes('ESPERADO')); return c?.querySelector('.stat-card__value')?.innerText ?? null; })()`);
    const esperado = moneyNum(esperadoTxt);
    if (!Number.isFinite(esperado)) throw new Error(`No se pudo leer el esperado: ${esperadoTxt}`);
    await setField('Efectivo real (contado)', esperado.toFixed(2));
    await sleep(300);
    await clickBoton('Cerrar caja');
    await wait(`!!document.querySelector('.ui-modal')`);
    await clickBoton('Sí, cerrar caja', '.ui-modal');
    await wait(`location.search.includes('cierre=')`, 20000);
    await sleep(700);
    const turno = dbOne(`SELECT CONCAT(estado,'|',efectivo_real,'|',diferencia) FROM caja_turnos WHERE id=${S.turnoId}`);
    if (!turno.startsWith('cerrada|' + esperado.toFixed(2) + '|0.00')) fallos.push(`turno=${turno} esperado=${esperado}`);
    await captura('Paso5-cierre.png');
});

await probar('Paso5-importar', 'Importar 3 productos desde CSV', async (fallos) => {
    await nav('/productos');
    await clickBoton('Importar');
    await wait(`!!document.querySelector('.ui-modal')`);
    await subirArchivo('.ui-modal input[type=file]', CSV);
    await clickBoton('Importar', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 15000);
    await sleep(700);
    const importados = Number(dbOne(`SELECT COUNT(*) FROM productos WHERE codigo_barras LIKE '90000000010%'`));
    if (importados !== 3) fallos.push(`importados=${importados}`);
    if (Number(dbOne('SELECT COUNT(*) FROM productos')) !== 4) fallos.push('el total de productos no es 4');
    await captura('Paso5-importar.png');
});

console.log('\n--- RESULTADOS CARGA INICIAL PRODUCCION ---');
console.log(JSON.stringify({ resultados, datos: S }, null, 2));
writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/carga-inicial-produccion.json', JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
ws.close();
edge.kill();
