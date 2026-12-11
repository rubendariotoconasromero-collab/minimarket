# Resultados — Regresión completa (Etapa 4)

Fecha: 2026-12-11. Rama: `pendientes` (incluye Etapas 1–3 y el commit `7ef04b5`). Sucursal: **Sucursal Centro**. Usuario: `demo/demo`.
Servidor: `http://127.0.0.1:8001`. Automatización: Edge headless por CDP. Capturas: `docs/pruebas/capturas/regresion/`. JSON: `docs/pruebas/e2e/regresion-*.json`. Logs: `docs/pruebas/e2e/*.log` y `docs/pruebas/e2e/logs/regresion-*`.

> Regla aplicada: no se modificó código durante la regresión. Los dos fallos encontrados se documentan abajo y quedan para revisión.

## Resumen

| ID | Prueba | Resultado | Evidencia | Notas |
|---|---|---|---|---|
| P0.1 | Segundo respaldo | **OK** | `storage/app/private/backups/minimarket_laravel_antes_regresion.sql` (112.876 bytes) | No se sobrescribió el respaldo anterior. |
| P0.2 | `php artisan test` | **OK** | `e2e/logs/regresion-P0.2-phpunit.txt` | **84 passed (682 assertions)**. |
| P0.3 | `npm test` | **OK** | `e2e/logs/regresion-P0.3-vitest.txt` | **52 passed (52)**. |
| P0.4 | `lint:ui` + build | **OK** | `e2e/logs/regresion-P0.4-lint.txt`, `...-build.txt` | 43 archivos, build correcto. |
| P0.5 | Servidor 8001 | **OK** | — | `/login` responde 200. |
| P0.6 | Estado inicial | **OK** | SQL en este informe | Arroz 117, Gaseosa 58, Fideo 87, Pollo 14; turno 3 abierto. |
| P1.1 | Login demo | **OK** | `P1.1-login.png` | Sin errores de consola. |
| P1.2 | Entrar demo/demo | **OK** | `P1.2-dashboard.png` | Dashboard y Sucursal Centro. |
| P1.3 | Caja abierta | **OK** | `P1.3-caja-abierta.png` | Se reutilizó el turno 3 abierto. |
| P2.1 | Producto de balanza | **OK** | `P2.1-producto-existente.png` | Se reutilizó el producto id **10** de la corrida anterior; labels de Descripción, Imagen (archivo) y Vista previa correctos. Stock 10. |
| P3.1–P3.6 | Comportamiento del buscador | **OK** | `P3.1-ventas-al-entrar.png`, `P3.2-lista-abierta.png` | Sin lista inicial, Escape/Tab/clic afuera/backspace correctos. |
| P3.7 | ↓↓ + Enter = segundo | **OK** | `P3.7-seleccion-teclado.png` | Segundo resultado: **Canasta Básica Familiar**; se agregó (stock calculado por componentes). |
| P3.8 | Lector 3 códigos | **OK** | `P3.8-lector-3-codigos.png` | Arroz + Gaseosa + Fideo, sin lista. |
| P4.1 | F12 total 22,50 | **OK** | `P4.1-cobrar.png` | — |
| P4.2 | Cambio 77,50 | **OK** | `P4.2-cambio.png` | — |
| P4.3 | Venta efectivo | **OK** | `P4.3-venta-efectivo.png` | Venta id **9**; 3 ítems; stock bajó 1 en los tres productos. |
| P5.1–P5.3 | Granel Pollo | **OK** | `P5.1-granel.png` | Cantidad 0,5 e importe 10,00 al escribir. |
| P5.4 | Cobro granel | **OK** | `P5.4-venta-granel.png` | Venta id **17**; cantidad 0,5, precio 20, importe 10; stock Pollo −0,5. |
| P6.1 | Etiqueta balanza 0,5 kg | **OK** | `P6.1-balanza.png` | Queso 0,5 kg / Bs 10, una sola línea. |
| P6.2 | 3 etiquetas seguidas | **OK** | `P6.2-balanza-3.png` | Total **1,75 kg / Bs 35,00**, sin duplicados. |
| P6.3 | PLU inexistente | **OK** | `P6.3-plu-inexistente.png` | Aviso de PLU no registrado; no agrega parecido. |
| P6.4 | Vaciar ticket | **OK** | — | Ticket vacío, sin cobrar. |
| P7.1 | Venta QR | **OK** | `P7.1-qr.png` | Venta id **18**, QR cancelada después en P7.3. |
| P7.2 | Devolución 1 Arroz | **OK** | `P7.2-devolucion.png` | Devolución id **4** sobre venta 16; Arroz +1. |
| P7.3 | Cancelar venta QR | **OK** | `P7.3-cancelacion.png` | Venta 18 cancelada; Detergente repuesto. |
| P7.4 | Cajero elias (opcional) | **NO EJECUTADA** | — | Prueba opcional del plan. |
| P8.1 | Resumen de cierre | **OK** | `P8.1-cierre-resumen.png` | Tarjetas esperado/contado/diferencia. |
| P8.2 | Diferencia −5 | **OK** | `P8.2-arqueo.png` | Contado = esperado − 5. |
| P8.3 | Cerrar caja | **OK** | `P8.3-cierre.png` | Turno **4** cerrado; diferencia −5. |
| P8.4 | Reabrir caja | **OK** | `P8.4-caja-reabierta.png` | Turno **5** abierto con 250. |
| P9.1–P9.9 | Buscadores restantes | **OK** | `P9.1-pos-cliente.png` … `P9.9-etiquetas.png` | POS, Cotizaciones, Compras, Ajustes, Traslados, Bajas y Etiquetas. |
| P10.1 | Cambio de sucursal | **OK** | `P10.1-sucursal-norte.png` | Norte y vuelta a Centro. |
| P10.2 | Atajos F1/F4/F5/F9 | **OK** | — | Navegaron a las 4 pantallas. |
| P10.3 | Sidebar persistente | **OK** | `P10.3-sidebar-contraido.png` | Contrae y persiste tras recargar. |
| P10.4 | Tema claro | **OK** | `P10.4-*.png` | Sin parpadeo ni bloques oscuros. |
| P10.5 | Gráficos/tooltips | **OK** | `P10.5-*.png` | Claro y oscuro. |
| P10.6 | Todas las páginas | **OK** | — | 21 páginas, sin errores de consola ni HTTP ≥ 400. |
| P11.1 | Drawer 390 px | **OK** | `P11.1-drawer-390.png` | Escape/X/fondo; foco fuera del menú cerrado. |
| P11.2 | Sin scroll horizontal | **OK** | `P11.2-*.png` | 390 y 768 px en Ventas, POS, Productos, Inventario, Reportes y Cierre. |
| P11.3 | Buscador móvil | **OK** | `P11.3-ventas-390.png` | Tocar fuera cierra. |
| P12.1 | Pantalla cliente | **OK** | `P12.1-pantalla-cliente.png` | Producto, total grande, tema oscuro, sin controles. |
| R1 | Código inexistente | **OK** | `R1-codigo-inexistente.png` | `775000000099` → aviso; nada agregado. |
| R2 | Texto único / ambiguo | **OK** | `R2-arroz-enter.png`, `R2-a-lista.png` | `arroz` agrega; `a` abre lista y no agrega. |
| R3 | Venta de 1 Canasta | **OK** | `R3-canasta-venta.png` | Venta id **23**; Arroz, Aceite y Fideo −1. |
| R4 | Exceder stock | **OK** | `R4-stock-excedido.png` | Aviso del sistema (toast), sin `alert()` nativo. |
| R5 | Nombre en menú/login/título | **FALLA histórica → OK retest** | `R5-menu-nombre.png`, `Retest-R5-menu.png` | Guardado multipart corregido; identidad y errores visibles verificados. |
| R6 | Compras y Ajustes R1/R2 | **OK** | `R6-compras.png`, `R6-ajustes.png` | Código inexistente no agrega; `arroz` agrega; `a` abre lista. |
| R7 | Logo y respaldo | **FALLA histórica → OK retest** | `Retest-R7-menu-logo.png`, `Retest-R7-menu-roto.png` | Subida desde la UI y respaldo del carrito verificados. |
| R8 | Sugeridas sin paquetes | **OK** | `R8-sugeridas.png` | No aparece Canasta; “Agotado Regresión” (stock 0, mínimo 0) sí aparece. |

