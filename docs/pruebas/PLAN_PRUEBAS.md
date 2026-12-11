# Plan de pruebas — Minimarket POS (rediseño UI + buscadores)

> Para el modelo que ejecutará las pruebas. Proyecto: `C:\laragon\www\minimarket\laravel-app`, rama `main`.
> Objetivo: verificar que **todo sigue funcionando** después del rediseño (`docs/PLAN_MEJORA_UI.md`) y de los buscadores (`docs/PLAN_LIVESEARCH.md`).
> Al terminar, otro revisor (Claude) leerá los resultados: la evidencia tiene que permitir comprobar cada punto sin repetir la prueba.

---

## 0. Reglas

1. **No modificar código** durante las pruebas (ni `resources/`, ni `app/`, ni `routes/`). Si algo falla: anotarlo con pasos, captura, errores de consola y consulta a la BD, y **seguir con la siguiente prueba**. Las correcciones se planifican después.
2. **Respaldo primero** (prueba P0.1). No borrar ni restaurar nada sin que el usuario lo pida.
3. Trabajar solo en **Sucursal Centro** con el usuario **`demo` / `demo`** (admin) salvo donde la prueba diga otra cosa. PIN administrativo de los datos demo: `1234`.
4. Anotar los **IDs de todo lo que se crea** (ventas, turno de caja, producto, devolución) en la sección "Datos creados" de los resultados, para poder limpiarlos.
5. **No hacer commit.** Dejar los archivos de resultados en `docs/pruebas/` para revisión.
6. La impresión física y los aparatos reales (lector, balanza, impresora) los prueba el usuario (sección 4). Aquí el lector y la balanza se **simulan escribiendo el código y Enter**, que es lo que hacen esos aparatos.

## 1. Entregables

- `docs/pruebas/RESULTADOS.md` con:
  - tabla resumen: `ID | Prueba | Resultado (OK / FALLA / NO EJECUTADA) | Evidencia | Notas`;
  - por cada FALLA: pasos exactos, qué se esperaba, qué pasó, captura, consola y consulta SQL;
  - sección **"Datos creados"** con los IDs;
  - salida completa de los comandos de la sección P0.
- `docs/pruebas/capturas/` con las capturas, nombradas `P<id>-<descripcion>.png` (p. ej. `P3.1-ventas-al-entrar.png`).

## 2. Herramientas

- **Navegador automatizado** (Playwright con Edge instalado, `channel: 'msedge'`, o el que tengas disponible). Guardar el script usado en `docs/pruebas/e2e/` para poder repetirlo.
  - Registrar **todos los mensajes de consola de tipo error** y las respuestas HTTP ≥ 400 de cada prueba.
  - Escribir como lo haría un lector de códigos: `page.keyboard.type(codigo, { delay: 0 })` seguido de `Enter` inmediato.
- **Base de datos**: verificar con `php artisan tinker --execute="..."` o con el cliente `mysql` de Laragon. Pegar la consulta **y** su resultado en la evidencia.
  Tablas útiles: `ventas` (`id, folio, sucursal_id, metodo_pago, total, pago_recibido, cambio, estado, caja_turno_id`), `venta_items` (`venta_id, producto_id, cantidad, precio_unitario, importe`), `producto_sucursal` (`producto_id, sucursal_id, stock`), `devoluciones`, `caja_turnos` (`estado, fondo_inicial, efectivo_esperado, efectivo_real, diferencia`).
- Para comprobar si una lista desplegable está abierta: existe un elemento `[role="listbox"]` visible.

---

## 3. Pruebas

### P0 — Preparación

| ID | Paso | Resultado esperado |
|---|---|---|
| P0.1 | Respaldo: `mkdir storage\app\private\backups` y `mysqldump -u root --default-character-set=utf8mb4 --result-file=storage\app\private\backups\minimarket_laravel_antes_pruebas.sql minimarket_laravel` (usar `--result-file`, **no** `>`: en PowerShell `>` guarda en UTF-16 y daña los acentos) (en la terminal de Laragon). | Archivo creado y de tamaño > 0. `storage/app` ya está ignorado por git: confirmar con `git status` que no aparece. Anotar en RESULTADOS el comando para restaurar: `mysql -u root --default-character-set=utf8mb4 minimarket_laravel -e "source storage/app/private/backups/minimarket_laravel_antes_pruebas.sql"`. |
| P0.2 | `php artisan test` | **80** tests pasan (78 de antes + 2 de `CierreCajaTest`). Pegar la salida completa. |
| P0.3 | `npm test` | **39** tests pasan. |
| P0.4 | `npm run lint:ui` y `npm run build` | Ambos sin errores. |
| P0.5 | `php artisan serve --port=8001` (el 8000 lo usa otro proyecto) y dejarlo corriendo. | `http://127.0.0.1:8001/login` responde 200. |
| P0.6 | Estado inicial: anotar el stock en Sucursal Centro de Arroz (`775000000001`), Gaseosa (`775000000003`), Fideo (`775000000016`) y Pollo (`775000000011`), y si hay un turno de caja abierto para `demo`. | Valores anotados para comparar después. |

