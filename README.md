# Minimarket POS

Sistema de punto de venta para minimarket (Laravel 12 + Inertia + Vue 3 + MySQL).

## Requisitos

- PHP 8.2+ con extensiones habituales de Laravel.
- Composer.
- Node.js 20+ y npm.
- MySQL/MariaDB (Laragon en Windows).

## Desarrollo

1. Crear la base de datos:

   ```sql
   CREATE DATABASE minimarket_laravel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Preparar el entorno (PowerShell/CMD):

   ```bat
   copy .env.example .env
   composer install
   php artisan key:generate
   ```

   En bash: `cp .env.example .env`.

3. Revisar en `.env` la conexión MySQL y dejar `CARGA_INICIAL=desarrollo`. Después:

   ```bat
   php artisan migrate --seed
   php artisan storage:link
   npm install
   npm run build
   php artisan serve --port=8000
   ```

4. Abrir `http://127.0.0.1:8000`. Credenciales demo: `demo/demo`, `admin/admin`, cajeros `elias/elias` y `roger/roger`. El PIN administrativo demo es `1234`.

`php artisan migrate --seed` carga los datos de prueba. También se puede ejecutar solo con `php artisan db:seed` o `php artisan db:seed --class=DemoSeeder`.

## Producción (negocio nuevo)

1. Crear la base:

   ```sql
   CREATE DATABASE minimarket_laravel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Copiar `.env.example` a `.env` y configurar:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL` con la dirección real.
   - Conexión MySQL.
   - `CARGA_INICIAL=produccion`.
   - `NEGOCIO_NOMBRE`, `NEGOCIO_NIT`, `NEGOCIO_DIRECCION`, `NEGOCIO_TELEFONO`, `SUCURSAL_NOMBRE`.
   - `ADMIN_NOMBRE`, `ADMIN_USUARIO` y `ADMIN_PASSWORD` (mínimo 8 caracteres, no obvia).
   - `PIN_ADMINISTRATIVO` (4 a 6 dígitos, no `1234` ni similares).
   - `FONDO_INICIAL_CAJA`.

3. Instalar:

   ```bat
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --seed --force
   php artisan storage:link
   npm ci
   npm run build
   ```

4. **Borrar `ADMIN_PASSWORD` y `PIN_ADMINISTRATIVO` del `.env`** después de la instalación. El sistema no los vuelve a leer.

   > No ejecutes `php artisan config:cache` antes de borrarlos: ese comando guarda los valores del `.env` en texto plano dentro de `bootstrap/cache/config.php`. Si ya lo habías ejecutado, borra las variables y vuelve a ejecutar `php artisan config:cache` para regenerar la caché sin secretos.

5. Recién ahora cachear la configuración:

   ```bat
   php artisan config:cache
   ```

6. Entrar con el admin creado y cargar los productos desde **Productos → Importar** (plantilla CSV). Activar báscula y pagos QR desde Configuración si corresponde.

La carga de producción no borra ni sobrescribe datos: si ya existe una sucursal, un usuario o una clave de configuración, la conserva y solo completa lo que falta.

## Respaldos

Crear el respaldo con `--result-file` (no usar `>` en PowerShell: guarda en UTF-16 y daña los acentos):

```bat
mysqldump -u root --default-character-set=utf8mb4 --result-file=storage\app\private\backups\respaldo.sql minimarket_laravel
```

Restaurar:

```bat
mysql -u root --default-character-set=utf8mb4 minimarket_laravel -e "source storage/app/private/backups/respaldo.sql"
```

## Verificación

```bat
npm run lint:ui
npm run build
npm test
php artisan test
```