## Fallos

> R5 y R7 quedaron resueltos en el commit `4d162d5`; ver **Retest multipart** al final.

### R5 — Guardar Configuración general no persiste

Pasos:
1. Ir a **Configuración → General**.
2. Cambiar “Nombre del negocio” a `Minimarket Regresión`.
3. Pulsar **Guardar configuración**.
4. Recargar Dashboard y Login.

Esperado: el nombre nuevo aparece en menú, título y login, y queda en `configuraciones`.

Actual:
- La petición `PUT /configuracion/general` sale con `multipart/form-data` y devuelve **303**, pero la fila de `nombre_negocio` sigue en `Minimarket`.
- No se muestra un error visible: los campos obligatorios que fallan (`moneda_simbolo`, etc.) no tienen `:error` en el formulario.
- Diagnóstico: PHP/Laravel no parsea `multipart/form-data` en `PUT`; el body contiene `nombre_negocio=Minimarket Regresión` pero `$request` llega sin esos campos y la validación falla. Mismo patrón en el formulario de Impresora (R7). Corrección sugerida para la próxima etapa: enviar `POST` con `_method=PUT` cuando se use `forceFormData`, o no forzar FormData si no hay archivos.

SQL:
```sql
SELECT clave, valor FROM configuraciones WHERE sucursal_id=1 AND clave='nombre_negocio';
-- valor = Minimarket (sin cambios)
```

