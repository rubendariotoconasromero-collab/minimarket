# Plan de desarrollo: mejora del diseño de interfaz — Minimarket POS

> Documento para el modelo/desarrollador que ejecutará la mejora visual.
> Proyecto: `C:\laragon\www\minimarket\laravel-app` (Laravel 12 + Inertia v3 + Vue 3.5 + Pinia + Tailwind CSS v4 + Vite 6).
> Fecha del diagnóstico: 2026-12-10.

---

## 0. Reglas de trabajo (obligatorias)

1. **No cambiar lógica de negocio.** Ni controladores, ni rutas, ni props de Inertia, ni `stores/pos.js`, ni `lib/db.js` / `lib/api.js`. Solo plantillas, estilos y componentes de presentación. Si una mejora visual exige tocar lógica, anotarla en la sección "Pendientes" de este archivo y no hacerla.
2. **La app debe seguir funcionando sin internet** (tiene modo offline y cola de sincronización). Prohibido cargar fuentes, iconos o CSS desde CDN. Toda dependencia nueva se instala por npm y se empaqueta con Vite.
3. **Mantener todos los atajos de teclado** (F1–F12, Enter en búsqueda, Escape en modales) y los `id` usados por JS (p. ej. `#buscarProducto` en `Pages/Ventas/Index.vue`, `.et-barcode` en Etiquetas).
4. **Trabajo incremental:** una fase o una página por commit. El proyecto **no es un repositorio git**: antes de empezar, ejecutar `git init`, hacer un commit inicial "estado previo a mejora UI" y trabajar en la rama `mejora-ui`.
5. **Verificación tras cada commit:** `npm run build` sin errores, `npm test` (vitest) y `php artisan test` en verde, y revisión visual de la página tocada en **tema oscuro y claro** y en anchos 1366 px, 1024 px y 390 px.
6. **Dependencias permitidas:** las que ya existen (`lucide-vue-next`, `chart.js`, `vue-chartjs`). Opcional: `@fontsource-variable/instrument-sans` para la fuente. No añadir librerías de componentes (PrimeVue, Vuetify, etc.).
7. Idioma de la interfaz: español (Bolivia). Moneda con el helper `money()` existente.

---

## 1. Diagnóstico del estado actual

### 1.1 Lo que ya existe y sirve
- `resources/css/app.css` define variables CSS para tema oscuro (por defecto) y claro (`html.light`).
- Hay una biblioteca de componentes en `resources/js/Components/ui/` bien hecha y basada en variables semánticas: `AppButton`, `AppInput`, `AppSelect`, `AppField`, `AppCard`, `AppModal` (con Escape y autofocus), `AppBadge`, `EmptyState` (con lucide), `PageHeader`, `ToastStack` + `stores/ui.js`.
- `lucide-vue-next` ya está instalado.

### 1.2 Problemas encontrados

