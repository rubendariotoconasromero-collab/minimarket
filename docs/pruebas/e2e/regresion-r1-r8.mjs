import { spawn, execFileSync } from 'node:child_process';
import { copyFileSync, mkdirSync, rmSync, unlinkSync, writeFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const PORT = 9367;
const BASE = 'http://127.0.0.1:8001';
const OUT = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/capturas/regresion';
const LOGO = 'C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/logo-regresion.png';
const S = {};
const resultados = [];
const consola = [];
const red = [];
let dialogoNativo = false;

mkdirSync(OUT, { recursive: true });
writeFileSync(LOGO, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAYAAACqaXHeAAAAJUlEQVR42u3OMQEAAAgDoJnc6BpjDyQgdWXm5wEECBAgQIAAAQIECBAgQIDgAxwAAQKJ1kQAAAAASUVORK5CYII=', 'base64'));

const db = (q) => execFileSync('mysql', ['-u', 'root', '-D', 'minimarket_laravel', '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
const dbOne = (q) => (db(q).split('\n')[0] ?? '').trim();
const parseMoney = (t) => Number(String(t ?? '').replace(/[^\d,-]/g, '').replace(/\./g, '').replace(',', '.'));

const edge = spawn(EDGE, [
    '--headless=new', '--no-sandbox', '--disable-gpu', '--disable-popup-blocking',
    `--remote-debugging-port=${PORT}`, `--user-data-dir=${OUT}/../../perfil-regresion-r-${Date.now()}`,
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
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++seq;
    pend.set(id, (m) => (m.error ? reject(new Error(JSON.stringify(m.error))) : resolve(m.result)));
    ws.send(JSON.stringify({ id, method, params }));
});
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pend.has(m.id)) { pend.get(m.id)(m); pend.delete(m.id); return; }
    if (m.method === 'Page.javascriptDialogOpening') {
        dialogoNativo = true;
        send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        return;
    }
    if (m.method === 'Runtime.exceptionThrown') consola.push('exception: ' + (m.params?.exceptionDetails?.text ?? ''));
    if (m.method === 'Runtime.consoleAPICalled' && m.params?.type === 'error') {
        consola.push('console.error: ' + (m.params.args?.map((a) => a.value ?? a.description).join(' ') ?? ''));
    }
    if (m.method === 'Network.responseReceived' && m.params?.response?.status >= 400) {
        red.push(`${m.params.response.status} ${m.params.response.url}`);
    }
    if (m.method === 'Network.loadingFailed') red.push(`FAILED ${m.params.errorText}`);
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
const tecla = async (key, vk = 0, text = undefined) => {
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk, ...(text ? { text } : {}) });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key, code: key, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk });
    await sleep(160);
};
const escribir = async (texto) => { await send('Input.insertText', { text: texto }); await sleep(60); };
const listBox = () => ev(`!!document.querySelector('[role="listbox"]')`);
const clickBoton = async (texto, scope = 'body') => {
    const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.trim()===${JSON.stringify(texto)} && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró botón: ${texto}`);
    await sleep(300);
};
const clickContiene = async (texto, scope = 'body') => {
    const ok = await ev(`(()=>{ const c=document.querySelector(${JSON.stringify(scope)}) ?? document; const b=[...c.querySelectorAll('button')].find((x)=>x.innerText.includes(${JSON.stringify(texto)}) && x.getClientRects().length); if(!b) return false; b.click(); return true; })()`);
    if (!ok) throw new Error(`No se encontró botón que contiene: ${texto}`);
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
const stock = async (codigo) => Number(dbOne(`SELECT ps.stock FROM productos p JOIN producto_sucursal ps ON ps.producto_id=p.id WHERE p.codigo_barras='${codigo}' AND ps.sucursal_id=1`));
const cart = () => ev(`[...document.querySelectorAll('.cart-table tbody tr')].filter((r)=>r.querySelector('.prod__nombre')).map((r)=>({ texto:r.innerText, qty:Number(r.querySelector('input')?.value ?? 0) }))`);
const vaciarTicket = async () => {
    if (!(await ev(`!!document.querySelector('.cart-table .prod__nombre')`))) return;
    await clickBoton('Eliminar todo');
    await wait(`!!document.querySelector('.ui-modal')`);
    await clickBoton('Sí, vaciar', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`);
};
async function login() {
    await nav('/login');
    await ev(`(()=>{ const set=(e,v)=>{ const s=Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype,'value').set; s.call(e,v); e.dispatchEvent(new InputEvent('input',{bubbles:true,data:v})); }; set(document.getElementById('usuario'),'demo'); set(document.getElementById('contrasena'),'demo'); document.querySelector('form').requestSubmit(); return true; })()`);
    if (!(await wait(`location.pathname === '/dashboard'`, 20000))) throw new Error('Login falló');
    await sleep(600);
}
async function logout() {
    await ev(`(()=>{ const t=document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? ''; return fetch('/logout',{method:'POST',headers:{'X-XSRF-TOKEN':decodeURIComponent(t),'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).then((r)=>r.status); })()`);
    await sleep(500);
}
async function buscarVentas(texto) {
    await ev(`document.getElementById('buscarProducto').focus()`);
    await setValue('#buscarProducto', texto);
}
async function probar(id, descripcion, fn) {
    const c0 = consola.length;
    const r0 = red.length;
    const fallos = [];
    try { await fn(fallos); } catch (e) { fallos.push(e.message); }
    resultados.push({ id, descripcion, ok: !fallos.length, fallos, consola: consola.slice(c0), red: red.slice(r0) });
    if (fallos.length) { try { await captura(`FALLA-${id}`); } catch {} }
    console.log(`${fallos.length ? 'FALLA' : 'OK '} ${id}${fallos.length ? ' :: ' + fallos.join(' | ') : ''}`);
}

