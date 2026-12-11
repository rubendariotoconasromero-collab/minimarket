# Plan: buscadores con lista desplegable (live search) — Minimarket POS

> Para el modelo que lo ejecutará. Proyecto: `C:\laragon\www\minimarket\laravel-app`, rama `mejora-ui` (o una rama nueva `livesearch` creada desde ella).
> Diagnóstico hecho sobre el commit `e354ce4` (2026-12-11).

---

## 0. Reglas (las mismas del rediseño)

1. **No cambiar lógica de negocio**: ni controladores, ni rutas, ni `stores/pos.js`, ni `lib/api.js` / `lib/db.js`, ni lo que hace cada página al **elegir** un resultado (agregar al ticket, asignar cliente, etc.). Solo cambia **cuándo se abre, cuándo se cierra y cómo se navega** la lista.
2. Mantener `id="buscarProducto"` en Ventas, el Enter del lector de códigos, la balanza (`pos.intentarBarcodeBalanza`), F12 y el resto de atajos.
3. Un commit por paso. Después de cada uno: `npm run lint:ui`, `npm run build`, `npm test` y `php artisan test` en verde.
4. Nada de librerías nuevas ni CDN.

---

## 1. Diagnóstico

### 1.1 Inventario (10 buscadores, todos hechos a mano)

`AppCombobox` existe en `Components/ui` con tests, pero **ninguna pantalla lo usa**. Cada página tiene su propio `<div v-if="mostrarResultados" class="resultados">` con estado y CSS propios.

| # | Pantalla / archivo | Busca | Se abre con | Se cierra solo al… |
|---|---|---|---|---|
| 1 | `Pages/Ventas/Index.vue` (l. ~350) | Producto | escribir **y al enfocar** (`@focus="buscar"`) | elegir un resultado |
| 2 | `Pages/Pos/Index.vue` (l. ~218) | Cliente | escribir | elegir un resultado |
| 3 | `Pages/Cotizaciones/Index.vue` (l. ~239) | Producto | escribir | elegir un resultado |
| 4 | `Pages/Cotizaciones/Index.vue` (l. ~291) | Cliente (admite texto libre) | escribir | elegir un resultado |
| 5 | `Components/compras/ItemsCompraModal.vue` (l. ~101) | Producto (dentro de modal) | escribir | elegir un resultado |
| 6 | `Pages/Ajustes/Index.vue` (l. ~157) | Producto | escribir **y al enfocar** (`@focus="buscarProductos"`) | elegir un resultado |
| 7 | `Pages/Traslados/Index.vue` (l. ~153) | Producto | escribir | elegir un resultado |
| 8 | `Pages/Bajas/Index.vue` (l. ~157) | Producto (baja comercial) | escribir | elegir un resultado |
| 9 | `Pages/Bajas/Index.vue` (l. ~226) | Producto (modal baja genérica, usa `resultadosModal.length` como bandera) | escribir | elegir un resultado |
| 10 | `Pages/Etiquetas/Index.vue` (l. ~110) | Producto | escribir | elegir un resultado |

Fuera de alcance (no son desplegables, son listas fijas dentro de un modal): "Asignar cliente" y "Cargar cotización" en Ventas. No tocarlas.

### 1.2 Causas