| # | Problema | Evidencia | Impacto |
|---|----------|-----------|---------|
| P1 | **La biblioteca `Components/ui` no se usa en ninguna página.** | 0 imports de `Components/ui` en las 24 páginas y 7 componentes de `pos/` y `compras/`. | Todo el estilo está duplicado y es inconsistente. |
| P2 | **El tema claro está roto en el contenido.** Las páginas usan clases Tailwind fijas de modo oscuro. | ~1 100 usos: `text-slate-400` (266), `border-slate-600` (236), `border-slate-700` (235), `bg-slate-900` (106), `bg-slate-800` (87)… | Al pulsar "☀️ Día" solo cambia el shell (sidebar/topbar); las tarjetas, inputs y tablas siguen oscuros. |
| P3 | **Clases copiadas en cada archivo.** `const inputCls = '…'`, `lblCls`, `cardCls`, `btnCls` repetidos. | En 19 archivos (todas las páginas con formularios + modales del POS). | Cualquier ajuste de estilo hay que hacerlo 19 veces. |
| P4 | **Dos (o tres) sistemas de variables.** `--mm-*` (legado) y alias semánticos (`--surface`, `--text`, `--brand`…) con los mismos valores. | `resources/css/app.css`. | Confusión sobre cuál usar. |
| P5 | **Colores hex fijos en CSS scoped.** | `Dashboard.vue`, `Auth/Login.vue`, `AppLayout.vue` (31 hex en total, p. ej. `#3b82f6`, `#1e293b`). | Dashboard y Login ignoran el tema. |
| P6 | **Modales hechos a mano** con `fixed inset-0 …` en vez de `AppModal`. | 26 modales en 19 archivos (Ventas tiene 6). | Sin Escape, sin foco inicial, sin `role="dialog"`, estilos distintos. |
| P7 | **`confirm()` / `alert()` nativos.** | 26 llamadas (Reportes 8, Productos 5, …). | Rompen la estética, bloquean el hilo, no se pueden estilizar. |
| P8 | **Tres sistemas de toast.** `AppLayout` tiene su propio toast para `flash`, `Ventas` y `Pos` tienen otro local, y `ToastStack` + `stores/ui.js` no se monta en ningún sitio. | `AppLayout.vue`, `Pages/Ventas/Index.vue`, `Pages/Pos/Index.vue`. | Mensajes que se solapan y se ven distintos. |
| P9 | **Iconos con emojis** en navegación, botones y títulos (🛒 📦 🔒 ⚙️ …). | ~85 emojis en páginas + todo el menú lateral. | Se ven distintos en cada sistema operativo, no heredan color, no escalan bien. |
| P10 | **Cabecera "hero" azul duplicada** (`bg-gradient-to-r from-blue-800 via-blue-600 to-blue-500`) escrita en cada página. | Productos, Ventas, POS, etc.; en Dashboard reescrita en CSS. | Inconsistencias y mucho ruido visual en todas las pantallas. |
| P11 | **Tablas sin componente común:** cada `<thead>` repite `border-b border-slate-700 text-xs uppercase text-slate-400` y paddings distintos (`px-2` vs `px-3`). | 50+ tablas. | Densidad y alineación inconsistentes; números no alineados a la derecha. |
| P12 | **Fuente declarada pero no cargada.** `@theme` usa `'Instrument Sans'` pero no hay `<link>` ni `@font-face`. | `app.css`, `views/app.blade.php`. | Cae a la fuente del sistema. |
| P13 | **Parpadeo de tema (FOUC).** El tema claro se aplica en `onMounted` del layout. | `AppLayout.vue`. | Pantalla oscura un instante antes de pasar a clara. |
| P14 | **Navegación plana de 20 entradas** sin agrupar; en móvil el sidebar queda fijo en 64 px sin etiquetas ni tooltips. | `AppLayout.vue`. | Difícil de escanear y de usar en tablet/móvil. |
| P15 | **Atajos que se anuncian pero no existen / chocan.** El menú muestra F7 (Facturas) y F8 (Compras) pero el mapa `atajos` no los tiene. En Ventas el botón de cliente indica `[F4]`, pero F4 global navega a Productos. | `AppLayout.vue` (`nav` vs `atajos`), `Pages/Ventas/Index.vue` línea ~347. | El usuario aprende atajos que no funcionan. **Es lógica: solo documentar en "Pendientes" y quitar la etiqueta engañosa o confirmar con el dueño del proyecto.** |
| P16 | **Login muestra credenciales demo** siempre (`demo/demo`, `admin/admin`, …). | `Pages/Auth/Login.vue`. | No apto para producción. Mostrar solo si `APP_ENV=local` (requiere un prop compartido; ver Pendientes). |
| P17 | **Gráficos con colores fijos** que no cambian con el tema. | `Pages/Reportes/Index.vue` (`backgroundColor: ['#3b82f6', …]`, leyenda y ejes en color por defecto). | Ejes/leyendas ilegibles en uno de los dos temas. |

### 1.3 Inventario por archivo (punto de partida)