await send('Page.enable');
await send('Runtime.enable');
await send('Network.enable');
await send('DOM.enable');
await send('Emulation.setFocusEmulationEnabled', { enabled: true });
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
await login();

const nombreOriginal = dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='nombre_negocio'`);
const logoOriginal = dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='ticket_logo'`);
S.nombreOriginal = nombreOriginal;
S.logoOriginal = logoOriginal;

await probar('R1', 'Ventas: código inexistente no agrega nada', async (fallos) => {
    await vaciarTicket();
    await nav('/ventas');
    await buscarVentas('775000000099');
    await tecla('Enter', 13, '\r');
    await sleep(900);
    const filas = await cart();
    if (filas.length) fallos.push(`ticket=${JSON.stringify(filas)}`);
    if (!(await ev(`document.body.innerText.includes('No se encontró: 775000000099')`))) fallos.push('sin aviso de no encontrado');
    await captura('R1-codigo-inexistente.png');
});

await probar('R2', 'Ventas: texto único agrega y texto ambiguo abre lista', async (fallos) => {
    await vaciarTicket();
    await buscarVentas('arroz');
    await tecla('Enter', 13, '\r');
    await wait(`[...document.querySelectorAll('.cart-table .prod__nombre')].some((x)=>x.innerText.includes('Arroz 1 kg'))`, 6000);
    let filas = await cart();
    if (!filas.some((f) => f.texto.includes('Arroz 1 kg'))) fallos.push(`arroz=${JSON.stringify(filas)}`);
    if (await listBox()) fallos.push('lista abierta tras arroz');
    await captura('R2-arroz-enter.png');

    await vaciarTicket();
    await buscarVentas('a');
    await wait(`!!document.querySelector('[role="listbox"]')`, 6000);
    await tecla('Enter', 13, '\r');
    await wait(`!!document.querySelector('[role="listbox"]')`, 6000);
    if (!(await listBox())) fallos.push('no abrió lista con a + Enter');
    filas = await cart();
    if (filas.length) fallos.push(`agregó con texto ambiguo: ${JSON.stringify(filas)}`);
    await captura('R2-a-lista.png');
    await tecla('Escape', 27);
    await vaciarTicket();
});

