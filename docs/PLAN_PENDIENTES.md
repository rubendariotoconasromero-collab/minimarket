# Plan de pendientes — Minimarket POS

> Hecho el 2026-12-11, después del rediseño (`docs/PLAN_MEJORA_UI.md`), los buscadores (`docs/PLAN_LIVESEARCH.md`), las pruebas (`docs/pruebas/`) y la rama `fix-lector`.
> Cada etapa dice **quién** la hace: **[Usuario]**, **[Modelo]** (el modelo que desarrolla) o **[Revisión]** (Claude revisa).
> No pasar a una etapa sin cerrar la anterior.

---

## Resumen del orden

| Etapa | Quién | Qué | Por qué en este orden |
|---|---|---|---|
| 0 | Usuario | Unir `fix-lector`, guardar `docs/pruebas` | Partir de un `main` con todo lo ya revisado. |
| 1 | Usuario | Tomar 4 decisiones (D1–D4) | El modelo las necesita para no improvisar. |
| 2 | Modelo → Revisión | **Riesgo de caja**: Enter exacto, balanza por PLU exacto, stock de paquetes | Son los únicos pendientes que pueden cobrar mal o impedir una venta. |
| 3 | Modelo → Revisión | Aviso de stock sin `alert()`, identidad visual, ajustes técnicos | Mejoras sin riesgo para el dinero. |
| 4 | Modelo → Revisión | Regresión completa con `docs/pruebas/PLAN_PRUEBAS.md` + pruebas nuevas | Confirmar que nada se rompió antes de usarlo. |
| 5 | Usuario | Unir, restaurar el respaldo, preparar datos reales | Dejar la base limpia para el uso real. |
| 6 | Usuario | Pruebas con aparatos reales | Lector, balanza, impresora y cámara no se pueden automatizar. |
| 7 | Usuario (opcional) | Entorno: dominio local y puerto | Comodidad; no afecta el sistema. |

---

## Etapa 0 — Dejar `main` al día **[Usuario]** (10 min)

1. Unir la rama revisada:
   ```
   git checkout main
   git merge fix-lector
   ```
2. Guardar la documentación de pruebas sin las capturas (≈10 MB):
   - Agregar al `.gitignore` la línea `/docs/pruebas/capturas/`.
   - `git add docs/pruebas docs/PLAN_PENDIENTES.md .gitignore` y `git commit -m "Docs: plan y resultados de pruebas, plan de pendientes"`.
3. **No restaurar el respaldo todavía**: las etapas 2–4 van a crear más datos de prueba; se restaura una sola vez en la Etapa 5.
4. Opcional, recomendado: crear un repositorio en GitHub/GitLab y hacer `git push` (hoy el proyecto no tiene remoto: todo está solo en esta PC).

---

## Etapa 1 — Decisiones **[Usuario]**

Responder antes de la Etapa 2. Entre paréntesis, la opción recomendada.

| # | Pregunta | Opciones | Recomendación |
|---|---|---|---|
| D1 | Al presionar **Enter** (lector o teclado) en Ventas, Compras y Ajustes, ¿qué se agrega? | **A)** Solo si el código coincide **exacto**; si el texto tiene letras y hay **un único** resultado, ese; si no, se abre la lista para elegir. **B)** Como hoy: siempre el primer resultado. | **A** |
| D2 | Etiqueta de balanza con un **PLU que no existe** exactamente | **A)** Aviso "PLU no registrado", no se agrega nada. **B)** Como hoy: se agrega el primer producto parecido. | **A** |
| D3 | Stock de los **paquetes** (Canasta Básica) | **A)** Calcularlo con sus componentes (cuántos paquetes completos se pueden armar). **B)** Dejar que el servidor valide y no validar en la caja. | **A** |
| D4 | **Identidad visual** | **A)** Usar el **nombre del negocio** y el **logo** que ya se configuran en Configuración (hoy solo salen en el ticket) en el menú, el login y el título de la pestaña. **B)** Dejar "Minimarket POS". Además: ¿cambiar el **color de marca** (hoy azul `#2563eb`)? Si sí, indicar el color. | **A**, color sin cambiar salvo que tengas uno definido |

