# Resultados — Pruebas Minimarket POS

Fecha: 2026-12-11. Rama probada: `main` (incluye `f17e4ce`, Pasos 1–5 de livesearch). Usuario: `demo/demo`. Sucursal: **Sucursal Centro**. PIN demo: `1234`.
Servidor: `http://127.0.0.1:8001`. Navegador automatizado: Edge headless vía CDP. Scripts: `docs/pruebas/e2e/`. Capturas: `docs/pruebas/capturas/`.

## Resumen

| ID | Prueba | Resultado | Evidencia | Notas |
|---|---|---|---|---|
| P0.1 | Respaldo previo | **OK** | `storage/app/private/backups/minimarket_laravel_antes_pruebas.sql` (104.904 bytes) | Ver comando y restauración abajo |
| P0.2 | `php artisan test` | **OK** | `e2e/logs/P0.2-phpunit.txt` | 80 passed (606 assertions) |
| P0.3 | `npm test` | **OK** | `e2e/logs/P0.3-vitest.txt` | 39 passed |
| P0.4 | `lint:ui` + build | **OK** | `e2e/logs/P0.4-lint.txt`, `e2e/logs/P0.4-build.txt` | Sin errores |
| P0.5 | Servir en 8001 | **OK** | HTTP 200 en `/login` | |
| P0.6 | Estado inicial | **OK** | SQL abajo | Arroz 120, Gaseosa 60, Fideo 90, Pollo 14,5; sin turno abierto |
| P1.1 | Login credenciales demo | **OK** | `P1.1-login.png` | |
| P1.2 | Login demo/demo | **OK** | `P1.2-dashboard.png` | Dashboard y Sucursal Centro |
| P1.3 | Abrir caja | **OK** | `P1.3-caja-abierta.png` | Turno id **2**, abierto con 250 |
| P2.1 | Producto Queso balanza | **FALLA histórica → OK retest** | `P2.1-producto-creado.png`, `e2e/labels.json`, `labels-fix.json` | Producto id **10**; labels de archivo y vista previa corregidos en fix-lector |
| P3.1 | Ventas al entrar | **OK** | `P3.1-ventas-al-entrar.png` | Sin lista; foco en `#buscarProducto` |
| P3.2 | Escribir y Escape | **OK** | `P3.2-lista-abierta.png` | Texto conservado |
| P3.3 | Clic en Ticket actual | **OK** | — | Cierra con un clic |
| P3.4 | Tab | **OK** | — | Cierra |
| P3.5 | Backspace hasta vaciar | **OK** | — | Sin lista ni “Sin resultados” |
| P3.6 | Clic en campo vacío | **OK** | — | No abre |
| P3.7 | ↓↓ Enter = segundo resultado | **FALLA histórica → OK navegación retest** | `P3.7-seleccion-teclado.png`, `FALLA-P3-7.png`, `Retest-P3.7-segundo.png` | Ahora resalta Canasta; no agrega por stock 0 (alerta de dato) |
| P3.8 | Lector 3 códigos seguidos | **FALLA histórica → OK retest** | `Retest-P3.8-lector.png` | Cola + clearOnSubmit corrigen la concatenación |
| P4.1 | F12 con 3 productos | **FALLA histórica → OK retest** | `Retest-P4-cambio.png` | Total 22,50 con ticket de P3.8 |
| P4.2 | Cambio 77,50 | **FALLA histórica → OK retest** | `Retest-P4-cambio.png` | Cambio 77,50 |
| P4.3 | Venta efectivo 22,50 | **FALLA histórica → OK retest** | `Retest-P4-venta.png` | Venta 6 / SC-00006 |
| P5.1 | Modal granel Pollo 21,00 | **OK** | `P5.1-granel.png` | |
| P5.2 | Cantidad 0,5 → importe 10,50 | **OK** | `P5.1-granel.png` | |
| P5.3 | Importe 10 → precio 20,00 | **OK** | `P5.1-granel.png` | |
| P5.4 | Venta granel | **OK** | `P5.4-venta-granel.png` | Venta id **3**, item 0,5 × 20 = 10 |
| P6.1 | Etiqueta balanza Queso 0,5 | **OK** | `P6.1-balanza.png`, `e2e/diag-balanza.json` | Una sola línea, qty input 0.5, importe 10 |
| P6.2 | 3 etiquetas rápidas = 1,75 kg / 35 | **FALLA histórica → OK retest** | `Retest-P6.2-balanza.png` | Total 35,00 / 1,75 kg sin duplicados |
| P6.3 | PLU inexistente | **OK** | `P6.3-plu-inexistente.png` | Aviso de báscula/PLU no registrado |
| P6.4 | Vaciar ticket | **OK** | — | Sin cobrar |
| P7.1 | Venta QR Detergente | **OK** | `P7.1-qr.png` | Venta id **4**, QR, total 18 |
| P7.2 | Devolver 1 Arroz venta P4 | **OK** | `P7.2-devolucion.png` | Devolución id **1**, venta id 2, stock +1 |
| P7.3 | Cancelar venta QR | **OK** | `P7.3-cancelacion.png` | Venta id 4 cancelada, stock restaurado |
| P7.4 | Cancelación por cajero elias | **NO EJECUTADA** | — | Marcada opcional en el plan |
| P8.1 | Resumen de cierre | **OK** | `P8.1-cierre-resumen.png` | Esperado Bs 284,50 |
| P8.2 | Arqueo esperado − 5 | **OK** | `P8.2-arqueo.png` | Contado Bs 279,50, diferencia −5 en rojo |
| P8.3 | Cerrar caja | **OK** | `P8.3-cierre.png` | Turno 2 cerrada; real 279,50; diferencia −5 |
| P8.4 | Reabrir caja | **OK** | `P8.4-caja-reabierta.png` | Turno id **3**, abierto con 250 |
| P9.1 | POS cliente | **OK (retest)** | `P9.1-pos-cliente-retest.png` | Inicial falló por selector `.card` inexistente en el script; retest cierra con body y asigna Maria Lopez |
| P9.2 | Cotizaciones producto | **OK** | `P9.2-cotizaciones-producto.png` | Producto agregado |
| P9.3 | Cotizaciones cliente + libre | **OK** | `P9.3-cotizaciones-cliente.png` | Maria Lopez y texto libre conservado |
| P9.4 | Compras modal + doble Escape | **OK** | `P9.4-compras-modal.png` | Primera Escape cierra lista, segunda modal |
| P9.5 | Ajustes producto | **OK** | `P9.5-ajustes.png` | Fila de conteo |
| P9.6 | Traslados producto | **OK** | `P9.6-traslados.png` | Agregado |
| P9.7 | Bajas comercial | **OK** | `P9.7-bajas-comercial.png` | Nombre queda escrito |
| P9.8 | Bajas modal + doble Escape | **OK** | `P9.8-bajas-modal.png` | Nombre escrito; doble Escape correcto |
| P9.9 | Etiquetas producto | **OK** | `P9.9-etiquetas.png` | Vista previa con nombre |
| P10.1 | Cambiar sucursal | **OK** | `P10.1-sucursal-norte.png` | Norte Arroz 48; vuelve a Centro |
| P10.2 | F1/F4/F5/F9 | **OK** | — | `/ventas`, `/productos`, `/inventario`, `/reportes` |
| P10.3 | Contraer sidebar y recargar | **OK** | `P10.3-sidebar-contraido.png` | Persiste `mm_sidebar=1`; nombre accesible |
| P10.4 | Tema claro persistente | **OK** | `P10.4-*-claro.png` | 4 capturas; tarjetas blancas |
| P10.5 | Gráficos y tooltip por tema | **OK** | `P10.5-reportes-claro.png`, `P10.5-tooltip-claro.png`, `P10.5-tooltip-oscuro.png` | Canvas cambia; tooltip legible en ambos |
| P10.6 | Todas las páginas | **OK** | — | 21 páginas, sin errores de consola ni HTTP ≥400 |
| P11.1 | Drawer 390 | **OK** | `P11.1-drawer-390.png` | Escape, X y fondo; Tab no entra cerrado |
| P11.2 | 390/768 sin overflow | **OK** | `P11.2-<pantalla>-{390,768}.png` | Ventas, POS, Productos, Inventario, Reportes, Cierre |
| P11.3 | Buscador móvil toca fuera | **OK** | `P11.3-ventas-390.png` | Cierra |
| P12.1 | Pantalla del cliente | **OK (retest)** | `P12.1-pantalla-cliente.png` | Headless bloqueó popup; se registró `window.open` y se abrió la misma URL; pantalla oscura, sin controles, total ≥64 px |