### P1 — Login y caja

| ID | Paso | Resultado esperado |
|---|---|---|
| P1.1 | Abrir `/login`. | Se ven las credenciales demo (entorno local). Sin errores de consola. |
| P1.2 | Entrar con `demo` / `demo`. | Redirige al Dashboard; la barra superior muestra "Sucursal Centro". |
| P1.3 | Si no hay caja abierta: ir a **Cierre de Caja**, fondo inicial `250`, abrir. | Mensaje de éxito; en BD un `caja_turnos` con `estado = 'abierta'`. Anotar su `id`. |

### P2 — Producto de prueba para la balanza (Productos)

| ID | Paso | Resultado esperado |
|---|---|---|
| P2.1 | **Productos → + Nuevo**. Descripción `Queso balanza PRUEBA`, código `00099`, tipo de venta **granel**, costo `15`, venta `20`, usa inventario sí, existencia `10`. Guardar. | Se cierra el modal, aparece en la lista. En BD: `productos.codigo_barras = '00099'`, `tipo_venta = 'granel'`, `producto_sucursal.stock = 10` en Centro. Anotar el `id`. Comprobar que la etiqueta de cada campo está asociada (clic en la etiqueta enfoca el campo). |

### P3 — Buscador de Ventas

| ID | Paso | Resultado esperado |
|---|---|---|
| P3.1 | Ir a **Ventas** y esperar 1 s. | **No** hay `[role="listbox"]` visible. El foco está en `#buscarProducto`. |
| P3.2 | Escribir `a`. Esperar resultados. Presionar **Escape**. | Se abre la lista con resultados; Escape la cierra. El texto sigue escrito. |
| P3.3 | Escribir de nuevo para abrirla y hacer **clic en la tarjeta "Ticket actual"**. | La lista se cierra con un solo clic. |
| P3.4 | Abrirla de nuevo y presionar **Tab**. | La lista se cierra. |
| P3.5 | Vaciar el campo con Backspace. | No queda lista abierta (ni "Sin resultados"). |
| P3.6 | Hacer clic en el campo vacío. | **No** se abre ninguna lista. |
| P3.7 | Escribir `ar`, **↓**, **↓**, **Enter**. | Se agrega al ticket el **segundo** resultado de la lista; la lista queda cerrada y el foco sigue en el buscador. Anotar qué producto era. Vaciar el ticket después (botón "Vaciar ticket" → confirmar). |
| P3.8 | **Lector simulado:** con el campo vacío, escribir sin pausa `775000000001` + Enter, luego `775000000003` + Enter, luego `775000000016` + Enter (sin esperar entre códigos). Esperar 2 s. | El ticket tiene **exactamente** Arroz ×1, Gaseosa ×1, Fideo ×1. **No** queda lista abierta en ningún momento posterior (verificar a los 2 s). |

### P4 — Venta en efectivo

| ID | Paso | Resultado esperado |
|---|---|---|
| P4.1 | Con el ticket de P3.8 (Arroz 7,50 + Gaseosa 9,00 + Fideo 6,00), presionar **F12**. | Se abre "Cobrar" con total **Bs 22,50**. |
| P4.2 | Efectivo, pago recibido `100`. | Cambio mostrado **Bs 77,50**. |
| P4.3 | Confirmar cobro. | Mensaje de venta exitosa, ticket vacío. En BD: nueva `ventas` con `total = 22.50`, `pago_recibido = 100`, `cambio = 77.50`, `estado` completada, `caja_turno_id` = turno de P1.3, 3 `venta_items`. Stock de Arroz, Gaseosa y Fideo en Centro **bajó 1** respecto de P0.6. Anotar el `id` de la venta. |

### P5 — Granel (modal de cantidad)