Consola/red: sin `console.error`; `PUT /configuracion/general` 303 y recarga de `/configuracion?tab=general`. El cambio de identidad por BD sí se verificó en `R5-menu-nombre.png` y `R5-login-nombre.png`.

### R7 — Subir logo en Configuración no persiste

Pasos:
1. Ir a **Configuración → Impresora**.
2. Elegir `docs/pruebas/e2e/logo-regresion.png` en "Logo del ticket".
3. Pulsar **Guardar**.
4. Revisar menú y login.

Esperado: `ticket_logo` guardado y visible en menú/login.

Actual:
- `PUT /configuracion/impresora` devuelve 303, pero no se crea/actualiza la clave `ticket_logo` en `configuraciones` (la tabla no tenía fila y sigue sin tenerla).
- Misma causa que R5 (multipart en PUT). Se verificó aparte, fijando `ticket_logo` por BD, que:
  - el logo se ve en menú y login (`R7-menu-logo.png`, `R7-login-logo.png`);
  - con `/storage/logo-roto.png` se muestra el icono del carrito en ambos (`R7-menu-logo-roto.png`, `R7-login-logo-roto.png`).
- `php artisan storage:link` ya está creado; el 404 de R7 no es por falta de enlace, sino porque el guardado no llega a la BD.

SQL:
```sql
SELECT clave, valor FROM configuraciones WHERE sucursal_id=1 AND clave='ticket_logo';
-- sin filas tras guardar desde la UI
```

## P0 — Evidencia

Comandos y salidas completas:
- `docs/pruebas/e2e/logs/regresion-P0.2-phpunit.txt` → **84 passed (682 assertions)**.
- `docs/pruebas/e2e/logs/regresion-P0.3-vitest.txt` → **52 passed (52)**.
- `docs/pruebas/e2e/logs/regresion-P0.4-lint.txt` → `lint:ui OK (43 archivos revisados)`.
- `docs/pruebas/e2e/logs/regresion-P0.4-build.txt` → build correcto.

Respaldo:
```
mysqldump -u root minimarket_laravel > storage\app\private\backups\minimarket_laravel_antes_regresion.sql
```
Restauración (no ejecutada):
```
mysql -u root minimarket_laravel < storage\app\private\backups\minimarket_laravel_antes_regresion.sql
```

Estado inicial P0.6:
```sql
SELECT p.codigo_barras, ps.stock FROM productos p
JOIN producto_sucursal ps ON ps.producto_id=p.id
WHERE ps.sucursal_id=1 AND p.codigo_barras IN
('775000000001','775000000003','775000000016','775000000011');
-- Arroz 117 | Gaseosa 58 | Fideo 87 | Pollo 14
-- Turno abierto: id 3
```

## Datos creados