### Pruebas adicionales

| ID | Prueba | Resultado | Evidencia | Notas |
|---|---|---|---|---|
| P3.8-retest | Lector con campo vacío | **FALLA** | `P3.8-lector-retest.png` | Confirmó concatenación: no están los 3 |
| P4-control | Cobro efectivo 3 productos preparados con pausa | **OK** | `P4-control-cambio.png`, `P4-control-venta.png` | Venta id **5**, total 22,50, recibido 100, cambio 77,50 |
| P8-retest | Cierre con selectores corregidos | **OK** | `P8.1`–`P8.4` | La primera pasada fue falso negativo del script (buscaba “Efectivo esperado” con minúsculas) |
| P9.1-retest | POS clic afuera con `body` | **OK** | `P9.1-pos-cliente-retest.png` | El primer script usó un `.card` que no existe en POS |
| P12.1-retest | URL de ventana y pantalla | **OK** | `P12.1-pantalla-cliente.png` | `window.open('/pantalla-cliente/sess_cajero_2')` |

## Fallas

### 1. P2.1 — Asociación label-control en Productos

**Pasos:** Productos → editar “Queso balanza PRUEBA” → clic en cada etiqueta del modal.
**Esperado:** cada etiqueta enfoca su control.
**Actual:** 14 etiquetas funcionan; fallan:
- `Imagen (archivo)` (`for="v-14"`): el foco queda en `v-13` (Mayoreo).
- `Vista previa` (`for="v-15"`): el foco queda en `v-13`.
**Evidencia:** `e2e/labels.json`, `P2.1-producto-creado.png`.
**Consola:** sin errores. **HTTP:** sin errores.
**SQL:** `SELECT id,codigo_barras,tipo_venta FROM productos WHERE codigo_barras='00099';` → `10 | 00099 | granel`; stock Centro `10.000`.
**Nota:** el producto se creó bien; es un hallazgo de accesibilidad del formulario (el input file nativo no recibe el id del `AppField`).

### 2. P3.7 — ↓↓ Enter agrega el tercero, no el segundo

**Pasos:** Ventas → escribir `ar` → ↓ → ↓ → Enter.
**Esperado:** segundo resultado.
**Actual:** opciones `["Arroz 1 kg","Canasta Básica Familiar","Sardina en lata"]`; se agregó **Sardina en lata** (tercero).
**Evidencia:** `P3.7-seleccion-teclado.png`, `FALLA-P3-7.png`.
**Consola/HTTP:** sin errores.
**SQL:** no aplica (ticket se vació; no se cobró).

### 3. P3.8 — Lector rápido concatena códigos

**Pasos:** campo vacío → escribir sin pausa `775000000001`+Enter, `775000000003`+Enter, `775000000016`+Enter → esperar 2 s.
**Esperado:** Arroz, Gaseosa y Fideo, una vez cada uno; sin lista.
**Actual:** el ticket queda incompleto. En la primera pasada: Arroz + Fideo. En retest con campo vacío: Arroz + Fideo. En diagnóstico: el input conserva el código anterior y el siguiente se concatena (`775000000001775000000003`).
**Evidencia:** `P3.8-lector-3-codigos.png`, `P3.8-lector-retest.png`, `FALLA-P3-8-retest.png`, `e2e/diag-scanner.json`.
**Consola/HTTP:** sin errores.
**SQL:** no aplica (no se cobró).
**Impacto:** un lector físico que envía códigos seguidos puede perder ventas o agregar un producto incorrecto. No se corrigió por la regla de no modificar código.

### 4. P4.1–P4.3 — Cobro con el ticket de P3.8

**Pasos:** continuar con el ticket de P3.8 → F12 → efectivo 100.
**Esperado:** total 22,50 y cambio 77,50.
**Actual:** el ticket tenía 2 productos (18,50); la venta id 1 se registró por 18,50 con cambio 81,50.
**Evidencia:** `P4.1-cobrar.png`, `P4.2-cambio.png`, `P4.3-venta-efectivo.png`.
**SQL:** venta 1: `18.50 | 100.00 | 81.50 | completada`; venta de control 5: `22.50 | 100.00 | 77.50 | completada`.
**Nota:** la lógica de cobro quedó validada en **P4-control** con 3 productos cargados con pausa; la falla es heredada de P3.8.

