# Plan: carga inicial de datos según el entorno — Minimarket POS

> Para el modelo que lo ejecutará. Proyecto: `C:\laragon\www\minimarket\laravel-app`, rama nueva `carga-inicial` desde `main`.
> Objetivo: que `php artisan migrate --seed` (o `db:seed`) cargue **una de dos bases iniciales** según una variable del `.env`:
> - **desarrollo**: la base de prueba actual (sucursales, usuarios demo, catálogo de ejemplo). Debe quedar **idéntica** a lo que carga hoy `DemoSeeder`.
> - **produccion** (o `production`): **solo los datos operativos** para que el negocio empiece a operar. Sin productos, ventas ni usuarios de prueba.

---

## 0. Reglas

1. No cambiar lógica de negocio, rutas ni pantallas. Solo seeders, configuración, `.env.example`, documentación y tests.
2. `DemoSeeder` debe seguir funcionando con `php artisan db:seed --class=DemoSeeder` y cargar **exactamente los mismos datos** que hoy.
3. La carga de producción **nunca borra ni modifica** datos existentes: si ya hay datos, completa solo lo que falta y lo informa.
4. Un commit por paso. Después de cada uno: `npm run lint:ui`, `npm run build`, `npm test` y `php artisan test`.
5. Ninguna contraseña ni PIN real va en el código ni en el repositorio: solo en `.env`.

---

## 1. Diagnóstico (estado actual)

| # | Hallazgo | Archivo | Consecuencia |
|---|---|---|---|
| H1 | `DatabaseSeeder` es el de la plantilla de Laravel: crea un usuario con `name` y `email`, campos que la tabla `usuarios` **no tiene**. | `database/seeders/DatabaseSeeder.php` | `php artisan db:seed` y `migrate --seed` **fallan**. Los datos de prueba solo se cargan con `--class=DemoSeeder`. |
| H2 | No existe ninguna carga para un negocio real. `DemoSeeder` es la única. | `database/seeders/` | Para empezar a operar habría que borrar a mano los datos de prueba. |
| H3 | `DemoSeeder` deja valores **inseguros para producción**: `qr_simulado = 1` (el botón "Simular pago" da por pagado un QR sin cobrar), `pin_administrativo = 1234` y usuarios `admin/admin`, `demo/demo`, `elias/elias`, `roger/roger`. | `DemoSeeder.php` | Si se usara en el negocio, cualquiera podría cancelar ventas o simular cobros. |
| H4 | Las 35 claves de configuración por sucursal están escritas solo dentro de `DemoSeeder`. | `DemoSeeder.php` | No hay una fuente única de valores por defecto. |
| H5 | El código usa claves que `DemoSeeder` no carga: `rfc_negocio`, `direccion_negocio`, `telefono_negocio`, `ticket_logo`, `bascula_modelo`, `pantalla_cliente_*`, `qr_cuenta`, `qr_username`, etc. Funcionan porque el código les pone un valor por defecto al leerlas. | varios | Correcto hoy, pero conviene que la base de producción traiga las de datos del negocio. |
| H6 | `.env.example` dice `DB_CONNECTION=sqlite`; el proyecto usa MySQL. | `.env.example` | Una instalación nueva copiando `.env.example` no arranca. |
| H7 | `.gitignore` ignora `.env`, `.env.backup` y `.env.production`, pero no otros `.env.*`. | `.gitignore` | Un archivo `.env.prueba-produccion` con contraseñas podría subirse al repositorio. |

---

## 2. Diseño

### 2.1 Variables de entorno

Agregar a `.env.example` (con comentarios en español) y documentar en el README:

```dotenv
# --- Carga inicial de datos (php artisan migrate --seed) ---
# desarrollo = datos de prueba (sucursales, usuarios demo, catálogo de ejemplo)
# produccion = solo lo necesario para operar (también acepta "production")
CARGA_INICIAL=desarrollo

# --- Solo para CARGA_INICIAL=produccion ---
NEGOCIO_NOMBRE="Mi Minimarket"
NEGOCIO_NIT=
NEGOCIO_DIRECCION=
NEGOCIO_TELEFONO=
SUCURSAL_NOMBRE="Sucursal Principal"
ADMIN_NOMBRE="Administrador"
ADMIN_USUARIO=admin
ADMIN_PASSWORD=
PIN_ADMINISTRATIVO=
FONDO_INICIAL_CAJA=0
```