---

## Etapa 2 — Riesgo de caja **[Modelo]**, luego **[Revisión]**

Rama `pendientes` desde `main`. Un commit por punto. Después de cada commit: `npm run lint:ui`, `npm run build`, `npm test`, `php artisan test`. **Detenerse al terminar la Etapa 2** para revisión.

### 2.1 Enter con coincidencia exacta (según D1)

Hoy `procesarCodigoProducto` (Ventas) y `procesarEnter` (Compras `ItemsCompraModal.vue`, Ajustes `Ajustes/Index.vue`) agregan `rows[0]` de una búsqueda aproximada (`LIKE`): un código mal leído puede agregar **otro producto**.

Con D1 = A:
1. Crear `resources/js/lib/resolverEnter.js` con una función pura y testeable:
   ```js
   // devuelve { tipo: 'producto', producto } | { tipo: 'lista' } | { tipo: 'no-encontrado' }
   export function resolverEnter(texto, resultados) { … }
   ```
   - Coincidencia exacta de `codigo_barras` (sin espacios) → ese producto.
   - Si el texto **es solo dígitos** y no hay exacto → `no-encontrado` (un código que no existe nunca agrega nada).
   - Si el texto tiene letras y hay **exactamente 1** resultado → ese producto.
   - Si hay varios → `lista`.
2. Usarla en las tres pantallas:
   - `producto` → la acción actual (`pos.seleccionarProducto`, `agregar`, `agregarProducto`).
   - `no-encontrado` → aviso "No se encontró: <texto>" (ya existe).
   - `lista` → volver a poner el texto en el buscador y **abrir la lista** con esos resultados para que el usuario elija. Agregar a `AppCombobox` un método expuesto `mostrarResultados(texto, resultados)` que haga eso **sin** volver a buscar.
3. La búsqueda que se usa en Enter debe pedir suficientes resultados para detectar el exacto (`limit: 15`).
4. Mantener la cola secuencial y `clear-on-submit` (el campo se vacía al instante; si el caso es `lista`, el texto vuelve al campo).
5. Tests (vitest): `resolverEnter` con cada caso; código inexistente de 12 dígitos que se parece a uno real → `no-encontrado`; "arroz" con 1 resultado → producto; "a" con varios → lista.

### 2.2 Balanza solo con PLU exacto (según D2)

En `resources/js/stores/pos.js`, `intentarBarcodeBalanza`:
`productos.find((p) => p.codigo_barras === pluClean || p.codigo_barras === pluRaw) || productos[0]`
→ quitar `|| productos[0]`. Si no hay exacto: `{ handled: true, error: 'Producto de báscula no registrado (PLU: …)' }` (el mensaje ya existe).
Test en `tests/js/pos-store.spec.js`: etiqueta con PLU inexistente y otro producto parecido en la búsqueda → no agrega nada y devuelve el error. **Es el único cambio permitido en `pos.js` en esta etapa.**

### 2.3 Stock de paquetes (según D3)

**Causa encontrada:** el servidor sí valida y descuenta los paquetes por sus componentes (`StockService::hayStockSuficiente`, `descontarParaVenta`), pero `Api/BusquedaController::productos` devuelve como `existencia` el stock guardado del paquete en `producto_sucursal` (siempre 0 para paquetes). La caja valida con ese 0 (`validarStock` en `pos.js`) y **bloquea la venta** antes de llegar al servidor.

Con D3 = A:
1. `app/Domain/Stock/StockService.php`: nuevo método público `disponibleParaVenta(Producto $producto, int $sucursalId): float`.
   - Producto normal → su stock actual.
   - Paquete con componentes → `min(floor(stock_componente / cantidad_por_paquete))` sobre todos los componentes (reutilizar `acumularNecesidades` con cantidad 1).
   - Paquete sin componentes → su stock guardado (comportamiento actual).