### 5. P6.2 — Etiquetas de balanza rápidas

**Pasos:** agregar `2000099020000`+Enter y `2000099005000`+Enter sin esperar.
**Esperado:** 1,75 kg / Bs 35,00; ningún código duplicado.
**Actual:** solo se agregó una línea de **1 kg / Bs 30,00**; el input conserv�
 `2000099020000` y el segundo código se concatenó (`20000990200002000099005000`).
**Evidencia:** `P6.2-balanza-3.png`, `FALLA-P6-2.png`, `e2e/diag-balanza.json`.
**Consola/HTTP:** sin errores.
**SQL:** no aplica (ticket no cobrado).
**Nota:** P6.1 sí se validó por separado (qty 0.5, importe 10, una sola línea).

## Falsos negativos del script (no son fallas de la app)

- **P8.1/P8.2:** el script buscaba `Efectivo esperado` con distinción de mayúsculas, pero el DOM renderiza el label en mayúsculas por CSS. El retest con `textContent` pasó.
- **P9.1:** el clic afuera se disparaba sobre `document.querySelector('.card')`, que no existe en POS. El retest con `body` pasó.
- **P12.1:** el headless bloqueó el popup; el botón sí llamó `window.open('/pantalla-cliente/sess_cajero_2')`. Se abrió la misma URL en una pestaña nueva y se validó la pantalla.

## Datos creados

| Tipo | ID / clave | Detalle |
|---|---|---|
| Producto | **10** | `Queso balanza PRUEBA`, código `00099`, granel, stock Centro 10 |
| Turno de caja | **2** | demo, abierto con 250; cerrado al final con real 279,50 y diferencia −5 |
| Turno de caja | **3** | demo, reabierto con 250; **sigue abierto** |
| Venta | **1 / SC-00001** | efectivo 18,50 (intento P3/P4 incompleto) |
| Venta | **2 / SC-00002** | efectivo 13,50 (retest P3.8/P4 incompleto) |
| Venta | **3 / SC-00003** | efectivo 10,00 (granel Pollo) |
| Venta | **4 / SC-00004** | QR 18,00, **cancelada** (P7.1/P7.3) |
| Venta | **5 / SC-00005** | efectivo 22,50 (P4-control) |
| Venta | **6 / SC-00006** | efectivo 22,50 (retest fix-lector P3.8/P4, turno 3) |
| Devolución | **1** | venta 2, venta_item 3, Arroz 1, motivo `prueba`, efectivo 7,50 |
| Sesión pantalla | `sess_cajero_2` | actualizada por P12 |

**Comando de restauración (no ejecutado):**

```bat
mysql -u root minimarket_laravel < storage\app\private\backups\minimarket_laravel_antes_pruebas.sql
```

## P0 — Salidas y estado inicial

### P0.1 Respaldo

```text
mkdir storage\app\private\backups
mysqldump -u root minimarket_laravel > storage\app\private\backups\minimarket_laravel_antes_pruebas.sql
archivo=C:\laragon\www\minimarket\laravel-app\storage\app\private\backups\minimarket_laravel_antes_pruebas.sql bytes=104904
git status: solo ?? docs/pruebas/ (storage/app ignorado)
```

### P0.5 Servidor

```text
login_http=200
```

### P0.6 Estado inicial

```sql
SELECT p.codigo_barras, p.descripcion, ps.stock, ps.sucursal_id
FROM productos p JOIN producto_sucursal ps ON ps.producto_id=p.id
WHERE p.codigo_barras IN (...);

775000000001  Arroz 1 kg            120.000  1
775000000001  Arroz 1 kg             48.000  2
775000000003  Gaseosa 2 L            60.000  1
775000000003  Gaseosa 2 L            24.000  2
775000000011  Pollo entero 1 kg      14.500  1
775000000011  Pollo entero 1 kg       5.800  2
775000000016  Fideo 500 g            90.000  1
775000000016  Fideo 500 g            36.000  2

SELECT ... FROM caja_turnos WHERE usuario='demo' AND estado='abierta';
-- sin filas
```

### P0.2–P0.4 Salidas completas