| ID | Paso | Resultado esperado |
|---|---|---|
| P5.1 | Buscar `Pollo` y elegir **Pollo entero 1 kg** (granel, Bs 21/kg). | Se abre el modal de cantidad con cantidad 1 e importe 21,00. |
| P5.2 | Cambiar la cantidad a `0.5` (escribiéndola). | El importe se actualiza **al escribir** a **10,50**. |
| P5.3 | Cambiar el importe a `10` (escribiéndolo) y aceptar. | En el ticket: Pollo, cantidad **0,5**, precio unitario **20,00**, importe **10,00**. (El importe ajusta el precio, no la cantidad: es la lógica existente.) |
| P5.4 | Cobrar en efectivo con pago exacto `10`. | Venta registrada. En BD: `venta_items.cantidad = 0.5`, `precio_unitario = 20`, `importe = 10`. Stock de Pollo en Centro bajó **0,5**. Anotar el `id`. |

### P6 — Balanza simulada (producto de P2)

Configuración demo: prefijo `20`, tipo **precio** (el valor de la etiqueta son centavos). Formato: `20` + PLU de 5 dígitos + valor de 5 dígitos + 1 dígito control = 13 caracteres.

| ID | Paso | Resultado esperado |
|---|---|---|
| P6.1 | En Ventas, con el ticket vacío, escribir sin pausa `2000099010000` + Enter (Bs 10,00). | Se agrega **Queso balanza PRUEBA**, cantidad **0,5** kg (10 / 20), una sola vez. Sin lista abierta. |
| P6.2 | Sin esperar, escribir `2000099020000` + Enter (Bs 20,00) y luego `2000099005000` + Enter (Bs 5,00). Esperar 2 s. | El Queso suma en total **1,75 kg** e importe **Bs 35,00** (0,5 + 1 + 0,25). **Ningún código se agregó dos veces.** Anotar si quedaron en 1 o en 3 líneas. |
| P6.3 | Escribir `2000098010000` + Enter (PLU que no existe). | Aviso "Producto de báscula no registrado" (o se agrega un producto distinto: si pasa eso, anotarlo como hallazgo; es el pendiente conocido de "Enter con búsqueda aproximada"). |
| P6.4 | Vaciar el ticket (no cobrar). | Ticket vacío. |

### P7 — QR, devolución y cancelación

| ID | Paso | Resultado esperado |
|---|---|---|
| P7.1 | Agregar Detergente (`775000000006`, Bs 18). F12 → método **QR** → "Simular pago (demo local)" → confirmar. | Venta registrada con `metodo_pago` QR (o `pago_qr = 18`). Anotar `id`. |
| P7.2 | En **Ventas del día**, abrir el **Detalle** de la venta de P4.3 y devolver **1 Arroz** con motivo `prueba`. | Mensaje de éxito. En BD: nueva fila en `devoluciones` para esa venta, cantidad 1. Stock de Arroz **subió 1**. |
| P7.3 | Abrir el detalle de la venta de P7.1 y **cancelar la venta completa** (como `demo` es admin, el PIN puede quedar vacío). | Venta en `estado` cancelada; stock de Detergente vuelve al valor anterior a P7.1. |
| P7.4 | *(Opcional)* Repetir P7.3 entrando como cajero **`elias` / `elias`**: crear una venta pequeña con ese usuario (si pide abrir caja, abrirla con fondo `250` y anotar el turno), intentar cancelarla con PIN incorrecto `0000` y luego con `1234`. | Con `0000`: error visible y la venta sigue activa. Con `1234`: se cancela. Volver a entrar como `demo` después. |

### P8 — Cierre de caja (corrección reciente)

| ID | Paso | Resultado esperado |
|---|---|---|
| P8.1 | Ir a **Cierre de Caja**. Anotar "Efectivo esperado". | Se ve el resumen del turno con las tarjetas (esperado, contado, diferencia). |
| P8.2 | En el arqueo, cargar billetes/monedas para que el contado sea el esperado **menos 5 Bs**. | "Contado" y "Diferencia" se actualizan **al escribir**; la diferencia muestra **-5,00** en rojo. |
| P8.3 | Cerrar caja → confirmar en el diálogo. | Redirige al historial con el cierre. En BD: `caja_turnos.estado = 'cerrada'`, `efectivo_real` = contado ingresado, `diferencia = -5`. **Esta es la prueba más importante: antes de la corrección este paso fallaba sin mensaje.** |
| P8.4 | Abrir de nuevo la caja con fondo `250` para las pruebas siguientes. | Turno nuevo abierto. Anotar `id`. |

### P9 — Buscadores en el resto de pantallas

Para **cada** buscador: (a) al entrar a la pantalla no hay lista abierta; (b) clic en el campo vacío no abre nada; (c) escribir abre la lista; (d) Escape la cierra; (e) clic afuera la cierra; (f) elegir un resultado hace lo esperado y la lista no se reabre sola a los 2 s.

