# Plan de desarrollo de pesaje y etiquetado en MiniMarket

**Avance del 12 de diciembre de 2026** · Se confirmó la impresión, la lectura del folio 980006 y su incorporación al carrito junto con leche por un total de Bs 7,97. El cajero confirmó el cobro local y el bloqueo de un nuevo escaneo. Se comprobó la concurrencia con dos procesos y conexiones MySQL independientes en pruebas.

## Resultado esperado

El carnicero selecciona un producto, espera el peso estable e imprime una etiqueta para la bolsa. El cajero escanea la etiqueta en Ventas o POS Visual. El carrito recibe el producto, el peso y el importe impresos. Al cobrar, MiniMarket registra la venta y descuenta el inventario una sola vez.

**Caso de aceptación:** carne de res a Bs 65,00/kg, peso neto de 1,250 kg e importe de Bs 81,25. El carnicero puede despachar la bolsa sin abrir un turno de caja. El cajero puede cobrarla junto con otros productos.

## Punto de partida verificado

| Componente | Disponible hoy | Trabajo pendiente |
|---|---|---|
| Balanza | MiniMarket Scale lee COM2 a 9600 baudios y entrega el peso estable. Linux puede consultar la balanza. | Dar acceso al operador de pesaje y probar la captura en el puesto de carnicería. |
| Impresión | El operador confirmó la alineación y la lectura de dos adhesivos de 40 × 30 mm desde la herramienta de prueba v4. | Integrar el diseño validado con los datos de cada bolsa. |
| Caja | Ventas interpreta etiquetas de báscula con prefijo, PLU y peso o importe. POS Visual usa otra ruta de escaneo. | Compartir la lectura de etiquetas y reconocer cada bolsa individualmente. |
| Catálogo | La sucursal 1 tiene la báscula habilitada, prefijo 20 y modalidad precio. El producto activo a granel carece de PLU numérico corto compatible. | Validar productos, precios por kilo y existencias para la prueba piloto. |

## Decisiones propuestas para la primera versión

- **Una bolsa, un identificador.** Imprimir un código interno CODE128 con prefijo reservado e identificador único generado por el servidor. Validar el formato con el lector físico antes de fijar longitud y caracteres. Incluir el código legible para digitación manual. El producto se vincula por su ID de catálogo, sin exigir un PLU de cinco cifras.
- **Precio al pesar.** Guardar el peso en gramos enteros, el precio por kilo y el importe calculado por Laravel. Redondear a centavos por bolsa con la misma regla de Ventas. Conservar el precio impreso si cambia el catálogo. Mantener los ajustes generales del ticket separados del importe de la etiqueta.
- **Control en línea.** Consultar a Laravel al emitir, escanear y cobrar. Si hay una interrupción, conservar el carrito y exigir una nueva validación antes de cobrar una bolsa. Los tickets que solo contienen productos convencionales conservan su flujo sin conexión.
- **Inventario al cobrar.** Pesar, imprimir, reimprimir o escanear no genera venta, reserva de stock ni movimiento de inventario. Validar las existencias al cobrar y avisar si son insuficientes.
- **Compatibilidad.** Conservar la venta directa por kilo, los códigos comerciales y las etiquetas EAN-13 existentes. Una etiqueta interna inválida nunca debe interpretarse como búsqueda de un producto parecido.

## Etapas y criterios de aceptación

### 1. Validar impresora y lector físicos

1. Identificar la cola de impresión que corresponde a la PD-LP01. Medir ancho y alto útiles, separación de adhesivos y orientación.
2. Probar primero desde el navegador del terminal Windows con el controlador instalado. Usar tamaño real, sin encabezados ni pies del navegador. Evaluar impresión directa mediante el agente C# solo si el controlador o el diálogo impiden operar con normalidad.
3. Imprimir muestras con nombre, peso neto, Bs/kg, importe, fecha y hora, operador, código de barras y folio legible. Probar productos de nombre largo y bolsas reales.

**Resultado físico.** Se redujo la tirada a dos adhesivos consecutivos de 40 × 30 mm. El operador confirmó la alineación y la lectura de ambos códigos CODE128C, `980001` y `980002`. Quedan reservados para pruebas. Se conserva la impresión desde el navegador.

### 2. Registrar pesajes y asignar permisos

- Añadir un permiso de pesaje al esquema actual de usuarios. Permitir consultar productos a granel y peso, emitir etiquetas y consultar los pesajes autorizados. Separar la autorización para anular y reimprimir. Comprobar permisos y sucursal en el servidor.
- Crear el registro de pesajes con sucursal, producto, descripción impresa, operador, fecha, gramos, precio/kg, importe, código único, estado y referencia al detalle de venta. Registrar intentos de impresión, reimpresiones y anulaciones con usuario y motivo.
- Gestionar tres estados: **pendiente**, **cobrado** y **anulado**. La impresión es un evento independiente. El navegador puede abrir el diálogo sin garantizar que salió papel.
- Generar un identificador por solicitud de emisión. Si el operador toca dos veces o la red reintenta, devolver la misma etiqueta. Una reimpresión conserva código, peso e importe.