### P0.2 `php artisan test`
```text

   PASS  Tests\Unit\ExampleTest
  ԣ� that true is true                                                                                            0.01s  

   PASS  Tests\Feature\CierreCajaTest
  ԣ� cerrar caja web con efectivo real valido                                                                     0.41s  
  ԣ� cerrar caja web sin efectivo real falla validacion                                                           0.04s  

   PASS  Tests\Feature\ComplementariosTest
  ԣ� cotizacion crear imprimir y convertir a venta                                                                0.16s  
  ԣ� facturas lista y ticket imprimible                                                                           0.07s  
  ԣ� compra directa actualiza stock y costo                                                                       0.07s  
  ԣ� orden manual y recepcion parcial                                                                             0.06s  
  ԣ� orden desde sugeridas                                                                                        0.06s  
  ԣ� traslado enviar recibir con perdida y lotes                                                                  0.08s  
  ԣ� traslado cancelado repone origen                                                                             0.05s  
  ԣ� baja vencido por lote y comercial contra excedente                                                           0.09s  
  ԣ� paginas complementarias renderizan y permisos                                                                0.11s  

   PASS  Tests\Feature\ConfigSucursalesTest
  ԣ� invitado es redirigido al login                                                                              0.03s  
  ԣ� cajero sin permiso recibe 403                                                                                0.05s  
  ԣ� admin ve configuracion de su sucursal                                                                        0.04s  
  ԣ� guardar configuracion general actualiza claves                                                               0.07s  
  ԣ� subir media pantalla guarda archivo                                                                          0.09s  
  ԣ� crear sucursal copia configuracion y catalogo                                                                0.05s  
  ԣ� no puede desactivar sucursal actual pero si otra                                                             0.05s  
  ԣ� cambiar sucursal admin si cajero fijo no                                                                     0.06s  

   PASS  Tests\Feature\ExampleTest
  ԣ� the application returns a successful response                                                                0.02s  

   PASS  Tests\Feature\Fase55Test
  ԣ� costo historico no cambia si luego cambia el costo actual                                                    0.08s  
  ԣ� exportar orden devuelve csv                                                                                  0.05s  
  ԣ� cola offline solo admin                                                                                      0.04s  
  ԣ� dashboard expone kpis y alertas                                                                              0.06s  
  ԣ� sugeridos ordena por mas vendidos                                                                            0.09s  
  ԣ� ventas expone config bascula                                                                                 0.06s  

   PASS  Tests\Feature\NucleoComercialTest
  ԣ� permisos del nucleo                                                                                          0.09s  
  ԣ� venta efectivo descuenta stock puntos y abre caja                                                            0.06s  
  ԣ� venta sin stock es rechazada                                                                                 0.06s  
  ԣ� venta a credito valida limite y suma saldo                                                                   0.07s  
  ԣ� venta mixta valida suma y puntos descuentan                                                                  0.09s  
  ԣ� devolucion repone stock y monto proporcional                                                                 0.08s  
  ԣ� cancelacion requiere pin para cajero y revierte                                                              0.08s  
  ԣ� caja resumen gasto cierre y reapertura                                                                       0.08s  
  ԣ� abono reduce saldo y no excede                                                                               0.04s  
  ԣ� gasto y cliente web                                                                                          0.06s  
  ԣ� qr simulado flujo completo y venta                                                                           0.09s  
  ԣ� pantalla cliente publico                                                                                     0.05s  
  ԣ� producto con lote venta descuenta fefo                                                                       0.08s  

   PASS  Tests\Feature\PermissionsTest
  ԣ� admin tiene todos los permisos                                                                               0.05s  
  ԣ� cajero respeta sus permisos json                                                                             0.04s  
  ԣ� middleware permiso bloquea y permite                                                                         0.05s  

   PASS  Tests\Feature\ProductosInventarioTest
  ԣ� cajero sin permiso no accede a productos ni inventario                                                       0.06s  
  ԣ� crear producto unidad con stock inicial                                                                      0.06s  
  ԣ� producto con vencimiento exige fecha de lote inicial                                                         0.05s  
  ԣ� crear producto con lote y precios extra                                                                      0.06s  
  ԣ� crear paquete con componentes y actualizarlo                                                                 0.07s  
  ԣ� desactivar y activar producto                                                                                0.05s  
  ԣ� promocion aplica en buscador                                                                                 0.04s  
  ԣ� importar csv crea producto con stock                                                                         0.05s  
  ԣ� exportar productos devuelve csv                                                                              0.03s  
  ԣ� departamentos y proveedores crud basico                                                                      0.03s  
  ԣ� inventario movimiento y ajuste masivo                                                                        0.06s  
  ԣ� conteo fisico por lote y lote nuevo                                                                          0.05s  
  ԣ� excel ajuste por codigo                                                                                      0.04s  
  ԣ� kardex del producto                                                                                          0.05s  

   PASS  Tests\Feature\QaEndurecimientoTest
  ԣ� cabeceras de seguridad                                                                                       0.05s  
  ԣ� matriz de permisos en todas las rutas                                                                        0.29s  
  ԣ� busqueda resiste inyeccion sql                                                                               0.04s  
  ԣ� subida imagen invalida es rechazada                                                                          0.05s  
  ԣ� rate limit en login                                                                                          0.05s  
  ԣ� concurrencia dos cajeros folios unicos y stock                                                               0.10s  
  ԣ� comando backup crea dump                                                                                     0.54s  

   PASS  Tests\Feature\ReportesConfigTest
  ԣ� reportes resumen kpis y graficos                                                                             0.08s  
  ԣ� reportes tabs ventas vendidos qr y exportaciones                                                             0.12s  
  ԣ� reportes permiso denegado                                                                                    0.04s  
  ԣ� configuracion impresora puntos facturacion bascula                                                           0.07s  
  ԣ� configuracion cajeros crud y permisos                                                                        0.06s  
  ԣ� configuracion qr y estatico                                                                                  0.07s  
  ԣ� datos sincronizar y reiniciar                                                                                0.06s  
  ԣ� limpiar conservando requiere pin y conserva catalogo                                                         0.07s  
  ԣ� idempotencia offline mismo uuid no duplica                                                                   0.07s  

   PASS  Tests\Feature\StockFoliosTest
  ԣ� entrada con lote suma lote stock y kardex                                                                    0.05s  
  ԣ� salida descuenta fefo primero el lote mas proximo a vencer                                                   0.05s  
  ԣ� salida sin stock lanza excepcion y no mueve nada                                                             0.04s  
  ԣ� sin vencimiento no crea lotes                                                                                0.05s  
  ԣ� paquete descuenta sus componentes                                                                            0.06s  
  ԣ� folio es correlativo por sucursal                                                                            0.03s  
  ԣ� folio traslado usa sucursal origen                                                                           0.05s  

  Tests:    80 passed (606 assertions)
  Duration: 6.28s
```

### P0.3 `npm test`
```text

> test
> vitest run


 RUN  v5.1.2 C:/laragon/www/minimarket/laravel-app


 Test Files  4 passed (4)
      Tests  39 passed (39)
   Start at  10:01:29
   Duration  5.51s (environment 91%, import 5%, tests 2%, transform 1%)
```

### P0.4 `npm run lint:ui`
```text

> lint:ui
> node scripts/lint-ui.mjs

lint:ui OK (32 archivos revisados)
```

