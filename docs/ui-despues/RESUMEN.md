# Rediseño UI — Resumen de entrega

Proyecto: `laravel-app` (Laravel 12 + Inertia + Vue 3 + Tailwind 4).
Rama: `mejora-ui`. Sin cambios de lógica de negocio, rutas, props de Inertia ni stores.

---

## Cambios por fase

### Fase 0 — Punto de partida
- Repositorio git inicializado, rama `mejora-ui` y plan de trabajo documentado en `docs/PLAN_MEJORA_UI.md`.
- Línea base visual en `docs/ui-antes/`: 2 capturas de páginas públicas (`login-oscuro.png` y `pantalla-cliente.png`) y snapshot DOM/estilos en `lineabase.md`.
- `npm run build`, `npm test` y `php artisan test` verificados en verde antes de empezar.

### Fase 1 — Tokens y tema
- Un único sistema de tokens semánticos en `resources/css/app.css` (`--bg`, `--surface`, `--fg`, `--line`, `--brand-*`, `--success-*`, `--danger-*`, etc.).
- Tema oscuro por defecto y tema claro con `html.light`; sin FOUC mediante script previo en `app.blade.php`.
- Fuente local Instrument Sans por npm (sin CDN), `theme-color` sincronizado y contrastes AA documentados.
- Eliminados los alias antiguos `--mm-*`, `--text`, `--border`, `--text-2` y `--border-strong`.

### Fase 2 — Kit de componentes
- `resources/js/Components/ui/`: `AppButton`, `AppInput`, `AppSelect`, `AppField`, `AppTextarea`, `AppCheckbox`, `AppSwitch`, `AppRadioGroup`, `AppCombobox`, `AppModal`, `AppTable`, `AppPagination`, `AppTabs`, `AppDropdown`, `AppBadge`, `StatusBadge`, `StatCard`, `PageHeader`, `FilterBar`, `EmptyState`, `AppSkeleton`, `ToastStack`, `ConfirmDialog` y `useConfirm`.
- Foco atrapado y restaurado en modales, cierre con Escape, scroll bloqueado y tests Vitest del kit.

### Fase 3 — Shell y navegación
- Sidebar agrupada con iconos Lucide, colapsable y persistente; drawer móvil con `inert`, foco y restauración.
- Topbar con sucursal, reloj, estado en línea, tema y cierre de sesión.
- Campana de alertas y atajos existentes preservados.

### Fase 4 — POS y ventas
- `CartTable`, `CobrarModal` y modales del POS reconstruidos con el kit.
- Ventas, POS Visual y Cierre de caja migrados a tokens, `PageHeader`, tablas y confirmaciones.
- QR local, voz/bip, devoluciones y cancelación conservados.

### Fase 5 — Backoffice
- Productos/Kardex, Inventario/Historial, Compras/ItemsCompraModal, Ajustes, Traslados, Bajas y Etiquetas migrados.
- Paginación activa sin URL corregida; CSS de impresión de etiquetas limitado con `body:has(#labelSheet)`.

### Fase 6 — Comercial, finanzas y administración
- Clientes, Créditos, Cotizaciones, Facturas, Gastos, Reportes, Dashboard, Configuración, Sucursales y Cola Offline migrados.
- Reportes con `lib/chartTheme.js` reactivo al tema y tooltip con contraste AA (17:1 oscuro / 15.9:1 claro).
- Configuración completa sobre `AppTabs` + `AppField`/controles del kit, con guardado por sección.
- Impresión de ticket/cierre limitada con `body:has(#ticketPrint)`, sin afectar otras páginas.

### Fase 7 — Login y pantalla del cliente
- Login con `AppCard`, `AppField`, `AppInput`, `AppButton`, icono `ShoppingCart` y mostrar/ocultar contraseña.
- Credenciales demo visibles solo si el prop compartido `app.esLocal` es verdadero.
- Pantalla de cliente fija en tema oscuro, total ≥ 88 px en 1366×768, lista legible, QR y estado pagado con `CheckCircle2`; sin controles interactivos.

### Fase 8 — Accesibilidad, responsive, limpieza y guardia
- `AppField` asocia automáticamente `label`/`id`/`aria-describedby` con los controles del kit (también en campos compuestos, sin ids duplicados).
- Etiquetas accesibles añadidas a buscadores, filtros, selects y campos de fila; `aria-label` en botones de solo icono revisados.
- Sin overflow horizontal de página en 390, 768, 1024, 1366 y 1920 px; navegación por teclado sin trampas y con anillo de foco en todas las pantallas.
- `welcome.blade.php` eliminado; CSS scoped muerto retirado; 4 usos de tokens viejos migrados.
- `scripts/lint-ui.mjs` + `npm run lint:ui` como guardia contra paletas fijas, hex, `confirm/alert/prompt`, `data-confirm`, `window.` en plantillas, overlays fuera del kit y constantes de clases.