- **Valores aceptados** para `CARGA_INICIAL` (sin distinguir mayúsculas ni espacios): `desarrollo`, `development`, `dev`, `local` → **desarrollo**; `produccion`, `producción`, `production`, `prod` → **produccion**. Cualquier otro valor → error claro que lista los valores válidos.
- **Si falta la variable**: `desarrollo` cuando `APP_ENV` es `local` o `testing`; `produccion` en cualquier otro caso. (Así, olvidarse la variable en un servidor real nunca carga los usuarios demo.)
- Leer las variables en un archivo nuevo **`config/minimarket.php`** (`'carga_inicial' => env('CARGA_INICIAL')`, `'negocio' => [...]`, `'admin' => [...]`, etc.). Los seeders usan `config('minimarket...')`, nunca `env()` directo, para que funcione con `php artisan config:cache`.
- La normalización del valor va en una clase pequeña y testeable: `App\Support\CargaInicial::modo(): string` (`'desarrollo'` | `'produccion'`).

### 2.2 Clases

| Archivo | Rol |
|---|---|
| `app/Support/CargaInicial.php` | Normaliza `CARGA_INICIAL`, aplica el valor por defecto según `APP_ENV` y valida los datos obligatorios de producción. |
| `app/Domain/Configuracion/ConfiguracionInicial.php` | **Fuente única** de las claves de configuración por sucursal: `valores(string $modo, array $negocio = []): array<string,string>`. En `desarrollo` devuelve **exactamente** las 35 claves y valores actuales de `DemoSeeder`. En `produccion`, la tabla de la sección 2.4. |
| `database/seeders/DatabaseSeeder.php` | Reemplazar el contenido de plantilla: lee `CargaInicial::modo()` y llama a `DesarrolloSeeder` o a `ProduccionSeeder`. Muestra en consola qué modo se cargó. |
| `database/seeders/DesarrolloSeeder.php` | Llama a `DemoSeeder` (no duplicar su contenido). |
| `database/seeders/DemoSeeder.php` | Solo un cambio: tomar las claves de configuración de `ConfiguracionInicial::valores('desarrollo')` en vez de su arreglo propio. Todo lo demás, igual. |
| `database/seeders/ProduccionSeeder.php` | Nuevo (sección 2.3). |

### 2.3 Qué carga `ProduccionSeeder`

Solo esto, y solo si no existe ya:

| Tabla | Registros | Origen |
|---|---|---|
| `sucursales` | 1 sucursal activa | `SUCURSAL_NOMBRE`, `NEGOCIO_DIRECCION`, `NEGOCIO_TELEFONO` |
| `usuarios` | 1 usuario **admin** (`rol = admin`, `sucursal_id = null`, `permisos = null`, activo) | `ADMIN_NOMBRE`, `ADMIN_USUARIO`, `Hash::make(ADMIN_PASSWORD)` |
| `configuraciones` | Todas las claves de `ConfiguracionInicial::valores('produccion')` para esa sucursal | Sección 2.4 |
| `gastos_categorias` | General, Transporte, Servicios básicos, Alquiler, Sueldos | Fijo (editable luego en Configuración → Cat. gastos) |
| `departamentos` | General | Fijo (para poder crear productos con un departamento) |

**No carga**: productos, stock, lotes, kardex, proveedores, clientes, ventas, turnos de caja, compras, cotizaciones ni promociones. Los productos se cargan después desde **Productos → Importar** (ya existe la plantilla CSV) o a mano. "Público General" no es un registro: es la venta sin cliente.

**Validaciones antes de escribir nada** (si alguna falla, se detiene con un mensaje claro y no inserta nada):
- `ADMIN_PASSWORD`: obligatoria, mínimo 8 caracteres, distinta de `ADMIN_USUARIO` y de valores obvios (`admin`, `password`, `12345678`, `demo`, el nombre del negocio).
- `PIN_ADMINISTRATIVO`: obligatorio, 4 a 6 dígitos, distinto de `0000`, `1234`, `1111`, `123456`.
- `NEGOCIO_NOMBRE`, `SUCURSAL_NOMBRE`, `ADMIN_USUARIO`: no vacíos.
- `FONDO_INICIAL_CAJA`: número ≥ 0.

**Idempotencia** (se puede ejecutar dos veces sin duplicar nada):
- Si ya hay al menos una sucursal: no crea otra; usa la primera activa para completar configuración.
- Si ya existe el usuario `ADMIN_USUARIO`: no lo crea ni le cambia la contraseña; lo informa.
- Configuración: inserta solo las claves que faltan (`insertOrIgnore` sobre `sucursal_id` + `clave`); **nunca sobrescribe** un valor existente.
- Categorías y departamento: solo si no existe uno con ese nombre.
- Todo dentro de una transacción.