**Criterio de salida:** un operador autorizado emite un pesaje sin permisos de cobro. Dos solicitudes del mismo pesaje devuelven el mismo folio y el inventario permanece intacto.

#### Implementación local de la fase 2

En **Configuración → Cajeros**, asignar al operador el rol Cajero, una sucursal fija y solo **Pesaje y emisión de etiquetas**. Puede consultar los pesajes propios. Cada permiso adicional de reimpresión o anulación requiere el permiso base, permite consultar los pesajes de la sucursal activa y autoriza únicamente la acción elegida. Los administradores tienen los tres permisos. Los permisos predeterminados de los cajeros se mantienen.

| Solicitud con sesión de MiniMarket | Comportamiento |
|---|---|
| `GET /api/pesajes/productos` | Hasta 100 productos activos a granel por página asignados a la sucursal, con su precio vigente. Admite `q`, `departamento_id` y `page`. |
| `GET /api/balanza/peso` | Lectura desde Laravel con la báscula habilitada. |
| `POST /api/pesajes` | Enviar `client_uuid`, `sucursal_id`, `producto_id`, `gramos` y `precio_kg`. El servidor verifica la balanza y el precio, calcula el importe y registra la emisión. |
| `GET /api/pesajes` y `GET /api/pesajes/{codigo}` | Listado paginado con filtro opcional `estado` y consulta exacta con eventos. |
| `POST /api/pesajes/{codigo}/imprimir` | El emisor registra el primer intento una sola vez antes de abrir el diálogo. |
| `POST /api/pesajes/{codigo}/reimprimir` o `/anular` | Exigen permiso específico y `motivo`. Solo se admiten etiquetas pendientes. |

La pantalla debe generar un UUID por bolsa y reutilizarlo ante doble toque o pérdida de respuesta. Una emisión devuelve HTTP 201 y un reintento idéntico devuelve HTTP 200 con el mismo folio y su estado actual. Si la solicitud ya se registró con otros datos, se devuelve HTTP 409. Si el peso o el precio cambiaron antes de emitir, HTTP 409 devuelve los valores actuales para confirmación. Un peso inestable, desconectado o no positivo impide emitir. La prueba automatizada usa una balanza simulada.

Los códigos empiezan en `980003` y crecen en pares de dígitos para CODE128C. Si un código ya existe en el catálogo, se amplía con ceros después del prefijo. La carga de productos comprueba los códigos ya emitidos. Antes del piloto, probar también un código de ocho cifras en el adhesivo. La primera prueba física cubrió seis cifras.

La migración `2026_12_12_000000_create_pesajes_tables.php` crea `pesajes` y `pesaje_eventos`. La limpieza de datos operativos elimina estos registros y su historial. La creación de la venta y el enlace con `venta_item_id` corresponden a la fase 5.

### 3. Construir la pantalla táctil de carnicería

- Mostrar productos a granel por categoría, con buscador, imágenes y precio por kilo. Destacar producto seleccionado, peso, estado de la balanza e importe.
- Reutilizar la lectura de MiniMarket Scale a través de Laravel y el dominio HTTPS. Habilitar **Imprimir etiqueta** con peso positivo, estable y reciente. Al emitir, verificar otra vez el peso y el precio en el servidor. Si cambiaron, mostrar los valores nuevos para confirmación.
- Guardar el pesaje antes de imprimir. Permitir recuperar el folio si se agota el papel o se cancela el diálogo. Para iniciar otra bolsa, exigir retirar la anterior y volver a cero. Mantener la reimpresión como acción separada.

**Criterio de salida:** el ejemplo de 1,250 kg muestra e imprime Bs 81,25. Peso cero, negativo, inestable, desconexión y doble toque no generan etiquetas cobrables adicionales.

#### Uso de la pantalla de Carnicería

1. En la sucursal activa, habilitar la báscula y comprobar que MiniMarket Scale comparte el peso con el servidor. El puesto usa la dirección configurada en Laravel y necesita conexión. La sucursal debe tener productos a granel activos y con precio por kilo.
2. Abrir **Caja → Carnicería** o `/pesaje`. Las cuentas que solo tienen permisos de pesaje entran directamente al iniciar sesión. El icono de expansión activa la pantalla completa.
3. Buscar por nombre, código o categoría y tocar un producto. Colocar la bolsa. Revisar el peso estable, el precio y el importe. Si cambian al emitir, revisar los valores actualizados antes de confirmar otra vez.
4. En **Alineación**, elegir **PC por red** para la L60 compartida o **En la balanza** si se imprime directamente en el terminal. La elección se guarda por navegador y dirección del sitio para impresiones y reimpresiones. Al abrir por primera vez en localhost o 127.0.0.1 se usa el perfil de red. En otras direcciones se conserva el ajuste de la balanza. El perfil de red desplaza la plantilla 6 mm a la izquierda y 4,5 mm hacia abajo.
   Tocar **Imprimir etiqueta**. Elegir la misma cola L60 de la prueba, papel de 40 × 30 mm, escala al 100 %, márgenes en cero, sin encabezado ni pie y una copia. Verificar el adhesivo físico. El sistema registra el intento, incluso si se cancela el diálogo.