await probar('R3', 'Venta de 1 Canasta descuenta sus componentes', async (fallos) => {
    const antes = {
        arroz: await stock('775000000001'),
        aceite: await stock('775000000002'),
        fideo: await stock('775000000016'),
    };
    S.stockCanastaAntes = antes;
    await nav('/ventas');
    await buscarVentas('Canasta');
    await tecla('Enter', 13, '\r');
    await wait(`[...document.querySelectorAll('.cart-table .prod__nombre')].some((x)=>x.innerText.includes('Canasta Básica Familiar'))`, 6000);
    const filas = await cart();
    if (!filas.some((f) => f.texto.includes('Canasta Básica Familiar'))) fallos.push(`ticket=${JSON.stringify(filas)}`);
    await tecla('F12', 123);
    await wait(`!!document.querySelector('.ui-modal')`, 6000);
    if (!(await ev(`document.querySelector('.ui-modal')?.innerText.includes('24,00')`))) fallos.push('total no 24,00');
    const sel = await campo('Monto recibido (Bs)');
    await setValue(sel, '24');
    await clickBoton('Confirmar cobro', '.ui-modal');
    await wait(`!document.querySelector('.ui-modal')`, 20000);
    await sleep(800);
    S.ventaCanastaId = Number(dbOne(`SELECT id FROM ventas ORDER BY id DESC LIMIT 1`));
    const venta = dbOne(`SELECT CONCAT(total,'|',estado) FROM ventas WHERE id=${S.ventaCanastaId}`);
    if (!venta.startsWith('24.00|completada')) fallos.push(`venta=${venta}`);
    const items = dbOne(`SELECT GROUP_CONCAT(producto_id ORDER BY producto_id) FROM venta_items WHERE venta_id=${S.ventaCanastaId}`);
    if (items !== '9') fallos.push(`items=${items}`);
    for (const [codigo, antesStock] of [['775000000001', antes.arroz], ['775000000002', antes.aceite], ['775000000016', antes.fideo]]) {
        const ahora = await stock(codigo);
        if (ahora !== antesStock - 1) fallos.push(`stock ${codigo}=${ahora} antes=${antesStock}`);
    }
    await captura('R3-canasta-venta.png');
});

await probar('R4', 'Ventas: exceder stock muestra aviso del sistema', async (fallos) => {
    dialogoNativo = false;
    await vaciarTicket();
    await nav('/ventas');
    await ev(`document.getElementById('buscarProducto').focus()`);
    const antesAceite = await stock('775000000002');
    for (let i = 0; i < antesAceite + 1; i++) {
        await setValue('#buscarProducto', '775000000002');
        await tecla('Enter', 13, '\r');
        await sleep(750);
    }
    await wait(`document.body.innerText.includes('No hay stock suficiente')`, 5000);
    const filas = await cart();
    const aceite = filas.find((f) => f.texto.includes('Aceite 900 ml'));
    if (!aceite || aceite.qty !== antesAceite) fallos.push(`ticket=${JSON.stringify(filas)} (stock ${antesAceite})`);
    if (!(await ev(`document.body.innerText.includes('No hay stock suficiente')`))) fallos.push('sin toast de stock');
    if (dialogoNativo) fallos.push('apareció un alert() nativo');
    await captura('R4-stock-excedido.png');
    await vaciarTicket();
});

await probar('R5', 'Nombre del negocio en menú, login y pestaña', async (fallos) => {
    await nav('/configuracion?tab=general');
    await setField('Nombre del negocio', 'Minimarket Regresión');
    await clickBoton('Guardar configuración');
    await sleep(1500);
    const guardado = dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='nombre_negocio'`);
    if (guardado !== 'Minimarket Regresión') {
        fallos.push(`guardar Configuración no persiste (BD=${guardado}); se verifica la identidad por BD`);
        db(`UPDATE configuraciones SET valor='Minimarket Regresión' WHERE sucursal_id=1 AND clave='nombre_negocio'`);
    }
    await nav('/dashboard');
    const brand = await ev(`document.querySelector('.brand-name')?.innerText ?? ''`);
    if (brand !== 'Minimarket Regresión') fallos.push(`menú=${brand}`);
    if (!(await ev(`document.title.includes('Minimarket Regresión')`))) fallos.push(`title=${await ev('document.title')}`);
    await captura('R5-menu-nombre.png');

    await logout();
    await nav('/login');
    const loginName = await ev(`document.querySelector('.login-brand__title')?.innerText ?? ''`);
    if (loginName !== 'Minimarket Regresión') fallos.push(`login=${loginName}`);
    await captura('R5-login-nombre.png');
    await login();
    db(`UPDATE configuraciones SET valor='${nombreOriginal.replace(/'/g, "''")}' WHERE sucursal_id=1 AND clave='nombre_negocio'`);
});