| Tipo | IDs | Notas |
|---|---|---|
| Ventas | **7–23** | Incluye las repeticiones del harness para P3.8/P4 y P4-control; venta 22 y 23 son las ventas de Canasta. |
| Turnos de caja | **4, 5** | El turno 3 (preexistente) quedó cerrado; el 4 se creó y cerró en la repetición de P8; el 5 está abierto. |
| Devoluciones | **2, 3, 4** | Una por cada corrida de P7.2; ventas 10, 13 y 16. |
| Producto | **11** | `Agotado Regresión`, código `775000000077`, stock 0, mínimo 0. |
| Archivo de prueba | `docs/pruebas/e2e/logo-regresion.png` | Logo 64×64 usado en R7; el archivo temporal de `storage/app/public` se eliminó al terminar. |
| Configuración | Sin cambios persistidos | R5 y R7 no guardaron; se restauró el valor original por BD. |

No se restauró ningún respaldo. No se hizo merge.

## Evidencia de los scripts

- `docs/pruebas/e2e/regresion-p1-p4.json` y `.log`
- `docs/pruebas/e2e/regresion-p5-p8.json` y `.log`
- `docs/pruebas/e2e/regresion-p9-p12.json` y `.log`
- `docs/pruebas/e2e/regresion-r1-r8.json` y `.log`
- Scripts: `regresion-p1-p4.mjs`, `regresion-p5-p8.mjs`, `regresion-p9-p12.mjs`, `regresion-r1-r8.mjs` en `docs/pruebas/e2e/`.

## Pruebas manuales pendientes (no automatizables)

1. **Lector de códigos real:** 3 productos seguidos en Ventas → los 3, sin lista abierta.
2. **Balanza real:** 3 etiquetas seguidas → cada una una sola vez.
3. **Impresión:** ticket desde Facturas, ticket de cierre, una etiqueta y el afiche QR → solo el documento.
4. **Cámara:** escanear con el botón “Escanear” de Ventas.

## Conclusión

P0–P12 y R1–R4, R6, R8 pasaron. R5 y R7 fallaron inicialmente por el guardado `multipart/form-data` en `PUT`; quedaron resueltos en el retest con el commit `4d162d5`. No se corrigió código durante la regresión original, según las reglas del plan.

---

## Retest multipart

Commit **`4d162d5` — “fix: formularios con archivos usan POST con _method=PUT”**. Rama `pendientes`.

Cambios verificados:
- Configuración General e Impresora y edición de Productos envían `POST` con `_method=put` cuando usan `forceFormData`.
- Todos los campos de General/Impresora muestran su error inline; un `ui.error` avisa si la respuesta trae errores.
- Regla nueva en `lint:ui`: falla si coinciden `forceFormData` y `.put(`/`.patch(` en la misma instrucción.

| Prueba | Resultado | Evidencia | Detalle |
|---|---|---|---|
| R5 | **OK** | `Retest-R5-error-visible.png`, `Retest-R5-menu.png`, `Retest-R5-login.png` | Se probó el error de “Símbolo” vacío: error inline + toast. Luego se guardó `Minimarket Regresión`, se vio en menú/título/login y se restauró `Minimarket` **desde la UI**. |
| R7 | **OK** | `Retest-R7-menu-logo.png`, `Retest-R7-login-logo.png`, `Retest-R7-menu-roto.png`, `Retest-R7-login-roto.png` | Logo subido desde Configuración (sin tocar BD), visible en menú y login. Se renombró el archivo en disco para simular URL rota: apareció el carrito; se restauró el archivo y el logo volvió. |
| R9 | **OK** | `Retest-R9-precio-780.png` | Arroz editado a **7,80**: modal cerrado, lista y `productos.precio_venta = 7.80`. Luego se restauró a **7,50** desde la UI. |
| R10 | **OK** | `Retest-R10-imagen.png` | Arroz con imagen subida: `productos.imagen` guardada y la miniatura se ve en la lista. |

Suites finales:
- `npm run lint:ui` → **OK** (43 archivos)
- `npm run build` → **OK**
- `npm test` → **52/52**
- `php artisan test` → **87 passed (691 assertions)**

Datos nuevos del retest:
- `ticket_logo`: `/storage/uploads/config/YfJIgvm92cB5Y7zNnDTPexYm1GDPJdFIaVaAwbju.png` (queda configurado).
- `productos.imagen` de Arroz: `/storage/uploads/productos/5zRi3djGoWgyi57KMXwFD0bO3uj3YhDE3ZV939kc.png`.
- El nombre del negocio quedó restaurado en `Minimarket`; el precio de Arroz quedó en `7.50`.
- No se hizo merge ni se restauró ningún respaldo.