5. Retirar la bolsa y esperar un cero estable para la siguiente. Este bloqueo se conserva al recargar en el mismo navegador y sucursal. Usar un único puesto para la balanza durante la prueba.
6. Si se perdió la respuesta de emisión, pulsar **Recuperar solicitud** en el mismo navegador y cuenta. Si el folio ya está guardado, abrirlo desde el último pesaje o buscarlo en **Historial**. El emisor puede iniciar una primera impresión pendiente. Para reimprimir o anular, se exige el permiso correspondiente y un motivo. La anulación es definitiva.

**Prueba física por red.** El folio 980006 salió centrado y sin recortes en el adhesivo de 40 × 30 mm. El importe de Bs 1,47 corresponde a 0,070 kg de pollo a Bs 21,00/kg. El lector devolvió 980006. Queda confirmar el retorno a cero entre bolsas.

### 4. Incorporar las bolsas al carrito

- Unificar el procesamiento del lector USB, entrada por teclado y cámara en Ventas y POS Visual. Resolver el código interno por coincidencia exacta y comprobar estado y sucursal.
- Añadir una línea por bolsa aunque dos tengan el mismo producto, peso y precio. Mostrar el folio, kg, Bs/kg e importe. Permitir quitar la línea. Para corregir el peso, anular y volver a pesar.
- Evitar duplicados en el mismo ticket e informar si la etiqueta ya está en otro ticket abierto de la caja. Conservar la referencia al restaurar el carrito y volver a validarla. Escanear una bolsa nunca inicia otro pesaje.

**Criterio de salida:** dos bolsas idénticas con folios distintos se agregan por separado. Leer dos veces un mismo folio suma una sola bolsa. Un código inexistente, anulado, cobrado o de otra sucursal muestra el motivo.

#### Prueba de la fase 4 en la caja local

1. Entrar en la sucursal que emitió el folio con permiso de Ventas o POS Visual. Usar el buscador de productos con lector USB o teclado y Enter. El botón **Escanear** abre la cámara.
2. Probar el folio pendiente `980006` en la sucursal 1. Debe aparecer **Pollo entero 1 kg**, 0,070 kg × Bs 21,00/kg y Bs 1,47 sin abrir el diálogo de la balanza. El precio y peso de la bolsa quedan fijos. La papelera quita la línea sin anular el folio.
3. Repetir la lectura en el mismo ticket y en otro ticket abierto. El sistema debe avisar sin incrementar el total. Al recargar o cambiar entre pantallas se vuelve a consultar cada etiqueta. Si se interrumpe la conexión, se conserva la línea sin sumar su importe hasta que se valide mediante **Reintentar**.
4. La consulta `GET /api/ventas/pesajes/{codigo}` usa la sucursal activa y devuelve únicamente los datos de venta de un folio pendiente. El control de tickets duplicados se limita al carrito de la caja. El escaneo no reserva existencias ni bloquea otras cajas.
5. Los tickets con bolsas se cobran en línea. Si hay una lectura inválida, volver a validarla o quitarla para continuar con los demás productos.

### 5. Proteger el cobro y la conciliación

- Integrar los folios con la transacción de `VentasService`. Bloquear los pesajes en orden consistente, comprobar que siguen pendientes y reconstruir sus líneas con los datos registrados. Rechazar folios repetidos y alteraciones de cantidad o precio.
- Guardar venta, detalle, descuento de stock y estado cobrado en la misma transacción. Reutilizar el identificador de venta en reintentos. Ante un error, revertir el conjunto y conservar el carrito. Revalidar antes de iniciar un pago externo y contemplar la conciliación de pagos ya autorizados.
- Una devolución o cancelación de venta conserva el vínculo histórico con la bolsa. El código original queda bloqueado para un nuevo cobro. Las etiquetas pendientes pueden anularse con motivo.
- Incorporar un listado por fecha, operador y estado con kilos e importes pendientes, cobrados y anulados. Identificar el ticket asociado a cada bolsa cobrada.

**Criterio de salida:** ante dos cajas intentando cobrar el mismo folio, se registra una sola venta de esa bolsa y un solo descuento de stock. Comprobar también caída de red, stock insuficiente, reintento tras perder la respuesta, devolución y reimpresión.