| # | Problema | Dónde | Efecto para el usuario |
|---|---|---|---|
| C1 | **Ningún buscador se cierra** con clic/toque afuera, con Escape, ni al salir con Tab. Solo se cierran al elegir un resultado. | Los 10 | "Cuesta cerrarlos": la lista tapa el ticket, las tablas y los botones hasta que se elige algo. |
| C2 | **Ventas se abre sola al entrar.** En `onMounted` se hace `setTimeout(() => getElementById('buscarProducto').focus(), 300)`; el input tiene `@focus="buscar"`; `buscar()` llama a `buscarProductos('')` y la API **devuelve productos con la consulta vacía**, así que la lista aparece abierta (captura del usuario). | Ventas (1) | Al entrar al módulo ya hay una lista tapando la pantalla. |
| C3 | **Se abre al enfocar con el campo vacío.** Mismo patrón `@focus` → búsqueda vacía. | Ventas (1), Ajustes (6) | Basta un clic en el campo para que aparezca una lista que nadie pidió. |
| C4 | **Se reabre sola después de elegir o escanear.** La búsqueda espera 220 ms (debounce). Si el usuario elige un resultado o el lector envía Enter antes de que venza ese temporizador, el temporizador **no se cancela**: dispara la búsqueda (a veces con el texto ya vacío) y `mostrarResultados = true` vuelve a abrir la lista. | Los 10 (en Ventas es el caso más frecuente, por el lector de códigos) | Tras escanear un producto la lista reaparece y hay que cerrarla de nuevo… pero no hay forma de cerrarla (C1). |
| C5 | **Respuestas desordenadas.** Si el usuario escribe rápido, una respuesta lenta de una búsqueda vieja puede llegar después de la nueva y pisar los resultados. | Los 10 | Resultados que no corresponden a lo escrito. |
| C6 | **Sin teclado.** No hay ↑/↓, no se resalta opción, Enter no elige una opción marcada. | Los 10 | El cajero tiene que usar el mouse. |
| C7 | **Se abre con la consulta vacía.** Varios abren la lista con "Sin resultados" o con todo el catálogo al borrar el texto. | Varios | Ruido visual. |
| C8 | **Inconsistencia**: 10 implementaciones, alturas máximas distintas (240–320 px), z-index distintos (20/30). | Los 10 | Cada pantalla se comporta distinto. |

---

## 2. Comportamiento esperado (especificación única)

Aplica a **todos** los buscadores:

**Abrir**
- Solo cuando el usuario **escribe** y la consulta tiene al menos `minChars` caracteres (por defecto 1), o cuando presiona **↓** con texto escrito.
- **Nunca** al enfocar el campo, ni al recibir el foco por código (autofocus de Ventas, foco que devuelve un modal al cerrarse, etc.).
- Mientras busca, muestra "Buscando…" dentro de la lista. "Sin resultados" solo se muestra cuando terminó la búsqueda **de la consulta actual** y vino vacía.

**Cerrar** (y cancelar cualquier búsqueda pendiente)
- Al elegir un resultado (clic, toque o Enter sobre una opción marcada).
- Con **Escape**. Si el buscador está dentro de un modal, Escape cierra **solo la lista** (primera pulsación); la segunda pulsación cierra el modal. No debe cerrar el modal y la lista a la vez.
- Con clic o toque **fuera** del buscador (usar `pointerdown` en `document`, no solo `blur` con temporizador).
- Al salir con **Tab**.
- Al borrar todo el texto.
- Al desmontar el componente o navegar de página.

**Resultados**
- Cada búsqueda lleva un número de secuencia; se descarta cualquier respuesta que no sea la de la **última** consulta, o que llegue cuando la lista ya está cerrada o ya se eligió un resultado.
- Al elegir o al presionar Enter se cancela el temporizador del debounce.

**Teclado**
- ↓/↑ mueven la opción resaltada (con vuelta al inicio/fin), Home/End van a la primera/última, la opción resaltada se desplaza a la vista (`scrollIntoView({ block: 'nearest' })`).
- **Enter**: si el usuario resaltó una opción con ↑/↓ o el mouse → la elige. Si no → emite `submit` con el texto (lo usa Ventas para el lector de códigos y la balanza). Esto ya está implementado en `AppCombobox` (`elegidoManualmente`); conservarlo.
- El foco se queda en el campo después de elegir (importante en Ventas para seguir escaneando), **sin** que eso reabra la lista.

**Visual**
- Altura máxima única (p. ej. 320 px) con scroll interno; un solo z-index (por encima de tarjetas y de la barra superior pegajosa, por debajo de modales y toasts).
- Si no hay espacio abajo (p. ej. buscador cerca del borde inferior de un modal), la lista no debe quedar recortada: verificar en `ItemsCompraModal` y en el modal de Bajas; si se recorta, abrir hacia arriba o usar `Teleport` con posición calculada.
- Accesibilidad: `role="combobox"`, `aria-expanded` real, `aria-controls`, `aria-activedescendant`, opciones `role="option"` con ids únicos (ya existe en `AppCombobox`).