| Archivo | Líneas | Tablas | Modales a mano | confirm/alert | Emojis | Notas |
|---|---|---|---|---|---|---|
| Pages/Ventas/Index.vue | 499 | 2 | 6 | 1 | 10 | Pantalla de caja principal. **Prioridad 1** |
| Pages/Configuracion/Index.vue | 480 | 2 | 1 | 2 | 5 | Pestañas con `tabCls` propio |
| Pages/Productos/Index.vue | 408 | 4 | 2 | 5 | 7 | Formulario grande de producto |
| Pages/Compras/Index.vue | 341 | 6 | 2 | 2 | 9 | 9 `style=""` inline |
| Pages/Reportes/Index.vue | 334 | 8 | 1 | 8 | 2 | Gráficos chart.js |
| Components/pos/CobrarModal.vue | 301 | 0 | 1 | 0 | 0 | Modal de cobro. **Prioridad 1** |
| Pages/Cotizaciones/Index.vue | 285 | 3 | 0 | 2 | 4 | |
| Pages/Inventario/Index.vue | 235 | 2 | 1 | 0 | 3 | |
| Pages/Pos/Index.vue | 234 | 0 | 0 | 0 | 4 | Grid táctil. **Prioridad 1** |
| Pages/Traslados/Index.vue | 225 | 4 | 2 | 1 | 2 | |
| Pages/Bajas/Index.vue | 216 | 2 | 1 | 1 | 1 | |
| Pages/Ajustes/Index.vue | 211 | 2 | 0 | 0 | 4 | |
| Pages/Cierre/Index.vue | 211 | 1 | 0 | 0 | 4 | Cierre de caja. **Prioridad 1** |
| Pages/Facturas/Index.vue | 188 | 3 | 1 | 0 | 4 | 6 `style=""` inline |
| Pages/Etiquetas/Index.vue | 170 | 1 | 0 | 0 | 1 | Tiene impresión: no romper estilos de impresión |
| Components/compras/ItemsCompraModal.vue | 133 | 1 | 1 | 0 | 2 | |
| Pages/Clientes/Index.vue | 132 | 1 | 1 | 1 | 3 | |
| Pages/Creditos/Index.vue | 128 | 2 | 1 | 0 | 2 | |
| Pages/Dashboard.vue | 121 | 2 | 0 | 0 | 10 | CSS scoped con hex fijos |
| Pages/Gastos/Index.vue | 121 | 1 | 1 | 1 | 1 | |
| Pages/Sucursales/Index.vue | 110 | 1 | 1 | 0 | 1 | |
| Pages/Auth/Login.vue | 89 | 0 | 0 | 0 | 1 | Sin layout, CSS scoped con hex |
| Pages/ColaOffline/Index.vue | 88 | 1 | 0 | 1 | 1 | |
| Pages/Pantalla/Show.vue | 85 | 1 | 0 | 0 | 1 | Pantalla para el cliente (sin layout) |
| Pages/Inventario/Historial.vue | 80 | 1 | 0 | 0 | 0 | |
| Components/pos/* (resto) | 37–67 | – | 1 c/u | 1 | – | CantidadModal, ClienteRapidoModal, PricePickerModal, ScannerModal, CartTable |
| Pages/Productos/Kardex.vue | 50 | 1 | 0 | 0 | 0 | |

`resources/views/welcome.blade.php` (277 líneas) es la plantilla por defecto de Laravel; comprobar que ninguna ruta la usa y, si es así, eliminarla en la Fase 8.

---

## 2. Objetivo y principios de diseño

**Objetivo:** una interfaz coherente, legible y rápida para cajeros, con tema claro y oscuro que funcionen de verdad en todas las pantallas, construida sobre un único sistema de tokens y componentes reutilizables.

Principios:
- **La caja primero.** Ventas, POS, Cobrar y Cierre se usan cientos de veces al día: objetivos táctiles ≥ 44 px, números grandes y tabulares, total siempre visible, foco de teclado evidente.
- **Menos ruido.** Quitar el degradado azul gigante de cada página; reservar el color de marca para la acción principal y el estado activo. El hero solo se mantiene (más discreto) en Dashboard.
- **Densidad de herramienta de trabajo**, no de landing page: tablas compactas y alineadas, cifras a la derecha con `tabular-nums`.
- **Un solo origen de verdad** para color, radio, sombra y espaciado: tokens CSS → utilidades Tailwind.
- **Accesible:** contraste WCAG AA en ambos temas, `:focus-visible` en todo lo interactivo, `aria-label` en botones de solo icono.

---

## 3. Fases

Cada fase indica: objetivo, tareas, archivos y criterios de aceptación. No empezar una fase sin cerrar la anterior.

### Fase 0 — Preparación y línea base (0,5 día)

Tareas:
1. `git init`, `.gitignore` ya existe; commit inicial; crear rama `mejora-ui`.
2. Hacer capturas de **todas** las páginas en tema oscuro y claro (guardarlas en `docs/ui-antes/`, fuera del build) para comparar al final.
3. Confirmar que `npm run build`, `npm test` y `php artisan test` pasan antes de tocar nada; anotar el resultado.

Aceptación: repositorio creado, capturas guardadas, tests en verde documentados.

---

### Fase 1 — Tokens de diseño y tema (1 día)

Objetivo: un único juego de variables y que Tailwind las exponga como utilidades, para poder escribir `bg-surface text-fg border-line` en lugar de `bg-slate-800 text-slate-100 border-slate-700`.

Tareas en `resources/css/app.css`:
1. **Unificar variables.** Mantener solo los nombres semánticos. Conjunto mínimo propuesto (valores para oscuro y claro):
   - Superficies: `--bg` (fondo app), `--surface` (tarjeta), `--surface-2` (hover/fila alterna/cabecera de tabla), `--surface-sunken` (inputs, zonas hundidas), `--sidebar`.
   - Texto: `--fg`, `--fg-2` (secundario), `--muted`.
   - Bordes: `--line`, `--line-strong`.
   - Marca y estados: `--brand`, `--brand-hover`, `--brand-soft`, `--brand-fg` (texto sobre marca), `--success`, `--success-soft`, `--danger`, `--danger-soft`, `--warning`, `--warning-soft`, `--info`.
   - Otros: `--ring`, `--shadow-sm`, `--shadow-md`, `--shadow-lg`, `--radius-sm` (8px), `--radius` (12px), `--radius-lg` (16px).
   Mientras dure la migración, dejar `--mm-*` y los alias viejos (`--text`, `--border`…) **apuntando** a los nuevos (`--mm-card: var(--surface);`) para no romper nada; se eliminan en la Fase 8.
2. **Exponerlas a Tailwind v4** con `@theme inline { --color-bg: var(--bg); --color-surface: var(--surface); --color-surface-2: …; --color-fg: var(--fg); --color-muted: var(--muted); --color-line: var(--line); --color-brand: var(--brand); --color-success: …; --color-danger: …; --color-warning: …; --radius-card: var(--radius-lg); }` → genera `bg-surface`, `text-muted`, `border-line`, `bg-brand`, `text-danger`, `bg-danger/10`, etc.
3. **Verificar contraste AA** de `--muted` sobre `--surface` en ambos temas (en claro, `#64748b` sobre blanco cumple; comprobar el resto) y de `--brand-fg` sobre `--brand`.
4. Añadir estilos base: `font-variant-numeric: tabular-nums` en una utilidad `.num`, `:focus-visible` global con `--ring`, `color-scheme: dark` / `light` según el tema (para scrollbars e inputs de fecha nativos), y scrollbar discreto.
5. **Fuente:** instalar `@fontsource-variable/instrument-sans` e importarla en `app.js` (funciona offline), o bien cambiar `--font-sans` a la pila del sistema. No usar Google Fonts / Bunny.
6. **Quitar el parpadeo de tema:** en `resources/views/app.blade.php`, dentro de `<head>`, un `<script>` en línea que lea `localStorage.mm_theme` y añada `class="light"` a `<html>` antes de que cargue Vite. Simplificar `toggleTheme` en `AppLayout` en consecuencia. Añadir `<meta name="theme-color">`.

Aceptación: build sin errores; ninguna página cambia de aspecto todavía (solo se añadieron tokens); `bg-surface` y compañía funcionan en una prueba rápida; recargar en tema claro no parpadea.

---

### Fase 2 — Biblioteca de componentes (2–3 días)

Objetivo: tener todas las piezas antes de migrar páginas. Todos los componentes en `resources/js/Components/ui/`, usando solo tokens (nada de `slate-*` ni hex).

**2.1 Ajustar los existentes**
- `AppButton`: añadir variante `outline` y `soft` (fondo `--brand-soft`), tamaño `xl` (≥ 56 px, para Cobrar), prop `icon` (componente lucide) y `iconOnly` (exige `aria-label`). Permitir renderizar como `Link` de Inertia o `<a>` mediante prop `as`/`href`.
- `AppInput`: slots `prefix`/`suffix` (icono de búsqueda, "Bs"), tamaño `lg` para buscadores de caja, soporte de `v-model.number` y atributos extra (`step`, `min`, `inputmode`) vía `v-bind="$attrs"`; exponer `focus()` con `defineExpose`.
- `AppField`: asociar `label` ↔ control con `for`/`id` generado (`useId()` de Vue 3.5) y `aria-describedby` para error/hint.
- `AppModal`: tamaños `sm | md | lg | xl`, trampa de foco (Tab no escapa del modal), bloqueo de scroll del `body`, `Teleport to="body"`, transición, prop `closable` (para modales que no deben cerrarse con clic fuera, p. ej. Cobrar), y restaurar el foco al elemento que lo abrió.
- `PageHeader`: añadir slot `breadcrumbs` y prop `icon`. Será el encabezado estándar de todas las páginas (sustituye al degradado azul).
- `ToastStack`: soporte de icono por tipo, botón cerrar accesible, `role="status"`/`"alert"` según tipo.

**2.2 Componentes nuevos**
| Componente | Para qué | Sustituye |
|---|---|---|
| `AppTextarea`, `AppCheckbox`, `AppSwitch`, `AppRadioGroup` | Formularios | inputs a mano con `inputCls` |
| `AppTable` | Tabla con props `columns` (`key`, `label`, `align`, `width`, `class`) y slots por celda `#cell-<key>`, estado vacío integrado (`EmptyState`), estado de carga (skeleton), cabecera pegajosa opcional, `dense`, filas clicables | las 50+ tablas |
| `AppPagination` | Paginación de Laravel (`links`, `from`, `to`, `total`) usando `Link` con `preserveScroll` | paginaciones a mano |
| `AppTabs` | Pestañas accesibles (`role="tablist"`, flechas) con modo "por URL" (Configuración usa `props.tab`) | `tabCls` de Configuración |
| `ConfirmDialog` + composable `useConfirm()` | `await confirmar({ titulo, mensaje, tono: 'danger', textoConfirmar })` devuelve `true/false`. Montar una sola instancia en `AppLayout` | las 26 llamadas a `confirm()`/`alert()` |
| `AppDropdown` / `AppCombobox` | Lista de resultados bajo un buscador con navegación ↑/↓/Enter/Escape | listas de resultados de producto y cliente en Ventas/POS |
| `StatCard` | KPI: etiqueta, valor grande, pista, icono, tono | tarjetas del Dashboard y Reportes |
| `StatusBadge` | Estados de dominio (`completada`, `cancelada`, `pendiente`, `CAJA ABIERTA`…) mapeados a tonos | píldoras con `bg-emerald-600`/`bg-red-600` sueltas |
| `FilterBar` | Contenedor responsive para buscador + selects + botón | barras de filtros de cada listado |
| `AppSkeleton` | Placeholders de carga | textos "Cargando…" |
| `MoneyText` (o utilidad `.num`) | Importes alineados y tabulares; prop `tone` para negativos | `money-red`, `text-emerald-400` sueltos |

**2.3 Toasts y flash unificados**
- Montar `<ToastStack />` una sola vez en `AppLayout`.
- El `watch` de `page.props.flash` del layout debe llamar a `useUiStore().success/error` en vez de su toast propio. Borrar el toast propio del layout.
- Ventas y POS: reemplazar su `mostrarToast` local por el store (misma firma de uso). Ojo: es un cambio de presentación, no de lógica; conservar textos y tipos.

**2.4 Página de muestra**
- Crear `Pages/Dev/Componentes.vue` (ruta solo si `app()->isLocal()`) que muestre todos los componentes en todos sus estados y en ambos temas. Sirve de catálogo y de prueba visual.

Aceptación: catálogo visible en local con todos los componentes en oscuro y claro; ningún componente contiene `slate-`, `gray-` ni hex; `npm test` y build en verde. Añadir pruebas vitest mínimas de `AppModal` (Escape cierra, foco inicial), `useConfirm` (resuelve true/false) y `AppTable` (estado vacío).

---

### Fase 3 — Shell: layout, navegación y barra superior (1,5 días)

Archivo principal: `resources/js/Layouts/AppLayout.vue`.

1. **Mover el CSS scoped duplicado** (`.btn`, `.card`, `.badge`, `.muted`…) a componentes/utilidades; el layout solo debe tener estilos de su propia estructura y usar tokens.
2. **Iconos lucide en el menú** (en lugar de emojis). Propuesta de mapeo: Inicio `LayoutDashboard`, Ventas `ShoppingCart`, POS Visual `MonitorSmartphone`, Cotizaciones `FileText`, Créditos `CreditCard`, Clientes `Users`, Productos `Package`, Inventario `Boxes`, Ajustes de Inv. `ClipboardCheck`, Cierre de Caja `Lock`, Facturas `Receipt`, Compras `Truck`, Gastos `Wallet`, Traslados `ArrowLeftRight`, Bajas `PackageX`, Impresión Código `Barcode`, Reportes `BarChart3`, Configuración `Settings`, Sucursales `Building2`, Cola Offline `CloudOff`.
3. **Agrupar la navegación** con títulos de sección (ocultos al contraer):
   - *Caja:* Inicio, Ventas, POS Visual, Cierre de Caja
   - *Comercial:* Cotizaciones, Créditos, Clientes, Facturas
   - *Inventario:* Productos, Inventario, Ajustes de Inv., Compras, Traslados, Bajas, Impresión Código
   - *Finanzas:* Gastos, Reportes
   - *Administración:* Configuración, Sucursales, Cola Offline
   Mantener la lógica de permisos (`permisos.includes(item.perm)`) y ocultar la sección si no tiene ítems visibles.
4. **Sidebar contraído:** tooltip con el nombre (atributo `title` + `aria-label`) en cada ítem; ítem activo con indicador lateral además del fondo.
5. **Móvil/tablet (< 1024 px):** sidebar como cajón deslizante (overlay) abierto con botón hamburguesa en la topbar; cerrar al navegar y con Escape. En ≥ 1024 px comportamiento actual (fijo y contraíble).
6. **Topbar más limpia:** a la izquierda, título/breadcrumb de la página; a la derecha, estado de conexión (píldora pequeña con punto de color, `CloudOff` en offline), selector de sucursal (moverlo aquí desde el sidebar si `puedeCambiar`), campana con contador, conmutador de tema con icono `Sun`/`Moon` (`aria-label`), reloj compacto (solo hora; fecha en tooltip) y menú de usuario. Reemplazar el `<details>` del menú de usuario por un `AppDropdown` que cierre al hacer clic fuera.
7. **Atajos:** mostrar las etiquetas `kbd` solo de los atajos que existen en el mapa `atajos`. Para F7/F8, ver P15 y "Pendientes": no inventar atajos nuevos sin confirmación; mientras tanto, quitar la etiqueta.
8. Montar aquí `<ToastStack />` y `<ConfirmDialog />`.

Aceptación: navegación agrupada con iconos; contraído con tooltips; cajón funcional en 390 px y 768 px; cambio de sucursal, logout, cierre por inactividad, atajos F1–F11 y estado online/offline siguen funcionando igual.

---

### Fase 4 — Pantallas de caja (Prioridad 1) (3 días)

Orden: `Components/pos/CartTable.vue` → `CobrarModal.vue` → `CantidadModal`, `PricePickerModal`, `ClienteRapidoModal`, `ScannerModal` → `Pages/Ventas/Index.vue` → `Pages/Pos/Index.vue` → `Pages/Cierre/Index.vue`.

Pautas comunes:
- Sustituir `inputCls`/`lblCls`/`btnCls` por `AppField` + `AppInput`/`AppSelect` + `AppButton`, y todas las clases `slate-*` por tokens.
- Modales a mano → `AppModal` (Ventas: Asignar cliente, Registrar gasto, Cargar cotización, Detalle de ticket, Devolución, Cancelar venta).
- `confirm('¿Eliminar todos los productos del ticket?')` → `useConfirm` con tono `danger`.
- Encabezado: `PageHeader` compacto (sin degradado). Estado de caja con `StatusBadge` (`CAJA ABIERTA` / `CAJA CERRADA`), acciones secundarias como `AppButton variant="ghost"` con icono.

Específico:
- **Ventas:** buscador de producto grande (`AppInput size="lg"` con icono `ScanBarcode`), autofocus conservado (`id="buscarProducto"`). Resultados con `AppCombobox` (↑/↓/Enter). Pestañas de tickets como `AppTabs` o segmentado con contador. Panel derecho fijo: cliente, descuento, subtotal/descuento/**TOTAL** grande (≥ 32 px, `tabular-nums`), botón **Cobrar (F12)** `variant="success" size="xl" block`.
- **CartTable:** columnas cantidad/precio/importe alineadas a la derecha; controles +/− y quitar con iconos (`Plus`, `Minus`, `Trash2`) de ≥ 40 px; fila resaltada al agregarse un producto (transición breve, respetar `prefers-reduced-motion`).
- **CobrarModal:** `closable=false` para clic fuera (sí Escape con confirmación si hay montos escritos — solo si no cambia lógica; si cambia, dejar Escape normal). Métodos de pago como botones grandes seleccionables; total a cobrar y **cambio** destacados; botones de billetes rápidos si ya existen. No modificar cálculos.
- **POS Visual:** tarjetas de producto táctiles (altura uniforme, imagen con `object-cover` y placeholder con icono `Package` en lugar de 📦), precio destacado, stock como `StatusBadge` (bajo/agotado). Chips de departamento con scroll horizontal en móvil.
- **Cierre de caja:** resumen en `StatCard`s (efectivo esperado, contado, diferencia con tono success/danger), tabla con `AppTable`, botón de cerrar caja con `useConfirm`.

Aceptación: flujo completo de venta (buscar, agregar por Enter y por escáner, cambiar cantidad, elegir precio, asignar/crear cliente, descuento, cobrar, imprimir si aplica, devolución, cancelación) funciona igual que antes **solo con teclado** y con ratón; tema claro correcto; `tests/js/pos-store.spec.js` en verde.

---

### Fase 5 — Catálogo e inventario (3 días)

Orden: `Productos/Index.vue` (+ `Kardex.vue`) → `Inventario/Index.vue` (+ `Historial.vue`) → `Compras/Index.vue` (+ `Components/compras/ItemsCompraModal.vue`) → `Ajustes/Index.vue` → `Traslados/Index.vue` → `Bajas/Index.vue` → `Etiquetas/Index.vue`.

Pautas:
- Listados: `PageHeader` con acciones (Nuevo = `primary`; Importar/Exportar/Plantilla agrupados en un `AppDropdown` "Más acciones"), `FilterBar`, `AppTable`, `AppPagination`.
- Selección múltiple (Productos): barra de acciones contextual que aparece al seleccionar ("3 seleccionados · Actualización masiva · Desactivar").
- **Formulario de producto:** modal `xl` con secciones claras (Datos básicos · Precios y margen · Inventario y vencimiento · Precios adicionales · Componentes/kit · Imagen). Campos de precio con sufijo "Bs"; vista previa de imagen; listas dinámicas (precios extra, componentes) con botón añadir/quitar con icono. Mantener `calcDesdeMargen`/`calcDesdeVenta` tal cual.
- Inventario: `StatusBadge` para stock bajo / por vencer / agotado; filtros rápidos (`?filter=low_stock`, `?filter=expiring`) como chips.
- Compras: los 9 `style=""` inline pasan a clases.
- **Etiquetas:** no tocar los estilos de la zona imprimible ni la clase `.et-barcode`; solo el panel de control. Probar impresión antes y después.

Aceptación: CRUD, importación/exportación, actualización masiva, kardex, ajustes, traslados, bajas e impresión de etiquetas funcionan igual; sin `slate-*`/hex en estos archivos; tema claro correcto.

---

### Fase 6 — Comercial, finanzas y administración (2,5 días)

Orden: `Clientes` → `Creditos` → `Cotizaciones` → `Facturas` → `Gastos` → `Reportes` → `Dashboard` → `Configuracion` → `Sucursales` → `ColaOffline`.

Específico:
- **Dashboard:** eliminar todo el `<style scoped>` con hex. Saludo discreto con `PageHeader`; fila de `StatCard` (Ventas hoy, Productos, Clientes, Alertas) con iconos; accesos rápidos como cuadrícula de tarjetas-botón con icono (no lista de botones); tablas de "Stock bajo" y "Próximos a vencer" con `AppTable dense` y `EmptyState` con icono `CheckCircle2` en vez de "✔".
- **Reportes:** crear `lib/chartTheme.js` que lea las variables CSS (`getComputedStyle(document.documentElement)`) y devuelva colores de serie, ejes, rejilla y leyenda; volver a renderizar los gráficos al cambiar de tema (observar la clase `light` de `<html>` o exponer el tema en `stores/ui.js`). Paleta de series accesible y consistente (máx. 6 colores). Sustituir las 8 llamadas `confirm/alert` por `useConfirm`/toasts. KPIs con `StatCard`.
- **Configuración:** `AppTabs` en modo URL (conservar `props.tab` y las URLs actuales). Formularios en tarjetas por sección con botón Guardar al pie de cada sección.
- **Facturas:** los 6 `style=""` inline pasan a clases.

Aceptación: todas las páginas sin `slate-*`, `gray-*` ni hex; gráficos legibles en ambos temas; pestañas de Configuración conservan su URL.

---

### Fase 7 — Login y Pantalla de cliente (0,5 día)

- **Login:** usar tokens y componentes (`AppCard`, `AppField`, `AppInput`, `AppButton size="lg" block`); icono de marca con lucide `ShoppingCart`; mostrar/ocultar contraseña con icono `Eye`/`EyeOff`; respetar el tema guardado. Las credenciales demo deben mostrarse solo en entorno local → ver "Pendientes" (requiere prop compartido desde backend); mientras no exista, envolverlas en un bloque fácil de condicionar.
- **Pantalla de cliente (`Pantalla/Show.vue`):** pensada para verse a distancia: total muy grande (≥ 64 px), lista de ítems legible, alto contraste, sin elementos interactivos. Usar el tema oscuro fijo si mejora la lectura.

Aceptación: login funciona igual (errores de validación visibles junto al campo); pantalla de cliente legible a 2–3 m en un monitor de 1366×768.

---

### Fase 8 — Accesibilidad, responsive, limpieza y control de regresiones (1,5 días)

1. **Auditoría a11y:** navegar cada pantalla solo con teclado; todos los botones de solo icono con `aria-label`; contraste AA en ambos temas; `prefers-reduced-motion` respetado; modales con foco atrapado y restaurado.
2. **Responsive:** revisar en 390, 768, 1024, 1366 y 1920 px. Tablas anchas con scroll horizontal dentro de su tarjeta, nunca de la página entera.
3. **Limpieza:**
   - Eliminar de `app.css` las variables `--mm-*` y los alias viejos cuando `grep -r "mm-\|var(--text)\|var(--border)" resources/js` no devuelva nada.
   - Eliminar `welcome.blade.php` si ninguna ruta lo usa.
   - Eliminar CSS scoped muerto.
4. **Guardia anti-regresión:** añadir script `npm run lint:ui` (un pequeño script Node en `scripts/lint-ui.mjs`) que falle si en `resources/js/Pages` o `resources/js/Components` aparecen: clases `(bg|text|border|ring|divide)-(slate|gray|zinc|neutral)-\d+`, colores hex fuera de `lib/chartTheme.js`, `confirm(`/`alert(`, `fixed inset-0` fuera de `Components/ui`, o constantes `inputCls`/`lblCls`/`cardCls`.
5. Capturas finales en `docs/ui-despues/` y comparación con `docs/ui-antes/`.

Aceptación: `npm run lint:ui`, `npm run build`, `npm test` y `php artisan test` en verde; checklist de la sección 5 completo en todas las páginas.

---

## 4. Estimación y orden de entrega

| Fase | Contenido | Estimación |
|---|---|---|
| 0 | Preparación | 0,5 d |
| 1 | Tokens y tema | 1 d |
| 2 | Componentes | 2–3 d |
| 3 | Shell | 1,5 d |
| 4 | Caja (Ventas, POS, Cobrar, Cierre) | 3 d |
| 5 | Catálogo e inventario | 3 d |
| 6 | Comercial, finanzas y admin | 2,5 d |
| 7 | Login y Pantalla cliente | 0,5 d |
| 8 | A11y, limpieza y guardia | 1,5 d |
| **Total** | | **≈ 15–16 días** |

Si hay que priorizar: Fases 1 → 2 → 3 → 4 entregan el 80 % del valor percibido (tema claro funcionando, menú legible, caja pulida).

---

## 5. Checklist por página (definición de terminado)

- [ ] Sin `inputCls`, `lblCls`, `cardCls`, `btnCls` ni clases `slate-*`/`gray-*`/hex.
- [ ] Encabezado con `PageHeader`; sin degradado azul (salvo Dashboard si se decide).
- [ ] Formularios con `AppField` + control; errores de `form.errors` visibles bajo cada campo.
- [ ] Modales con `AppModal`; Escape cierra; el foco entra y vuelve.
- [ ] Sin `confirm()`/`alert()`; usa `useConfirm()` o toasts del store.
- [ ] Tablas con `AppTable` (o mismas clases/tokens), cifras a la derecha con `tabular-nums`, estado vacío con `EmptyState`.
- [ ] Iconos lucide en lugar de emojis; botones de solo icono con `aria-label`.
- [ ] Correcta en tema oscuro **y** claro.
- [ ] Correcta en 390 px, 1024 px y 1366 px.
- [ ] Atajos de teclado y flujos existentes intactos; tests en verde.

---

## 6. Pendientes que requieren decisión o tocar backend (no hacer sin aprobación)

1. ~~**Atajos F7 (Facturas) y F8 (Compras):** el menú los muestra pero `atajos` en `AppLayout.vue` no los define. ¿Añadirlos o quitar la etiqueta?~~ **Resuelto:** se quitaron las etiquetas F7/F8 y [F4]; no se agregaron atajos nuevos.
2. ~~**`[F4]` en el botón de cliente de Ventas:** F4 global navega a Productos; la etiqueta es engañosa. ¿Implementar F4 local en Ventas (evitando la navegación global en esa página) o quitar la etiqueta?~~ **Resuelto:** se quitaron las etiquetas F7/F8 y [F4]; no se agregaron atajos nuevos.
3. ~~**Credenciales demo en Login:** compartir un prop (p. ej. `app.esLocal`) desde `HandleInertiaRequests` para mostrarlas solo en local.~~ **Hecho:** prop compartido `app.esLocal` en `HandleInertiaRequests`; el Login muestra las credenciales demo solo si `app.esLocal` es true.
4. ~~**Ruta de catálogo de componentes** (`/dev/componentes`) solo en local: requiere una línea en `routes/web.php` protegida con `app()->isLocal()`.~~ **Hecho:** ruta agregada en `routes/web.php` con `app()->isLocal()` + middleware `auth`; renderiza `Dev/Componentes`.
5. **Identidad visual:** confirmar nombre/logo del negocio (hoy 🛒 "Minimarket POS") y si el color de marca azul `#3b82f6`/`#2563eb` se mantiene.
6. **Capturas PNG de las páginas con sesión (Fase 0):** el navegador de la sesión del agente no está visible (`browser.screenshot` falla), así que `docs/ui-antes/` tiene PNG solo de las páginas públicas (login, pantalla del cliente) y snapshot DOM/estilos del resto (`lineabase.md`). Completar las PNG autenticadas manualmente o aprobar la línea base DOM como suficiente.