#### Operación en caja y pruebas locales

1. Abrir Ventas o POS Visual. Escanear una etiqueta pendiente y añadir los demás productos. Para reproducir la prueba, usar 0,070 kg de pollo a Bs 21,00/kg y una leche de Bs 6,50. El total sin ajustes debe ser Bs 7,97. La validación al pulsar **F12** consulta las etiquetas y el stock sin reservarlos.
2. En una caja de pruebas, ingresar Bs 10 en efectivo y confirmar una vez. El cambio esperado es Bs 2,03. **Confirmar cobro** registra una venta y mueve el inventario de esa instalación. Comprobar en el detalle el folio impreso y el ticket asociado. Con permiso de Facturas se puede imprimir el comprobante de venta. Una etiqueta ya cobrada no se vuelve a emitir.
3. Si la respuesta se pierde, conservar los datos del navegador. En la misma caja, con el mismo usuario y sucursal, elegir **Recuperar cobro**. El sistema vuelve a enviar exactamente el intento guardado y devuelve el ticket existente o completa la operación pendiente. Nunca pedir al cliente un segundo pago. Las bolsas se excluyen de la sincronización automática sin conexión.
4. Para bolsas, usar QR dinámico y comprobar la confirmación por el importe exacto. Una autorización externa puede llegar antes de que otra caja complete la venta. Ante un rechazo, guardar la referencia QR o el comprobante del terminal de tarjeta, verificar la venta y conciliar manualmente con el responsable. No se ejecutan devoluciones bancarias automáticas.
5. En **Pesaje → Historial**, filtrar por fecha de emisión, operador y estado. Los totales corresponden al peso y al importe de las etiquetas originales, antes de los ajustes del ticket. Al devolver o cancelar la venta se repone la cantidad correspondiente. El folio conserva el vínculo al ticket y el estado cobrado. Para vender otra vez el producto hace falta una etiqueta nueva.

La migración `2026_12_12_000001_add_hash_solicitud_to_ventas.php` añade una columna opcional para detectar cambios al reintentar. Aplicarla junto con la migración de pesajes antes de servir el nuevo código. Las pruebas de concurrencia se ejecutan únicamente en `minimarket_laravel_test` con dos procesos PHP y conexiones independientes.

### 6. Piloto y publicación

1. Ejecutar pruebas de Laravel y Vue con datos aislados. Verificar los permisos, la precisión de gramos y centavos, los tickets mixtos y la compatibilidad con la lectura EAN-13 anterior.
2. Realizar el recorrido físico con una balanza, la impresora, un lector y dos sesiones de caja. Comparar etiqueta, carrito, comprobante, movimientos de stock y listado de pesajes.
3. Publicar con respaldo y activación por sucursal. Habilitar primero carnicería. Si se necesita detener la emisión, conservar la consulta y el cobro de etiquetas pendientes hasta conciliarlas.

#### Operación del piloto

- En **Configuración → Báscula**, seleccionar la sucursal y activar la lectura y **Emitir etiquetas de carnicería**. La emisión queda inicialmente desactivada en sucursales nuevas. El acceso del operador requiere el permiso de pesaje. Reservar la anulación y reimpresión para responsables autorizados.
- Usar el mismo sitio y la misma sucursal en los tres puestos. No mezclar adhesivos de demostración o de otra instalación con las bolsas para venta. La base de datos de Windows y la de Linux son independientes.
- Abrir **Carnicería**. Verificar cero estable y elegir la alineación para el dispositivo actual. En el dominio HTTPS se usa inicialmente **En la balanza**. Seleccionar **PC por red** al utilizar la impresora compartida desde otra computadora. Verificar el perfil L60 de 40 × 30 mm.
- Para una venta autorizada, pesar una bolsa, comparar el peso con el visor y retirar la bolsa tras imprimir. Esperar el retorno a cero. Escanear el mismo adhesivo en dos sesiones independientes de caja. Confirmar el pago solo en la primera. La segunda debe rechazar el folio al pulsar F12. Retirar la línea de la segunda caja sin solicitar otro pago.
- Comparar el importe y el identificador del adhesivo con el comprobante y **Carnicería → Historial**. Verificar un solo movimiento de salida por el peso vendido en el kardex. Registrar código, ticket, peso e importe de la prueba en el control del piloto.
- Ante incidencias, desactivar únicamente **Emitir etiquetas de carnicería** y guardar. Recargar Carnicería. Seguir conciliando bolsas emitidas en el historial y en caja. No revertir las migraciones ni importar el respaldo sobre ventas posteriores. Si se necesita restaurar código, comparar primero los tickets y pesajes registrados después del respaldo y mantener una vía de consulta para los pendientes.