---

## 3. Pasos

### Paso 1 — Composable `lib/useBusquedaEnVivo.js` (núcleo, con tests)

Extraer la lógica común (sin UI) para que la usen `AppCombobox` y, si hace falta, otros componentes:

```js
// API sugerida
const {
  consulta, resultados, abierto, cargando, buscado, // refs
  alEscribir,       // (texto) => programa la búsqueda con debounce
  abrir, cerrar,    // cerrar() cancela temporizador y descarta respuestas en vuelo
  limpiar,          // consulta = '', resultados = [], cerrar()
} = useBusquedaEnVivo({
  buscar: async (texto) => [],  // la función de la página (buscarProductos, buscarClientes…)
  debounce: 220,
  minChars: 1,
});
```

Debe resolver C3, C4, C5 y C7: secuencia de peticiones, cancelación del debounce, no abrir con consulta vacía ni por foco, `buscado` para distinguir "todavía no buscó" de "buscó y no hay nada".

Tests (vitest, con temporizadores falsos `vi.useFakeTimers()`):
- No busca ni abre al enfocar.
- Una respuesta vieja que llega tarde no pisa la nueva.
- `cerrar()` antes de que venza el debounce → no se abre después.
- Consulta vacía → cerrado, sin resultados.

### Paso 2 — Reforzar `AppCombobox`

`AppCombobox` ya tiene: `filter=false` (búsqueda remota), `loading`, ↑/↓, Enter seguro para escáner, ids únicos, `inheritAttrs:false`. Falta:

1. Usar `useBusquedaEnVivo` cuando reciba una prop `search` (función async). Mantener compatibilidad con `options` + `filter` (modo local) para no romper la página de catálogo `Dev/Componentes`.
2. **No abrir en `@focus`** (hoy `alEnfocar` pone `abierto = true`). Quitarlo.
3. Cierre por clic/toque afuera con `pointerdown` en `document` (comprobar `raiz.contains(e.target)`), además del `blur` para Tab.
4. Escape: cerrar la lista y `e.stopPropagation()` **solo si estaba abierta**, para que `AppModal` no se cierre en la misma pulsación.
5. Home/End, vuelta al inicio/fin, `scrollIntoView` de la opción activa.
6. Prop `keepFocus` (default `true`): tras elegir, el input conserva el foco y la lista queda cerrada.
7. Prop `clearOnSelect` (default `true` para "agregar a una lista" como Ventas/Compras; `false` cuando el texto elegido debe quedar escrito, como Etiquetas o Bajas).
8. Prop `allowFreeText` (para el cliente de Cotizaciones, que acepta texto sin cliente registrado).
9. Slot `#option="{ option, active }"` (ya existe) para pintar descripción + código + precio, y slot `#empty`.
10. Exponer `focus()`, `cerrar()` y `limpiar()` con `defineExpose`.
11. Unificar alto máximo y z-index en el CSS del componente.

Tests nuevos en `tests/js/ui-fase2.spec.js` (o `ui-livesearch.spec.js`): no abre al enfocar; cierra con clic afuera; Escape dentro de un `AppModal` cierra solo la lista; Enter sin opción marcada emite `submit`; elegir no reabre aunque venza el debounce.

### Paso 3 — Migrar Ventas (prioridad 1, un commit)

- Reemplazar el `AppInput` + `div.search-results` por `<AppCombobox id="buscarProducto" size="lg" :search="…" @select="elegirProducto" @submit="onEnterProducto">`.
- **Quitar `@focus="buscar"`.** El autofocus de `onMounted` se mantiene (sigue usando `#buscarProducto`) pero ya no abre nada.
- `onEnterProducto` sigue haciendo exactamente lo mismo (balanza → búsqueda → `seleccionarProducto(rows[0])`); solo hay que llamar a `cerrar()`/`limpiar()` del combobox en vez de tocar `mostrarResultados`.
- La función de búsqueda que se pasa al combobox debe conservar el paso de balanza que hoy hace `buscar()` (si `intentarBarcodeBalanza` lo maneja, no mostrar lista).
- Borrar `mostrarResultados`, `resultados`, `timerBusqueda`, `onEscribirProducto` y el CSS `.search-results` / `.search-item` que queden sin uso.
- Probar: entrar a Ventas → no hay lista abierta; escribir "a" → lista; Escape / clic afuera / Tab → cierra; escanear un código (texto + Enter rápido) → agrega y **no** reaparece la lista; ↑/↓ + Enter elige.