### Corrección posterior — Cierre de caja
- El cierre ahora envía el efectivo contado (`efectivoReal`) al backend y muestra el error de validación bajo el campo “Efectivo real (contado)”.
- Cubierto por `tests/Feature/CierreCajaTest.php`: cierre con efectivo válido y rechazo sin `efectivo_real`.

### Buscadores (live search)

- `lib/useBusquedaEnVivo.js` centraliza debounce cancelable, secuencia de respuestas, estados `cargando`/`buscado` y cierre al limpiar.
- `AppCombobox` incorpora búsqueda remota con `:search`, cierre por Escape/clic fuera/Tab/elegir, navegación ↑/↓/Home/End y `clearOnSelect`/`keepFocus`.
- Migrados los 10 buscadores: Ventas, POS (cliente), Cotizaciones (producto y cliente), Compras (`ItemsCompraModal`), Ajustes, Traslados, Bajas (comercial y modal) y Etiquetas.
- Las funciones `:search` son solo de búsqueda; las acciones (agregar, asignar, toasts) viven en `@select`/`@submit-query`.
- El Enter del lector cancela el debounce pendiente; la balanza ya no se ejecuta durante la búsqueda y no puede duplicar el agregado.
- Regla `lint:ui` nueva contra `mostrarResultados` y clases `resultados`/`search-results`/`cliente-results`.
- Tests: **39 Vitest** (composable, combobox, doble agregado) y **80 PHPUnit**.

Pruebas manuales de buscadores:

1. Ventas al entrar: sin lista abierta; el foco está en el buscador.
2. Ventas: escribir “a” → lista; Escape, clic en el ticket y Tab cierran a la primera.
3. Ventas: escanear 3 productos seguidos → se agregan y la lista no queda abierta.
4. Ventas: “ar”, ↓, Enter → agrega el resultado marcado.
5. Ventas: código de balanza → agrega una sola vez y sin lista.
6. POS: buscar cliente, cerrar fuera y elegir uno.
7. Cotizaciones: producto agrega; cliente registrado o texto libre.
8. Compras → Nueva orden: Escape cierra solo la lista; el segundo Escape cierra el modal.
9. Ajustes: clic en el buscador vacío no abre nada; Enter agrega el primero.
10. Traslados, Bajas (comercial y modal) y Etiquetas: buscar, elegir y cerrar fuera.
11. Móvil 390 px: tocar fuera cierra la lista.
12. Tema claro/oscuro: la lista se ve correctamente en ambos.

---

## Pruebas manuales sugeridas

1. **Venta normal:** entrar con `demo/demo`, ir a Ventas, buscar un producto, presionar Enter, cobrar en efectivo y confirmar. Verificar subtotal, cambio y toast de venta creada.
2. **Granel:** buscar un producto a granel (p. ej. queso), indicar peso/cantidad, verificar el importe calculado y cobrar.
3. **Escáner:** probar un lector USB en el buscador y la cámara desde el botón de escaneo. Verificar que el código agrega el producto correcto.
4. **QR:** en el modal de cobro elegir QR, generar el código y usar “simular pago” en local. Confirmar que la venta queda pagada y que la pantalla del cliente muestra el QR/estado pagado.
5. **Devolución:** en Ventas abrir el historial del día, elegir una venta, devolver un ítem con motivo y confirmar que stock y total se actualizan.
6. **Cancelación:** cancelar una venta completa con PIN administrativo (demo `1234`) y verificar la reposición de stock y la reversión de puntos/saldo.
7. **Cierre con arqueo:** abrir/cerrar caja, contar denominaciones, confirmar el arqueo y revisar el resumen y el ticket de cierre.
8. **Impresión de ticket:** desde Facturas o Cierre usar Imprimir; en la vista previa solo debe verse el ticket de 80 mm, no la página completa.
9. **Etiqueta:** en Etiquetas elegir producto, cantidad y variante; imprimir y verificar que solo se imprime la hoja de etiquetas.
10. **Afiche QR:** en Configuración → Pagos QR generar/renovar el QR estático y probar “Imprimir afiche QR”.
11. **Cambio de sucursal:** cambiar de sucursal en la barra superior y verificar que stock, caja y listados correspondan a la sucursal elegida.
12. **Tema claro/oscuro:** alternar el tema, recorrer varias páginas y recargar; el tema debe persistir y los gráficos de Reportes deben repintarse.
13. **Móvil (390 px):** abrir el menú lateral, navegar a Ventas/Productos, usar filtros y confirmar que no hay scroll horizontal de página.

### Notas
- El QR real del Banco Económico sigue pendiente de credenciales del banco; en local se usa el modo simulado.
- La impresión física y la báscula/lector dependen del hardware del equipo de caja.
