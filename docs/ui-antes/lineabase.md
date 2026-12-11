# Línea base previa a la mejora UI (Fase 0 — 2026-12-10)

## Tests / build ANTES de tocar nada

- `npm run build` ✔ (Vite, sin errores)
- `npm test` ✔ 9/9 (vitest)
- `php artisan test` ✔ 78 passed (596 assertions)

## Capturas

- `login-oscuro.png` y `pantalla-cliente.png`: capturas reales con Edge headless (1366×860), páginas públicas.
- Resto de páginas (requieren sesión): **snapshot DOM + estilos computados** en oscuro y claro (abajo), porque la ventana del navegador de la sesión del agente no está visible y `browser.screenshot` falla con "Screenshot needs a visible tab". Queda como punto a completar manualmente si se quieren PNG de cada página (ver Pendientes del plan).

## Snapshot por página (oscuro por defecto / claro con `html.light`)

| Ruta | h1 | Fondo oscuro | Tarjeta oscura | Fondo claro | Tarjeta clara | Filas tbody |
|---|---|---|---|---|---|---|
| dashboard | BIENVENIDO A MINIMARKET POS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 5 |
| ventas | (carga diferida al medir) | rgb(15,23,42) | — | rgb(238,242,247) | — | 0 |
| pos | (carga diferida al medir) | rgb(15,23,42) | — | rgb(238,242,247) | rgb(255,255,255) | 0 |
| cotizaciones | COTIZACIONES | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| creditos | CRÉDITOS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| clientes | CLIENTES | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 2 |
| productos | PRODUCTOS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 16 |
| inventario | INVENTARIO | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 12 |
| ajustes-inventario | AJUSTES DE INVENTARIO | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| cierre-caja | CIERRE DE CAJA | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 0 |
| facturas | FACTURAS / TICKETS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| compras | COMPRAS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| gastos | GASTOS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| traslados | TRASLADOS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| bajas | BAJAS | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 2 |
| etiquetas | IMPRESIÓN DE CÓDIGO | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |
| reportes | REPORTES | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 4 |
| configuracion | CONFIGURACIÓN | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 0 |
| sucursales | SUCURSALES | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 2 |
| cola-offline | COLA OFFLINE | rgb(15,23,42) | rgb(30,41,59) | rgb(238,242,247) | rgb(255,255,255) | 1 |

Sin errores de consola en la revisión.

## Diagnóstico confirmado en código (plan §1.2)

P1 kit sin uso en páginas, P2 tema claro roto en contenido (`slate-*` fijo), P8 tres sistemas de toast, etc. - ver `docs/PLAN_MEJORA_UI.md`. Nada de la sección "Pendientes" (§6) se ejecutará sin aprobación.