2. `Api/BusquedaController`: para `tipo_venta = 'paquete'`, `existencia` = `disponibleParaVenta`. Revisar si `show` y la caché offline (`lib/db.js` guarda lo que devuelve la API) reciben el mismo valor.
3. Pantallas que muestran stock (Inventario, Productos, POS): si es paquete, mostrar el disponible calculado con la nota "según componentes" (sin escribirlo en la BD).
4. Tests PHP (`tests/Feature`): con Arroz 10, Aceite 4, Fideo 9 y una Canasta de 1 de cada uno → `existencia` de la Canasta = **4**; vender 1 Canasta descuenta 1 de cada componente; con Aceite 0 → existencia 0 y la venta se rechaza.

**→ Detenerse y avisar para revisión.**

---

## Etapa 3 — Mejoras sin riesgo **[Modelo]**, luego **[Revisión]**

Misma rama. Un commit por punto. **Detenerse al terminar.**

### 3.1 Aviso de stock sin `alert()`
`validarStock` en `stores/pos.js` usa `alert()` nativo (bloquea la pantalla y no respeta el diseño). Cambiarlo por `useUiStore().warning(...)` con el mismo texto. La regla (devolver `false`) no cambia.
Extender `scripts/lint-ui.mjs` para que también revise `resources/js/stores` y `resources/js/lib` (solo las reglas `confirm/alert/prompt`).

### 3.2 Identidad visual (según D4)
Con D4 = A:
1. `HandleInertiaRequests`: compartir `negocio: { nombre, logo }` desde la configuración de la sucursal actual (`nombre_negocio`, `ticket_logo`); para el login (sin sesión), la de la primera sucursal activa. Valores por defecto: "Minimarket POS" y sin logo.
2. Usarlo en: la marca del menú lateral (`AppLayout.vue`), el login (`Auth/Login.vue`) y el `<title>` (`app.blade.php` o el título de Inertia: "Página · Nombre del negocio").
3. Si hay logo, mostrarlo en lugar del icono del carrito (tamaño fijo, `object-fit: contain`); si no, el icono actual.
4. Si D4 incluye un color: cambiar `--brand`, `--brand-hover`, `--brand-solid`, `--brand-text` y `--brand-soft` en **ambos temas** de `app.css`, verificando contraste ≥ 4.5:1 (documentarlo en el comentario de contraste).
5. Test PHP: el prop `negocio` existe con sesión y sin sesión.

### 3.3 Ajustes técnicos
1. Reemplazar `lucide-vue-next` (obsoleto) por `@lucide/vue`: cambiar los imports en todo `resources/js`, quitar el paquete viejo y verificar que todos los iconos se vean (página `/dev/componentes` y el menú).
2. Mover `PLAN_MEJORA_UI.md` y `PLAN_LIVESEARCH.md` de la raíz a `docs/` (con `git mv`) y actualizar las referencias en `docs/ui-despues/RESUMEN.md`.

**→ Detenerse y avisar para revisión.**

---

## Etapa 4 — Regresión completa **[Modelo]**, luego **[Revisión]**

1. Ejecutar de nuevo **todo** `docs/pruebas/PLAN_PRUEBAS.md` (P0–P12), con estas diferencias:
   - P0.1: hacer un **segundo** respaldo `minimarket_laravel_antes_regresion.sql` (no sobrescribir el primero).
   - P3.7: ↓↓ elige el **segundo**; usar un producto con stock (si la Canasta ya tiene stock por 2.3, puede ser ella).
   - P6.3: un PLU inexistente debe mostrar el aviso y **no** agregar nada (D2).
2. Pruebas nuevas:
   - **R1** Ventas: escanear un código de 12 dígitos que no existe (p. ej. `775000000099`) → aviso, nada agregado.
   - **R2** Ventas: escribir `arroz` + Enter → se agrega Arroz (único resultado). Escribir `a` + Enter → se abre la lista y no se agrega nada.
   - **R3** Ventas: vender 1 **Canasta Básica Familiar** → se cobra; el stock de Arroz, Aceite y Fideo baja 1 cada uno.
   - **R4** Ventas: agregar más unidades que el stock → aparece el **aviso** del sistema (no un `alert()` del navegador).
   - **R5** Menú, login y pestaña muestran el nombre del negocio configurado; cambiarlo en Configuración → se actualiza.
   - **R6** Compras y Ajustes: lo mismo que R1 y R2.