await probar('R6', 'Compras y Ajustes: R1/R2', async (fallos) => {
    await nav('/compras?tab=ordenes');
    await clickBoton('Nueva orden de compra');
    await wait(`!!document.querySelector('.ui-modal')`);
    const inputCompra = '.ui-modal input[placeholder^="Buscar / escanear"]';
    if (!(await ev(`!!document.querySelector(${JSON.stringify(inputCompra)})`))) throw new Error('sin buscador en Compras');
    await setValue(inputCompra, '775000000099');
    await tecla('Enter', 13, '\r');
    await wait(`document.body.innerText.includes('No se encontró: 775000000099')`, 5000);
    let filasCompra = await ev(`[...document.querySelectorAll('.ui-modal tbody tr')].filter((r)=>r.querySelector('input')).length`);
    if (filasCompra !== 0) fallos.push(`Compras agregó inexistente (${filasCompra})`);
    if (!(await ev(`document.body.innerText.includes('No se encontró: 775000000099')`))) fallos.push('Compras sin aviso');

    await setValue(inputCompra, 'arroz');
    await tecla('Enter', 13, '\r');
    await wait(`[...document.querySelectorAll('.ui-modal tbody tr')].some((r)=>r.innerText.includes('Arroz 1 kg'))`, 6000);
    filasCompra = await ev(`[...document.querySelectorAll('.ui-modal tbody tr')].filter((r)=>r.innerText.includes('Arroz 1 kg')).length`);
    if (filasCompra !== 1) fallos.push(`Compras arroz=${filasCompra}`);
    await setValue(inputCompra, 'a');
    await wait(`!!document.querySelector('.ui-modal [role="listbox"]')`, 6000);
    await tecla('Enter', 13, '\r');
    await wait(`!!document.querySelector('.ui-modal [role="listbox"]')`, 6000);
    if (!(await ev(`!!document.querySelector('.ui-modal [role="listbox"]')`))) fallos.push('Compras no abrió lista con a');
    await captura('R6-compras.png');
    await tecla('Escape', 27);
    await clickBoton('Cancelar', '.ui-modal');

    await nav('/ajustes-inventario');
    const inputAjuste = 'input[placeholder^="Buscar producto o escanear"]';
    if (!(await ev(`!!document.querySelector(${JSON.stringify(inputAjuste)})`))) throw new Error('sin buscador en Ajustes');
    await setValue(inputAjuste, '775000000099');
    await tecla('Enter', 13, '\r');
    await wait(`document.body.innerText.includes('No se encontró: 775000000099')`, 5000);
    let filasAjuste = await ev(`[...document.querySelectorAll('table tbody tr')].filter((r)=>r.querySelector('input')).length`);
    if (filasAjuste !== 0) fallos.push(`Ajustes agregó inexistente (${filasAjuste})`);
    if (!(await ev(`document.body.innerText.includes('No se encontró: 775000000099')`))) fallos.push('Ajustes sin aviso');

    await setValue(inputAjuste, 'arroz');
    await tecla('Enter', 13, '\r');
    await wait(`[...document.querySelectorAll('table tbody tr')].some((r)=>r.innerText.includes('Arroz 1 kg'))`, 6000);
    filasAjuste = await ev(`[...document.querySelectorAll('table tbody tr')].filter((r)=>r.innerText.includes('Arroz 1 kg')).length`);
    if (filasAjuste !== 1) fallos.push(`Ajustes arroz=${filasAjuste}`);
    await setValue(inputAjuste, 'a');
    await wait(`!!document.querySelector('[role="listbox"]')`, 6000);
    await tecla('Enter', 13, '\r');
    await wait(`!!document.querySelector('[role="listbox"]')`, 6000);
    if (!(await listBox())) fallos.push('Ajustes no abrió lista con a');
    if ((await ev(`[...document.querySelectorAll('table tbody tr')].filter((r)=>r.innerText.includes('Arroz 1 kg')).length`)) !== 1) fallos.push('Ajustes agregó con texto ambiguo');
    await captura('R6-ajustes.png');
    await tecla('Escape', 27);
});