### Paso 4 — Migrar el resto (un commit por pantalla)

En este orden: POS (cliente) → Cotizaciones (producto y cliente con `allowFreeText`) → Compras `ItemsCompraModal` (dentro de modal) → Ajustes (quitar `@focus="buscarProductos"`) → Traslados → Bajas (los dos: comercial y modal) → Etiquetas.

En cada uno: mismo `@select` que llama a la función que ya existe (`agregar`, `agregarProducto`, `seleccionar`, `seleccionarModal`, `pos.asignarCliente`…), sin cambiar esas funciones salvo para quitar las líneas que manejan `mostrarResultados*`. Borrar estado, temporizadores y CSS sobrantes.

Los que hoy tienen Enter con "buscar y agregar el primero" (Compras y Ajustes, `onEnterBuscar`) lo conservan vía `@submit`.

### Paso 5 — Guardia y documentación

- `scripts/lint-ui.mjs`: nueva regla que falle si aparece `mostrarResultados` o una clase `resultados` / `search-results` / `cliente-results` fuera de `Components/ui` (para que no vuelvan los desplegables hechos a mano).
- Añadir el combobox de búsqueda remota a `Pages/Dev/Componentes.vue` con una búsqueda simulada (promesa con retardo) para verlo funcionar.
- Agregar al final de `docs/ui-despues/RESUMEN.md` una sección "Buscadores" con lo que cambió y las pruebas manuales de la sección 4.

---

## 4. Pruebas manuales (para el usuario, al final)

1. **Ventas, al entrar:** no aparece ninguna lista; el cursor está en el buscador.
2. **Ventas, escribir y cerrar:** escribir "a" → lista. Cerrar con Escape, con clic en el ticket y con Tab. Las tres deben funcionar a la primera.
3. **Ventas, lector de códigos:** escanear 3 productos seguidos → los 3 se agregan y la lista nunca queda abierta.
4. **Ventas, teclado:** escribir "ar", ↓, ↓, Enter → agrega el segundo resultado.
5. **Ventas, granel / balanza:** escanear un código de balanza → se agrega con su peso, sin lista.
6. **POS:** buscar cliente, cerrar con clic afuera; elegir uno → queda asignado.
7. **Cotizaciones:** producto (agrega) y cliente (elige uno registrado y también escribe uno que no existe → queda como texto libre).
8. **Compras → Nueva orden (modal):** buscar producto; Escape cierra la lista y **no** el modal; un segundo Escape cierra el modal.
9. **Ajustes:** hacer clic en el buscador vacío → no se abre nada.
10. **Traslados, Bajas (las dos) y Etiquetas:** buscar, elegir y cerrar con clic afuera.
11. **Móvil (390 px):** abrir un buscador y tocar fuera → se cierra.
12. **Tema claro y oscuro:** la lista se ve bien en ambos.

---

## 5. Pendientes que requieren decisión (no hacer sin aprobación)

1. **Enter en Ventas agrega el primer resultado de una búsqueda aproximada.** Si se escanea un código que no existe exactamente, `onEnterProducto` agrega `rows[0]`, que puede ser otro producto parecido. Es lógica de negocio: proponer al usuario (no implementar) agregar solo si hay coincidencia **exacta** de código y, si no, abrir la lista para elegir. Lo mismo aplica a `onEnterBuscar` de Compras y Ajustes.
2. **Mínimo de caracteres por pantalla:** se propone 1 en todas. Si el catálogo es grande, podría convenir 2 en Ventas/POS.