### P0.4 `npm run build`
```text

> build
> vite build

[36mvite v6.4.6 [32mbuilding for production...[36m[39m
transforming...
[32mԣ�[39m 2890 modules transformed.
rendering chunks...
computing gzip size...
[2mpublic/build/[22m[32massets/instrument-sans-latin-ext-wght-normal-B5bTHO_g.woff2  [39m[1m[2m 11.14 kB[22m[1m[22m
[2mpublic/build/[22m[32massets/instrument-sans-latin-wght-normal-BbzFLZTg.woff2      [39m[1m[2m 30.09 kB[22m[1m[22m
[2mpublic/build/[22m[32mmanifest.json                                                [39m[1m[2m 33.96 kB[22m[1m[22m[2m ��� gzip:   3.41 kB[22m
[2mpublic/build/[22m[35massets/FilterBar-Ay5IjwGK.css                                [39m[1m[2m  0.16 kB[22m[1m[22m[2m ��� gzip:   0.14 kB[22m
[2mpublic/build/[22m[35massets/AppCard-tYvsKFOx.css                                  [39m[1m[2m  0.19 kB[22m[1m[22m[2m ��� gzip:   0.15 kB[22m
[2mpublic/build/[22m[35massets/ClienteRapidoModal-CGUsH5LY.css                       [39m[1m[2m  0.20 kB[22m[1m[22m[2m ��� gzip:   0.16 kB[22m
[2mpublic/build/[22m[35massets/Index-CNp9jVks.css                                    [39m[1m[2m  0.33 kB[22m[1m[22m[2m ��� gzip:   0.22 kB[22m
[2mpublic/build/[22m[35massets/Index-DO3LJduh.css                                    [39m[1m[2m  0.33 kB[22m[1m[22m[2m ��� gzip:   0.20 kB[22m
[2mpublic/build/[22m[35massets/Index-55gpWPJr.css                                    [39m[1m[2m  0.39 kB[22m[1m[22m[2m ��� gzip:   0.24 kB[22m
[2mpublic/build/[22m[35massets/AppField-CjsUTtN6.css                                 [39m[1m[2m  0.40 kB[22m[1m[22m[2m ��� gzip:   0.22 kB[22m
[2mpublic/build/[22m[35massets/Componentes-DzRMSMUz.css                              [39m[1m[2m  0.41 kB[22m[1m[22m[2m ��� gzip:   0.22 kB[22m
[2mpublic/build/[22m[35massets/AppCheckbox-DhCesX2e.css                              [39m[1m[2m  0.50 kB[22m[1m[22m[2m ��� gzip:   0.29 kB[22m
[2mpublic/build/[22m[35massets/AppRadioGroup-Dh2feT6q.css                            [39m[1m[2m  0.50 kB[22m[1m[22m[2m ��� gzip:   0.29 kB[22m
[2mpublic/build/[22m[35massets/Index-DsAshMFE.css                                    [39m[1m[2m  0.54 kB[22m[1m[22m[2m ��� gzip:   0.28 kB[22m
[2mpublic/build/[22m[35massets/Index-Q5ROtDj0.css                                    [39m[1m[2m  0.54 kB[22m[1m[22m[2m ��� gzip:   0.31 kB[22m
[2mpublic/build/[22m[35massets/Kardex-DrKBuBs8.css                                   [39m[1m[2m  0.57 kB[22m[1m[22m[2m ��� gzip:   0.29 kB[22m
[2mpublic/build/[22m[35massets/AppTextarea-D6aowGgt.css                              [39m[1m[2m  0.59 kB[22m[1m[22m[2m ��� gzip:   0.33 kB[22m
[2mpublic/build/[22m[35massets/Historial-lUqIIFIx.css                                [39m[1m[2m  0.69 kB[22m[1m[22m[2m ��� gzip:   0.33 kB[22m
[2mpublic/build/[22m[35massets/StatusBadge-CGloQQ-m.css                              [39m[1m[2m  0.73 kB[22m[1m[22m[2m ��� gzip:   0.29 kB[22m
[2mpublic/build/[22m[35massets/AppBadge-DooeEJrs.css                                 [39m[1m[2m  0.73 kB[22m[1m[22m[2m ��� gzip:   0.29 kB[22m
[2mpublic/build/[22m[35massets/AppTabs-DtroV6DJ.css                                  [39m[1m[2m  0.82 kB[22m[1m[22m[2m ��� gzip:   0.41 kB[22m
[2mpublic/build/[22m[35massets/Index-ehgnsM71.css                                    [39m[1m[2m  0.93 kB[22m[1m[22m[2m ��� gzip:   0.42 kB[22m
[2mpublic/build/[22m[35massets/AppTable-DXMyZC5g.css                                 [39m[1m[2m  0.99 kB[22m[1m[22m[2m ��� gzip:   0.43 kB[22m
[2mpublic/build/[22m[35massets/AppPagination-Ce5rwJ7a.css                            [39m[1m[2m  1.02 kB[22m[1m[22m[2m ��� gzip:   0.45 kB[22m
[2mpublic/build/[22m[35massets/AppSwitch-Dq0KeZuo.css                                [39m[1m[2m  1.04 kB[22m[1m[22m[2m ��� gzip:   0.43 kB[22m
[2mpublic/build/[22m[35massets/Index-BRhzMWSD.css                                    [39m[1m[2m  1.13 kB[22m[1m[22m[2m ��� gzip:   0.46 kB[22m
[2mpublic/build/[22m[35massets/Index-Bkq7o-SZ.css                                    [39m[1m[2m  1.15 kB[22m[1m[22m[2m ��� gzip:   0.53 kB[22m
[2mpublic/build/[22m[35massets/StatCard-DWscaU6Z.css                                 [39m[1m[2m  1.17 kB[22m[1m[22m[2m ��� gzip:   0.42 kB[22m
[2mpublic/build/[22m[35massets/Index-MyKcTIcV.css                                    [39m[1m[2m  1.18 kB[22m[1m[22m[2m ��� gzip:   0.52 kB[22m
[2mpublic/build/[22m[35massets/AppInput-CHyNaDJl.css                                 [39m[1m[2m  1.34 kB[22m[1m[22m[2m ��� gzip:   0.53 kB[22m
[2mpublic/build/[22m[35massets/Index-UQMXfDv4.css                                    [39m[1m[2m  1.42 kB[22m[1m[22m[2m ��� gzip:   0.54 kB[22m
[2mpublic/build/[22m[35massets/Index-D9Sabz45.css                                    [39m[1m[2m  1.44 kB[22m[1m[22m[2m ��� gzip:   0.57 kB[22m
[2mpublic/build/[22m[35massets/Index-4ZEyxuUa.css                                    [39m[1m[2m  1.49 kB[22m[1m[22m[2m ��� gzip:   0.54 kB[22m
[2mpublic/build/[22m[35massets/AppCombobox-DfmasuvM.css                              [39m[1m[2m  1.81 kB[22m[1m[22m[2m ��� gzip:   0.67 kB[22m
[2mpublic/build/[22m[35massets/Dashboard-BGRmnS3u.css                                [39m[1m[2m  1.84 kB[22m[1m[22m[2m ��� gzip:   0.61 kB[22m
[2mpublic/build/[22m[35massets/Login-DgQg_Z35.css                                    [39m[1m[2m  1.85 kB[22m[1m[22m[2m ��� gzip:   0.67 kB[22m
[2mpublic/build/[22m[35massets/Index-DUY0UFsE.css                                    [39m[1m[2m  1.99 kB[22m[1m[22m[2m ��� gzip:   0.72 kB[22m
[2mpublic/build/[22m[35massets/Index-WkZIS8h5.css                                    [39m[1m[2m  2.05 kB[22m[1m[22m[2m ��� gzip:   0.69 kB[22m
[2mpublic/build/[22m[35massets/Index-DUtkr0tu.css                                    [39m[1m[2m  2.14 kB[22m[1m[22m[2m ��� gzip:   0.68 kB[22m
[2mpublic/build/[22m[35massets/Index-xrEV_NxS.css                                    [39m[1m[2m  2.56 kB[22m[1m[22m[2m ��� gzip:   0.75 kB[22m
[2mpublic/build/[22m[35massets/Index-CIFK9SC7.css                                    [39m[1m[2m  2.92 kB[22m[1m[22m[2m ��� gzip:   0.89 kB[22m
[2mpublic/build/[22m[35massets/eventHandlers-CrMxyWQ1.css                            [39m[1m[2m  3.05 kB[22m[1m[22m[2m ��� gzip:   0.85 kB[22m
[2mpublic/build/[22m[35massets/Show-CfmMwsvw.css                                     [39m[1m[2m  3.67 kB[22m[1m[22m[2m ��� gzip:   1.13 kB[22m
[2mpublic/build/[22m[35massets/Index-DXTfcaV0.css                                    [39m[1m[2m  3.75 kB[22m[1m[22m[2m ��� gzip:   1.09 kB[22m
[2mpublic/build/[22m[35massets/Index-DIx_txPM.css                                    [39m[1m[2m  4.49 kB[22m[1m[22m[2m ��� gzip:   1.14 kB[22m
[2mpublic/build/[22m[35massets/ScannerModal-lnwjDpue.css                             [39m[1m[2m  6.18 kB[22m[1m[22m[2m ��� gzip:   1.58 kB[22m
[2mpublic/build/[22m[35massets/AppLayout-8z0El7hp.css                                [39m[1m[2m 15.98 kB[22m[1m[22m[2m ��� gzip:   3.19 kB[22m
[2mpublic/build/[22m[35massets/app-CrzhpedU.css                                      [39m[1m[2m 46.43 kB[22m[1m[22m[2m ��� gzip:   9.06 kB[22m
[2mpublic/build/[22m[35massets/app-BKh7aQc9.css                                      [39m[1m[2m 47.20 kB[22m[1m[22m[2m ��� gzip:   9.38 kB[22m
[2mpublic/build/[22m[36massets/_commonjsHelpers-CqkleIqs.js                          [39m[1m[2m  0.12 kB[22m[1m[22m[2m ��� gzip:   0.13 kB[22m
[2mpublic/build/[22m[36massets/minus-CyYffw1I.js                                     [39m[1m[2m  0.31 kB[22m[1m[22m[2m ��� gzip:   0.25 kB[22m
[2mpublic/build/[22m[36massets/check-BhhleQqg.js                                     [39m[1m[2m  0.31 kB[22m[1m[22m[2m ��� gzip:   0.25 kB[22m
[2mpublic/build/[22m[36massets/plus-BNBjH6c_.js                                      [39m[1m[2m  0.34 kB[22m[1m[22m[2m ��� gzip:   0.26 kB[22m
[2mpublic/build/[22m[36massets/arrow-left-CQsF8jFY.js                                [39m[1m[2m  0.36 kB[22m[1m[22m[2m ��� gzip:   0.28 kB[22m
[2mpublic/build/[22m[36massets/power-A4SBypYb.js                                     [39m[1m[2m  0.36 kB[22m[1m[22m[2m ��� gzip:   0.28 kB[22m
[2mpublic/build/[22m[36massets/circle-check-BXHhayPw.js                              [39m[1m[2m  0.36 kB[22m[1m[22m[2m ��� gzip:   0.28 kB[22m
[2mpublic/build/[22m[36massets/trending-up-jU_s_y_o.js                               [39m[1m[2m  0.37 kB[22m[1m[22m[2m ��� gzip:   0.28 kB[22m
[2mpublic/build/[22m[36massets/AppCard-CXg5U6JI.js                                   [39m[1m[2m  0.38 kB[22m[1m[22m[2m ��� gzip:   0.30 kB[22m
[2mpublic/build/[22m[36massets/download-Bd_3N_th.js                                  [39m[1m[2m  0.42 kB[22m[1m[22m[2m ��� gzip:   0.31 kB[22m
[2mpublic/build/[22m[36massets/history-sJH-zvse.js                                   [39m[1m[2m  0.43 kB[22m[1m[22m[2m ��� gzip:   0.31 kB[22m
[2mpublic/build/[22m[36massets/banknote-COq7tO_s.js                                  [39m[1m[2m  0.44 kB[22m[1m[22m[2m ��� gzip:   0.32 kB[22m
[2mpublic/build/[22m[36massets/FilterBar-DJO-dQCx.js                                 [39m[1m[2m  0.47 kB[22m[1m[22m[2m ��� gzip:   0.36 kB[22m
[2mpublic/build/[22m[36massets/pencil-BBHCtqgy.js                                    [39m[1m[2m  0.47 kB[22m[1m[22m[2m ��� gzip:   0.34 kB[22m
[2mpublic/build/[22m[36massets/AppBadge-BECV3DAH.js                                  [39m[1m[2m  0.50 kB[22m[1m[22m[2m ��� gzip:   0.33 kB[22m
[2mpublic/build/[22m[36massets/printer-Bcd07ZUv.js                                   [39m[1m[2m  0.51 kB[22m[1m[22m[2m ��� gzip:   0.35 kB[22m
[2mpublic/build/[22m[36massets/refresh-cw-DFWhE8-c.js                                [39m[1m[2m  0.51 kB[22m[1m[22m[2m ��� gzip:   0.34 kB[22m
[2mpublic/build/[22m[36massets/trash-2-BOd9-R7_.js                                   [39m[1m[2m  0.52 kB[22m[1m[22m[2m ��� gzip:   0.33 kB[22m
[2mpublic/build/[22m[36massets/StatusBadge-CfCc1sP-.js                               [39m[1m[2m  0.97 kB[22m[1m[22m[2m ��� gzip:   0.54 kB[22m
[2mpublic/build/[22m[36massets/StatCard-pNw1kE0-.js                                  [39m[1m[2m  0.98 kB[22m[1m[22m[2m ��� gzip:   0.55 kB[22m
[2mpublic/build/[22m[36massets/AppField-MGjvVAcd.js                                  [39m[1m[2m  1.07 kB[22m[1m[22m[2m ��� gzip:   0.57 kB[22m
[2mpublic/build/[22m[36massets/AppRadioGroup-D5lN6WNu.js                             [39m[1m[2m  1.17 kB[22m[1m[22m[2m ��� gzip:   0.66 kB[22m
[2mpublic/build/[22m[36massets/AppCheckbox-B5j2vhpA.js                               [39m[1m[2m  1.21 kB[22m[1m[22m[2m ��� gzip:   0.68 kB[22m
[2mpublic/build/[22m[36massets/AppSwitch-CNAjUYV0.js                                 [39m[1m[2m  1.27 kB[22m[1m[22m[2m ��� gzip:   0.72 kB[22m
[2mpublic/build/[22m[36massets/AppTextarea-CGFMdHIj.js                               [39m[1m[2m  1.51 kB[22m[1m[22m[2m ��� gzip:   0.77 kB[22m
[2mpublic/build/[22m[36massets/AppTabs-BrQwQQnh.js                                   [39m[1m[2m  1.90 kB[22m[1m[22m[2m ��� gzip:   1.00 kB[22m
[2mpublic/build/[22m[36massets/AppTable-CYwXxrgQ.js                                  [39m[1m[2m  2.03 kB[22m[1m[22m[2m ��� gzip:   1.00 kB[22m
[2mpublic/build/[22m[36massets/eventHandlers-D9C3Gf_z.js                             [39m[1m[2m  2.09 kB[22m[1m[22m[2m ��� gzip:   1.07 kB[22m
[2mpublic/build/[22m[36massets/AppInput-CDAqpWWE.js                                  [39m[1m[2m  2.37 kB[22m[1m[22m[2m ��� gzip:   1.08 kB[22m
[2mpublic/build/[22m[36massets/ClienteRapidoModal-DvXsXa36.js                        [39m[1m[2m  2.61 kB[22m[1m[22m[2m ��� gzip:   1.09 kB[22m
[2mpublic/build/[22m[36massets/_plugin-vue_export-helper-rrx4JoO_.js                 [39m[1m[2m  2.89 kB[22m[1m[22m[2m ��� gzip:   0.88 kB[22m
[2mpublic/build/[22m[36massets/AppPagination-D2BJ4Z3D.js                             [39m[1m[2m  3.11 kB[22m[1m[22m[2m ��� gzip:   1.23 kB[22m
[2mpublic/build/[22m[36massets/Kardex-AzqQGVEk.js                                    [39m[1m[2m  3.28 kB[22m[1m[22m[2m ��� gzip:   1.61 kB[22m
[2mpublic/build/[22m[36massets/Show-DqqshvBQ.js                                      [39m[1m[2m  3.48 kB[22m[1m[22m[2m ��� gzip:   1.75 kB[22m
[2mpublic/build/[22m[36massets/api-Cw8XjzwS.js                                       [39m[1m[2m  3.58 kB[22m[1m[22m[2m ��� gzip:   1.32 kB[22m
[2mpublic/build/[22m[36massets/Login-BuMY9ttz.js                                     [39m[1m[2m  3.76 kB[22m[1m[22m[2m ��� gzip:   1.69 kB[22m
[2mpublic/build/[22m[36massets/Index-B9MBBTzD.js                                     [39m[1m[2m  3.89 kB[22m[1m[22m[2m ��� gzip:   1.85 kB[22m
[2mpublic/build/[22m[36massets/Historial-Cn9uCedc.js                                 [39m[1m[2m  4.00 kB[22m[1m[22m[2m ��� gzip:   1.78 kB[22m
[2mpublic/build/[22m[36massets/Index-D-jqTW8y.js                                     [39m[1m[2m  4.28 kB[22m[1m[22m[2m ��� gzip:   1.81 kB[22m
[2mpublic/build/[22m[36massets/Dashboard-Dq90YbGv.js                                 [39m[1m[2m  5.18 kB[22m[1m[22m[2m ��� gzip:   2.20 kB[22m
[2mpublic/build/[22m[36massets/Index-D9Pl91MY.js                                     [39m[1m[2m  6.68 kB[22m[1m[22m[2m ��� gzip:   2.60 kB[22m
[2mpublic/build/[22m[36massets/Index-B2cOmYNE.js                                     [39m[1m[2m  7.09 kB[22m[1m[22m[2m ��� gzip:   2.71 kB[22m
[2mpublic/build/[22m[36massets/Index-BBKXX5-f.js                                     [39m[1m[2m  7.18 kB[22m[1m[22m[2m ��� gzip:   2.88 kB[22m
[2mpublic/build/[22m[36massets/app-DKbTzSI9.js                                       [39m[1m[2m  7.58 kB[22m[1m[22m[2m ��� gzip:   2.40 kB[22m
[2mpublic/build/[22m[36massets/AppCombobox-Ds5wl0zw.js                               [39m[1m[2m  7.85 kB[22m[1m[22m[2m ��� gzip:   3.20 kB[22m
[2mpublic/build/[22m[36massets/pos-BbMTvEvU.js                                       [39m[1m[2m  8.51 kB[22m[1m[22m[2m ��� gzip:   3.55 kB[22m
[2mpublic/build/[22m[36massets/Index-CufSv_sY.js                                     [39m[1m[2m  9.59 kB[22m[1m[22m[2m ��� gzip:   4.20 kB[22m
[2mpublic/build/[22m[36massets/Index-UHYcMrBR.js                                     [39m[1m[2m 10.01 kB[22m[1m[22m[2m ��� gzip:   3.85 kB[22m
[2mpublic/build/[22m[36massets/Index-BH5JKQbf.js                                     [39m[1m[2m 10.14 kB[22m[1m[22m[2m ��� gzip:   3.52 kB[22m
[2mpublic/build/[22m[36massets/Index-Ct9EQJAb.js                                     [39m[1m[2m 10.99 kB[22m[1m[22m[2m ��� gzip:   3.94 kB[22m
[2mpublic/build/[22m[36massets/Index-DjGFN9lX.js                                     [39m[1m[2m 11.03 kB[22m[1m[22m[2m ��� gzip:   3.77 kB[22m
[2mpublic/build/[22m[36massets/Componentes-BilOMpCl.js                               [39m[1m[2m 11.31 kB[22m[1m[22m[2m ��� gzip:   4.03 kB[22m
[2mpublic/build/[22m[36massets/Index-De2y81Gl.js                                     [39m[1m[2m 13.14 kB[22m[1m[22m[2m ��� gzip:   4.58 kB[22m
[2mpublic/build/[22m[36massets/Index-aApk2YWO.js                                     [39m[1m[2m 15.49 kB[22m[1m[22m[2m ��� gzip:   5.41 kB[22m
[2mpublic/build/[22m[36massets/Index-xYG8PZS9.js                                     [39m[1m[2m 15.55 kB[22m[1m[22m[2m ��� gzip:   4.77 kB[22m
[2mpublic/build/[22m[36massets/Index-Ql4vt0FZ.js                                     [39m[1m[2m 21.26 kB[22m[1m[22m[2m ��� gzip:   6.47 kB[22m
[2mpublic/build/[22m[36massets/Index-BgeO59BU.js                                     [39m[1m[2m 21.62 kB[22m[1m[22m[2m ��� gzip:   7.19 kB[22m
[2mpublic/build/[22m[36massets/ScannerModal-Diqt4PpA.js                              [39m[1m[2m 21.77 kB[22m[1m[22m[2m ��� gzip:   7.11 kB[22m
[2mpublic/build/[22m[36massets/Index-CsajDsRw.js                                     [39m[1m[2m 23.75 kB[22m[1m[22m[2m ��� gzip:   7.25 kB[22m
[2mpublic/build/[22m[36massets/browser-ChiR9Dcd.js                                   [39m[1m[2m 25.40 kB[22m[1m[22m[2m ��� gzip:   9.97 kB[22m
[2mpublic/build/[22m[36massets/Index-ByQxqwU5.js                                     [39m[1m[2m 28.18 kB[22m[1m[22m[2m ��� gzip:   7.69 kB[22m
[2mpublic/build/[22m[36massets/AppLayout-DbV15bJY.js                                 [39m[1m[2m 35.64 kB[22m[1m[22m[2m ��� gzip:  10.72 kB[22m
[2mpublic/build/[22m[36massets/Index-BzACAzvQ.js                                     [39m[1m[2m 39.29 kB[22m[1m[22m[2m ��� gzip:  10.34 kB[22m
[2mpublic/build/[22m[36massets/Index-Df9T4DYA.js                                     [39m[1m[2m 74.39 kB[22m[1m[22m[2m ��� gzip:  17.11 kB[22m
[2mpublic/build/[22m[36massets/vendor-charts-jz4Sf_DK.js                             [39m[1m[2m200.17 kB[22m[1m[22m[2m ��� gzip:  69.83 kB[22m
[2mpublic/build/[22m[36massets/vendor-vue-J_TT9OEX.js                                [39m[1m[2m211.41 kB[22m[1m[22m[2m ��� gzip:  72.15 kB[22m
[2mpublic/build/[22m[36massets/vendor-scanner-DNLLq16G.js                            [39m[1m[2m454.33 kB[22m[1m[22m[2m ��� gzip: 117.40 kB[22m
[32mԣ� built in 9.14s[39m
```