| ID | Pantalla / buscador | Al elegir debe… |
|---|---|---|
| P9.1 | **POS Visual** → Cliente | Asignar el cliente al ticket ("Maria Lopez"). |
| P9.2 | **Cotizaciones** → Producto | Agregar el producto a la cotización. |
| P9.3 | **Cotizaciones** → Cliente | Elegir "Maria Lopez". Luego borrar y escribir `Cliente inventado` sin elegir: debe quedar como texto libre. **No guardar** la cotización. |
| P9.4 | **Compras** → Nueva orden (modal) → Producto | Agregar el producto a la orden. **Escape dentro del modal: la primera vez cierra solo la lista, la segunda cierra el modal.** No guardar. |
| P9.5 | **Ajustes de inventario** → Producto | Agregar la fila de conteo. No procesar el ajuste. |
| P9.6 | **Traslados** → Producto | Agregar el producto al traslado. No guardar. |
| P9.7 | **Bajas** → Baja comercial → Producto | Seleccionar el producto; el nombre queda escrito en el campo. No registrar la baja. |
| P9.8 | **Bajas** → modal de baja → Producto | Igual que P9.7, dentro del modal (probar también el doble Escape). No registrar. |
| P9.9 | **Etiquetas** → Producto | Seleccionar el producto; aparece la vista previa de la etiqueta con el nombre escrito en el campo. No imprimir. |

### P10 — Navegación, sucursal y tema

| ID | Paso | Resultado esperado |
|---|---|---|
| P10.1 | Cambiar la sucursal en la barra superior a **Sucursal Norte**. | La barra muestra "Sucursal Norte"; en Inventario el stock de Arroz es el de Norte (distinto al de Centro). Volver a **Sucursal Centro**. |
| P10.2 | Atajos: desde el Dashboard (sin foco en un campo) presionar F1, F4, F5, F9. | Navegan a Ventas, Productos, Inventario y Reportes. |
| P10.3 | Contraer el menú lateral y recargar. | Sigue contraído; al pasar el mouse por un ítem se ve su nombre. Expandir de nuevo. |
| P10.4 | Cambiar a **tema claro**, recargar la página. | Se mantiene claro **sin parpadeo oscuro** al cargar. Recorrer Dashboard, Ventas, Productos, Configuración: ningún bloque oscuro sobrante. Captura de cada una. |
| P10.5 | En tema claro ir a **Reportes**; pasar el mouse sobre un gráfico. Cambiar a oscuro **sin recargar**. | Los gráficos cambian de colores al cambiar el tema; el tooltip se lee en ambos temas. Capturas de los dos. |
| P10.6 | Recorrer **todas** las páginas del menú. | Ningún error de consola ni respuesta HTTP ≥ 400. Listar cualquier excepción. |

### P11 — Celular (390 × 844) y tablet (768 × 1024)

| ID | Paso | Resultado esperado |
|---|---|---|
| P11.1 | En 390 px abrir el menú con el botón hamburguesa. | Se abre el cajón; tiene el selector de sucursal; se cierra con Escape, con la X y tocando el fondo. Con el cajón cerrado, Tab no recorre los enlaces del menú. |
| P11.2 | En 390 px y 768 px revisar Ventas, POS, Productos, Inventario, Reportes y Cierre. | `document.documentElement.scrollWidth <= window.innerWidth` en todas (sin scroll horizontal de página). Captura de cada una. |
| P11.3 | En 390 px, Ventas: abrir el buscador y tocar fuera. | La lista se cierra. |

### P12 — Pantalla del cliente

| ID | Paso | Resultado esperado |
|---|---|---|
| P12.1 | En POS Visual, botón "Pantalla Cliente" (abre otra ventana/pestaña). Agregar un producto al ticket. | La pantalla del cliente muestra el producto y el total en grande, en tema oscuro, sin controles. Captura a 1366 × 768. |

---

## 4. Pruebas que hace el usuario (no automatizables)

Copiarlas al final de `RESULTADOS.md` como lista de verificación pendiente:

1. **Lector de códigos real:** 3 productos seguidos en Ventas → se agregan los 3, sin lista abierta.
2. **Balanza real:** 3 etiquetas seguidas → cada una se agrega **una sola vez**.
3. **Impresión:** ticket desde Facturas, ticket de cierre, una etiqueta y el afiche QR de Configuración → en la vista previa solo se ve el ticket/etiqueta/afiche, no la página completa.
4. **Cámara:** escanear un código con el botón "Escanear" de Ventas.

## 5. Al terminar

- Dejar el servidor detenido.
- **No restaurar el respaldo**: el usuario decide si limpia los datos de prueba (con el respaldo de P0.1 o borrando los IDs anotados).
- Avisar que `docs/pruebas/RESULTADOS.md` está listo para revisión.