3. Escribir los resultados en `docs/pruebas/RESULTADOS-regresion.md` (mismo formato que `RESULTADOS.md`), con capturas en `docs/pruebas/capturas/regresion/` y la lista de "Datos creados".
4. No hacer merge ni restaurar respaldos. Avisar para revisión.

---

## Etapa 5 — Dejar el sistema listo **[Usuario]**

Solo después de que la revisión de la Etapa 4 esté aprobada.

1. Unir: `git checkout main` y `git merge pendientes`. Si hay remoto, `git push`.
2. Restaurar la base al estado anterior a todas las pruebas:
   ```
   mysql -u root --default-character-set=utf8mb4 minimarket_laravel -e "source storage/app/private/backups/minimarket_laravel_antes_pruebas_utf8.sql"
   ```
   > Usar el archivo **`_utf8`**: el respaldo original se generó con `>` en PowerShell, que lo guardó en UTF-16 y dañó los acentos. La copia `_utf8` es la versión reparada (verificada). Este comando funciona igual en PowerShell y en CMD.
3. Ejecutar **obligatoriamente** `php artisan storage:link` después de instalar o restaurar. Sin ese enlace, los logos guardados en `/storage/...` devuelven 404 (el menú y el login muestran el icono del carrito como respaldo).
4. En Configuración: cargar el nombre del negocio, el logo y los datos reales. Revisar en **Báscula** el prefijo y el tipo de etiqueta (precio o peso) que imprime tu balanza.
5. Crear (o revisar) los productos que se pesan, con su **PLU exacto** como código, porque desde la Etapa 2 ya no se aceptan PLU aproximados.

---

## Etapa 6 — Pruebas con aparatos reales **[Usuario]**

Marcar cada una y anotar cualquier problema:

- [ ] **Lector**: 3 productos seguidos en Ventas → se agregan los 3, campo vacío, sin lista abierta.
- [ ] **Lector**: escanear y presionar Enter otra vez → no se agrega nada de más.
- [ ] **Lector**: un código que no existe → aviso, nada agregado.
- [ ] **Lector en Compras** (Nueva orden) y en **Ajustes**: 2 productos seguidos → se agregan los 2.
- [ ] **Balanza**: 3 etiquetas seguidas → cada una una sola vez, con el peso/importe correcto.
- [ ] **Balanza**: una etiqueta de un producto sin PLU cargado → aviso "PLU no registrado".
- [ ] **Impresora**: ticket de venta, ticket de cierre, una etiqueta y el afiche QR → solo se imprime el ticket/etiqueta/afiche.
- [ ] **Cámara**: botón "Escanear" en Ventas.
- [ ] **Una jornada corta real**: abrir caja, 5–10 ventas, una devolución, cerrar caja con arqueo.

---

## Etapa 7 — Entorno local (opcional) **[Usuario]**

El puerto 8000 lo usa otro proyecto y la ruta `localhost/minimarket/laravel-app/public` carga sin estilos (busca los archivos en `/build/`). Dos opciones:
- **Dominio de Laragon**: Laragon crea hosts virtuales `*.test` por carpeta de `www`, pero el de `minimarket` apuntaría a `www\minimarket` y no a `laravel-app\public`. Crear o editar el host virtual de Apache de Laragon (archivos en `C:\laragon\etc\apache2\sites-enabled\`) para que `minimarket.test` tenga `DocumentRoot` en `C:\laragon\www\minimarket\laravel-app\public`, recargar Apache y poner `APP_URL=http://minimarket.test` en `.env`.
- **Puerto fijo**: usar siempre `php artisan serve --port=8001` y poner `APP_URL=http://127.0.0.1:8001` en `.env`.