await probar('R7', 'Logo en menú/login y respaldo con URL rota', async (fallos) => {
    await nav('/configuracion?tab=impresora');
    const doc = await send('DOM.getDocument', { depth: -1 });
    const q = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector: 'input[type=file]' });
    if (!q.nodeId) throw new Error('sin input de archivo');
    await send('DOM.setFileInputFiles', { files: [LOGO.replaceAll('/', '\\')], nodeId: q.nodeId });
    await ev(`document.querySelector('input[type=file]').dispatchEvent(new Event('change',{bubbles:true}))`);
    await sleep(400);
    await clickBoton('Guardar');
    await sleep(1500);
    S.logoSubido = dbOne(`SELECT valor FROM configuraciones WHERE sucursal_id=1 AND clave='ticket_logo'`);
    if (!S.logoSubido || S.logoSubido === logoOriginal) {
        fallos.push('guardar logo en Configuración no persiste (PUT multipart)');
        copyFileSync(LOGO, 'C:/laragon/www/minimarket/laravel-app/storage/app/public/logo-regresion.png');
        S.logoSubido = '/storage/logo-regresion.png';
        db(`INSERT INTO configuraciones (sucursal_id,clave,valor) VALUES (1,'ticket_logo','${S.logoSubido}') ON DUPLICATE KEY UPDATE valor=VALUES(valor)`);
    }

    await nav('/dashboard');
    const menuLogo = await ev(`(()=>{ const i=document.querySelector('.brand-logo'); return i ? { src:i.getAttribute('src'), ok:i.naturalWidth>0 } : null; })()`);
    if (!menuLogo?.ok) fallos.push(`logo menú=${JSON.stringify(menuLogo)}`);
    await captura('R7-menu-logo.png');

    await logout();
    await nav('/login');
    const loginLogo = await ev(`(()=>{ const i=document.querySelector('.login-brand__logo'); return i ? { src:i.getAttribute('src'), ok:i.naturalWidth>0 } : null; })()`);
    if (!loginLogo?.ok) fallos.push(`logo login=${JSON.stringify(loginLogo)}`);
    await captura('R7-login-logo.png');
    await login();

    db(`INSERT INTO configuraciones (sucursal_id,clave,valor) VALUES (1,'ticket_logo','/storage/logo-roto.png') ON DUPLICATE KEY UPDATE valor=VALUES(valor)`);
    await nav('/dashboard');
    const menuRoto = await ev(`({ logo: !!document.querySelector('.brand-logo'), icono: !!document.querySelector('.brand-icon svg') })`);
    if (menuRoto.logo || !menuRoto.icono) fallos.push(`respaldo menú=${JSON.stringify(menuRoto)}`);
    await captura('R7-menu-logo-roto.png');

    await logout();
    await nav('/login');
    const loginRoto = await ev(`({ logo: !!document.querySelector('.login-brand__logo'), icono: !!document.querySelector('.login-brand__icon svg') })`);
    if (loginRoto.logo || !loginRoto.icono) fallos.push(`respaldo login=${JSON.stringify(loginRoto)}`);
    await captura('R7-login-logo-roto.png');
    await login();

    if (logoOriginal === '') {
        db(`DELETE FROM configuraciones WHERE sucursal_id=1 AND clave='ticket_logo'`);
    } else {
        db(`UPDATE configuraciones SET valor='${logoOriginal.replace(/'/g, "''")}' WHERE sucursal_id=1 AND clave='ticket_logo'`);
    }
    if (S.logoSubido.startsWith('/storage/')) {
        try { unlinkSync('C:/laragon/www/minimarket/laravel-app/storage/app/public/' + S.logoSubido.slice('/storage/'.length)); } catch {}
    }
});

await probar('R8', 'Sugeridas: sin paquetes y con agotado sin mínimo', async (fallos) => {
    let id = Number(dbOne(`SELECT id FROM productos WHERE codigo_barras='775000000077' LIMIT 1`)) || 0;
    if (!id) {
        db(`INSERT INTO productos (descripcion,codigo_barras,precio_costo,precio_venta,precio_mayoreo,tipo_venta,usa_inventario,usa_vencimiento,activo) VALUES ('Agotado Regresión','775000000077',5,10,0,'unidad',1,0,1)`);
        id = Number(dbOne(`SELECT id FROM productos WHERE codigo_barras='775000000077' LIMIT 1`));
    }
    db(`INSERT INTO producto_sucursal (producto_id,sucursal_id,stock,minimo,maximo) VALUES (${id},1,0,0,10) ON DUPLICATE KEY UPDATE stock=0,minimo=0,maximo=10`);
    S.productoAgotadoId = id;

    await nav('/compras?tab=sugeridas');
    const texto = await ev(`document.body.innerText`);
    if (!texto.includes('Agotado Regresión')) fallos.push('no aparece agotado sin mínimo');
    if (texto.includes('Canasta Básica Familiar')) fallos.push('aparece un paquete en sugeridas');
    await captura('R8-sugeridas.png');
});

console.log('\n--- RESULTADOS R1-R8 ---');
console.log(JSON.stringify({ resultados, datos: S }, null, 2));
writeFileSync('C:/laragon/www/minimarket/laravel-app/docs/pruebas/e2e/regresion-r1-r8.json', JSON.stringify({ resultados, datos: S, consola, red }, null, 2));
ws.close();
edge.kill();