**Al terminar**, mostrar en consola: sucursal creada o reutilizada, usuario admin, cuántas claves de configuración se agregaron, y dos avisos: "Borra ADMIN_PASSWORD y PIN_ADMINISTRATIVO del .env después de la instalación" y "Carga tus productos desde Productos → Importar".

### 2.4 Configuración inicial de producción

Mismas claves que desarrollo; **en negrita lo que cambia**:

| Clave | Desarrollo (hoy) | Producción | Motivo |
|---|---|---|---|
| `nombre_negocio` | Minimarket | **`NEGOCIO_NOMBRE`** | Datos reales |
| `rfc_negocio`, `direccion_negocio`, `telefono_negocio` | (no se cargan) | **`NEGOCIO_NIT`, `NEGOCIO_DIRECCION`, `NEGOCIO_TELEFONO`** | Datos reales para el ticket |
| `ticket_encabezado` | Minimarket | **`NEGOCIO_NOMBRE`** | Ticket con el nombre real |
| `pin_administrativo` | 1234 | **`PIN_ADMINISTRATIVO`** | Seguridad |
| `fondo_inicial_caja` | 250 | **`FONDO_INICIAL_CAJA`** (por defecto 0) | Cada negocio decide |
| `qr_simulado` | 1 | **0** | **Crítico**: en producción no debe existir "Simular pago" |
| `qr_habilitado` | 1 | **0** | Se activa cuando haya credenciales del banco (Configuración → Pagos QR) |
| `habilitar_puntos` | 1 | **0** | Programa de puntos: decisión del negocio |
| `bascula_habilitada` | 1 | **0** | Se activa en Configuración → Báscula si se usa |
| Resto (moneda Bs, decimales 2, IVA 13, ticket 80 mm, pie del ticket, vencimientos, proveedores, costeo, `permitir_venta_sin_stock = 0`, prefijo de báscula 20 / tipo precio, sincronizar productos, alertas de voz/bip, etc.) | igual | igual | Valores razonables; se cambian desde Configuración |

Las credenciales del banco (`qr_username`, `qr_password`, `qr_apikey`, `qr_cuenta`…) **no** se cargan: se ingresan en la pantalla de Pagos QR.

### 2.5 Protección contra errores graves

- Si `APP_ENV=production` y el modo resultante es **desarrollo** → detener con error: "No se cargan datos de prueba (usuarios admin/admin, demo/demo) en un entorno de producción". No dar forma de saltarlo.
- `DatabaseSeeder` imprime siempre el modo y el nombre de la base de datos (`DB_DATABASE`) antes de cargar.
- `.gitignore`: agregar `/.env.*` y `!/.env.example`, para que ningún archivo de entorno con contraseñas se suba (H7).

---

## 3. Pasos

### Paso 1 — Configuración y normalización
- `config/minimarket.php`, `app/Support/CargaInicial.php`.
- Tests unitarios (`tests/Unit/CargaInicialTest.php`): cada alias → modo correcto; valor inválido → excepción con la lista de valores válidos; variable vacía con `APP_ENV=local` → desarrollo; con `APP_ENV=production` → produccion; `APP_ENV=production` + `desarrollo` → excepción.

### Paso 2 — Fuente única de configuración
- `ConfiguracionInicial::valores()`.
- `DemoSeeder` usa `valores('desarrollo')`.
- Test: `valores('desarrollo')` es **idéntico** (mismas 35 claves y valores) al arreglo que tenía `DemoSeeder` (copiar ese arreglo literal en el test como referencia). Test: `valores('produccion')` tiene `qr_simulado = '0'`, `qr_habilitado = '0'`, el PIN y el nombre recibidos, y las mismas claves que desarrollo más las de datos del negocio.

### Paso 3 — Seeders
- `DatabaseSeeder` (despachador), `DesarrolloSeeder`, `ProduccionSeeder` según 2.3.
- Tests de integración (`tests/Feature/CargaInicialTest.php`). Los tests usan `DatabaseTransactions` sobre una base que ya tiene datos; dentro de cada test, **con `SET FOREIGN_KEY_CHECKS=0`**, vaciar con `DELETE` (no `TRUNCATE`, que no se deshace) las tablas `usuarios`, `sucursales`, `configuraciones`, `gastos_categorias` y `departamentos`, ejecutar el seeder y verificar; el rollback deja la base como estaba. Casos:
  1. Producción en base vacía → 1 sucursal, 1 admin (`Hash::check` con la contraseña), configuración completa con `qr_simulado = '0'`, 5 categorías, 1 departamento; **la cantidad de productos, clientes y ventas no cambia**.
  2. Producción ejecutada dos veces → sigue habiendo 1 sucursal y 1 admin; un valor de configuración cambiado entre las dos ejecuciones **no se sobrescribe**.
  3. Producción sin `ADMIN_PASSWORD`, con contraseña débil o con PIN `1234` → excepción y **ninguna** fila insertada.
  4. `DatabaseSeeder` con `carga_inicial = desarrollo` → mismos conteos que `DemoSeeder` (2 sucursales, 4 usuarios, 9 productos, 70 claves de configuración).
  5. `APP_ENV=production` + desarrollo → excepción.