## Pruebas manuales pendientes (sección 4 del plan)

1. **Lector de códigos real:** 3 productos seguidos en Ventas → se agregan los 3, sin lista abierta.
2. **Balanza real:** 3 etiquetas seguidas → cada una se agrega una sola vez.
3. **Impresión:** ticket desde Facturas, ticket de cierre, una etiqueta y el afiche QR de Configuración → en la vista previa solo se ve el ticket/etiqueta/afiche, no la página completa.
4. **Cámara:** escanear un código con el botón “Escanear” de Ventas.

---

## Retest fix-lector

Rama **`fix-lector`**, commits `20d555c` (Ventas), `2d154fa` (Compras/Ajustes), `ba4b570` (resaltado) y `a93d8a2` (Productos).

| Prueba | Resultado | Evidencia | Detalle |
|---|---|---|---|
| P3.7 | **OK de navegación / dato bloquea agregado** | `Retest-P3.7-segundo.png` | ↓↓ resalta **Canasta Básica Familiar** (segundo). Al Enter, `validarStock` abre alerta nativa porque su stock en Centro es **0**; no se agrega. No es una regresión del fix de flechas. El test unitario verifica ↓+Enter = primera opción. |
| P3.8 | **OK** | `Retest-P3.8-lector.png` | Tres códigos seguidos, ticket Arroz + Gaseosa + Fideo, sin lista, input vacío. |
| P4 | **OK** | `Retest-P4-cambio.png`, `Retest-P4-venta.png` | **Venta 6 / SC-00006**: total 22,50, recibido 100, cambio 77,50, 3 ítems, turno 3. |
| P6.2 | **OK** | `Retest-P6.2-balanza.png` | Tres etiquetas seguidas: Queso **1,75 kg / Bs 35,00**, sin duplicados. |
| Compras 2 códigos | **OK** | `Retest-Compras-2-codigos.png` | Arroz + Gaseosa en la orden; input vacío. |
| Ajustes 2 códigos | **OK** | `Retest-Ajustes-2-codigos.png` | Arroz + Gaseosa en el conteo; input vacío. |
| P2 labels | **OK** | `labels-fix.json` | `Imagen (archivo)` ahora tiene `for/id = producto-imagen-file`; “Vista previa” ya no es `<label>`. |
| Suites | **OK** | — | `lint:ui` OK, build OK, **42 Vitest**, **80 PHPUnit (606 assertions)**. |

**Causa del cuelgue en P3.7:** el test automatizado no manejaba el `alert()` de stock; se agregó manejo de `Page.javascriptDialogOpening` en el script CDP. No se modificó la regla de stock.

**Datos nuevos:** venta **6 / SC-00006** en turno **3**. No se crearon otros registros.

**Limpieza:** se agregó `docs/pruebas/perfil-*/` a `.gitignore`. No se hizo merge ni se restauró el respaldo.