### Paso 4 — `.env.example`, `.gitignore` y documentación
- `.env.example`: MySQL (`DB_CONNECTION=mysql`, `DB_DATABASE=minimarket_laravel`, `DB_USERNAME=root`, `DB_PASSWORD=`) y el bloque de la sección 2.1.
- `.gitignore`: sección 2.5.
- `README.md` (reemplazar el texto genérico de Laravel por uno del proyecto) con dos procedimientos:
  - **Desarrollo**: `cp .env.example .env`, `php artisan key:generate`, crear la base, `php artisan migrate --seed`, `php artisan storage:link`, `npm install`, `npm run build`. Credenciales demo.
  - **Producción (negocio nuevo)**: crear la base con `CREATE DATABASE … CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`; en `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `CARGA_INICIAL=produccion` y los datos del negocio; `php artisan key:generate`, `php artisan migrate --seed --force`, `php artisan storage:link`, `npm ci && npm run build`, `php artisan config:cache`; **borrar `ADMIN_PASSWORD` y `PIN_ADMINISTRATIVO` del `.env`**; primer ingreso con el admin; cargar productos (Importar CSV), activar báscula y QR si corresponde.
  - **Respaldos**: `mysqldump -u root --default-character-set=utf8mb4 --result-file=respaldo.sql minimarket_laravel` (nunca `>` en PowerShell: guarda en UTF-16 y daña los acentos) y restaurar con `mysql -u root --default-character-set=utf8mb4 minimarket_laravel -e "source respaldo.sql"`.

### Paso 5 — Prueba real en una base aparte (no tocar `minimarket_laravel`)
1. Crear la base `minimarket_prueba_produccion` (utf8mb4).
2. Crear `.env.prueba-produccion` (ignorado por git gracias al Paso 4) copiando `.env`, con `APP_ENV=production`, `APP_DEBUG=false`, `DB_DATABASE=minimarket_prueba_produccion`, `CARGA_INICIAL=production` (probar el alias en inglés) y datos de negocio de prueba (contraseña y PIN válidos inventados para la prueba).
3. `php artisan migrate --seed --force --env=prueba-produccion`. Guardar la salida en el informe.
4. Repetir `php artisan db:seed --force --env=prueba-produccion` → no duplica nada (comprobar conteos por SQL).
5. Probar los errores: con `CARGA_INICIAL=desarrollo` en ese entorno de producción → debe negarse; con PIN `1234` en una base vacía → debe negarse sin insertar.
6. `php artisan serve --port=8002 --env=prueba-produccion` y con el navegador automatizado:
   - el login **no** muestra credenciales demo; el menú y la pestaña muestran `NEGOCIO_NOMBRE`;
   - entrar con el admin configurado; Dashboard sin productos ni alertas;
   - Configuración → Pagos QR: QR deshabilitado y **sin** botón "Simular pago" en el cobro;
   - crear un producto, abrir caja, vender en efectivo, cerrar caja con arqueo → todo funciona;
   - Productos → Importar con la plantilla CSV y 3 productos → se cargan.
7. Escribir `docs/pruebas/RESULTADOS-carga-inicial.md` con la salida de los comandos, consultas SQL de conteo y capturas en `docs/pruebas/capturas/carga-inicial/`.
8. Al final: borrar la base `minimarket_prueba_produccion` y el archivo `.env.prueba-produccion`, y anotarlo en el informe.

### Paso 6 — Verificación final
- `php artisan test`, `npm test`, `npm run lint:ui`, `npm run build` en verde.
- `php artisan db:seed --class=DemoSeeder` sigue funcionando (en la base de tests o en una base temporal, **no** en `minimarket_laravel`).
- Detenerse y avisar para revisión. No hacer merge.

---

## 4. Fuera de alcance (anotar como pendiente si aparece)

- Guardar el PIN administrativo con hash (hoy se guarda en texto plano en `configuraciones` y se compara directo).
- Obligar al admin a cambiar la contraseña en el primer ingreso (requiere una columna nueva en `usuarios`).
- Un comando `php artisan minimarket:instalar` que haga toda la instalación de producción en un solo paso.
