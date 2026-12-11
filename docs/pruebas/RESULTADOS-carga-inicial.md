# Resultados — Carga inicial (Paso 5 y 6)

Fecha: 2026-12-11. Rama: `carga-inicial` (desde `main`). Entorno de prueba: base **`minimarket_prueba_produccion`** (utf8mb4), separada de `minimarket_laravel`.
Servidor de prueba: `http://127.0.0.1:8002`. Navegador automatizado: Edge headless por CDP. Capturas: `docs/pruebas/capturas/carga-inicial/`.

> La base `minimarket_laravel` no se modificó: los conteos finales siguen en 11 productos, 23 ventas y 4 usuarios. Un primer arranque accidental del servidor 8002 tomó la conexión real solo para lecturas; no se ejecutaron seeds ni escrituras y se reinició con `DB_DATABASE=minimarket_prueba_produccion` explícito.

## Resumen

| Paso | Resultado | Evidencia |
|---|---|---|
| 1. Normalización | **OK** | 13 tests unitarios de `CargaInicial`; `php artisan test` 111/784. |
| 2. Configuración única | **OK** | `ConfiguracionInicialTest`: 35 claves de desarrollo idénticas; producción 38. |
| 3. Seeders | **OK** | `CargaInicialTest`: 8 tests de integración; producción idempotente, sin sobrescritura y con avisos de valores inseguros. |
| 4. `.env.example`, `.gitignore`, README | **OK** | `.env.*` ignorados y `!/.env.example`; README con desarrollo/producción/respaldos. |
| 5. Base aparte | **OK** | `migrate --seed` en `minimarket_prueba_produccion`; UI completa en 8002. |
| 6. Verificación final | **OK** | `DemoSeeder` en base temporal; suites finales verdes. |

## Paso 5 — Base de producción aparte

Base creada:
```sql
CREATE DATABASE minimarket_prueba_produccion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Entorno temporal `.env.prueba-produccion` (ignorado por git, eliminado al terminar):
- `APP_ENV=production`, `APP_DEBUG=false`.
- `DB_DATABASE=minimarket_prueba_produccion`.
- `CARGA_INICIAL=production`.
- Datos de negocio, admin, PIN y fondo **inventados para la prueba**; no se guardaron en el repositorio.

Comando y salida completa:
- `docs/pruebas/e2e/logs/carga-inicial/paso5-migrate-seed.txt`
```bat
php artisan migrate --seed --force --env=prueba-produccion
```
Resultado: migraciones OK; `Carga inicial: produccion`; `Base de datos: minimarket_prueba_produccion`; sucursal creada; admin creado; **38** claves de configuración; **5** categorías; departamento General creado.

Conteos después de la primera carga:
```sql
SELECT (SELECT COUNT(*) FROM sucursales) sucursales,
       (SELECT COUNT(*) FROM usuarios) usuarios,
       (SELECT COUNT(*) FROM configuraciones) configuraciones,
       (SELECT COUNT(*) FROM gastos_categorias) categorias,
       (SELECT COUNT(*) FROM departamentos) departamentos,
       (SELECT COUNT(*) FROM productos) productos,
       (SELECT COUNT(*) FROM clientes) clientes,
       (SELECT COUNT(*) FROM ventas) ventas,
       (SELECT COUNT(*) FROM caja_turnos) turnos;
-- 1 | 1 | 38 | 5 | 1 | 0 | 0 | 0 | 0
```

Configuración clave:
```sql
SELECT clave, valor FROM configuraciones
WHERE clave IN ('nombre_negocio','qr_simulado','qr_habilitado','habilitar_puntos','bascula_habilitada','pin_administrativo','fondo_inicial_caja');
-- nombre_negocio = Minimarket Prueba
-- qr_simulado = 0, qr_habilitado = 0, habilitar_puntos = 0, bascula_habilitada = 0
-- pin_administrativo = 8642 (inventado), fondo_inicial_caja = 0
```

### Idempotencia

Segunda ejecución:
```bat
php artisan db:seed --force --env=prueba-produccion
```
Salida: `docs/pruebas/e2e/logs/carga-inicial/paso5-seed-repetido.txt`.
- Sucursal reutilizada, admin ya existía, **0** claves agregadas, **0** categorías, departamento ya existía.
- Conteos siguen: 1 sucursal, 1 usuario, 38 configuraciones, 5 categorías, 1 departamento.

### Errores esperados

1. **Desarrollo en APP_ENV=production**:
   - Se cambió `CARGA_INICIAL=desarrollo` en el `.env` temporal.
   - `php artisan db:seed --force --env=prueba-produccion` → **exit 1**.
   - Mensaje: “No se cargan datos de prueba (usuarios admin/admin, demo/demo) en un entorno de producción.”
   - Conteos permanecen 1/1; log: `docs/pruebas/e2e/logs/carga-inicial/paso5-error-desarrollo.txt`.

2. **PIN 1234 en base vacía**:
   - Base `minimarket_prueba_produccion_pin` creada vacía, `.env.prueba-produccion-pin` con el mismo admin y `PIN_ADMINISTRATIVO=1234`.
   - `php artisan migrate --seed --force --env=prueba-produccion-pin` → **exit 1**.
   - Mensaje: “Datos de producción inválidos: PIN_ADMINISTRATIVO es demasiado obvio.”
   - Conteos en esa base: **0** sucursales, **0** usuarios, **0** configuraciones, **0** categorías, **0** departamentos.
   - Log: `docs/pruebas/e2e/logs/carga-inicial/paso5-error-pin.txt`.

### Prueba funcional con navegador

Resultados (`docs/pruebas/e2e/carga-inicial-produccion.json`):

| Caso | Resultado | Evidencia |
|---|---|---|
| Login sin credenciales demo | **OK** | `Paso5-login.png` |
| Menú, título y Dashboard con nombre del negocio; sin datos iniciales | **OK** | `Paso5-dashboard.png` |
| Configuración → Pagos QR deshabilitado | **OK** | `Paso5-qr-config.png` |
| Crear producto | **OK** | `Paso5-producto.png` |
| Abrir caja y vender en efectivo; sin “Simular pago” | **OK** | `Paso5-caja.png`, `Paso5-venta.png` |
| Cerrar caja con arqueo | **OK** | `Paso5-cierre.png` |
| Importar 3 productos desde CSV | **OK** | `Paso5-importar.png` |

Datos creados **solo en la base de prueba**:
- Producto `Producto Carga Inicial` (código `900000000001`, stock 5).
- Productos importados `900000000101`, `900000000102`, `900000000103`.
- Venta `SC-00001`, total 10,00, efectivo exacto, estado completada.
- Turno de caja 1, fondo 0, cerrado con efectivo real 10 y diferencia 0.

### Limpieza del Paso 5

- `DROP DATABASE minimarket_prueba_produccion;`
- `DROP DATABASE minimarket_prueba_produccion_pin;`
- `.env.prueba-produccion`, `.env.prueba-produccion-pin` y el CSV temporal eliminados.
- Servidor 8002 detenido.
- Perfiles de navegador de prueba eliminados.

## Paso 6 — Verificación final

`DemoSeeder` en base temporal `minimarket_prueba_demo` (creada, migrada, sembrada y borrada):
```bat
php artisan migrate --force
php artisan db:seed --class=DemoSeeder --force
```
Conteos: **2 sucursales, 4 usuarios, 9 productos, 70 configuraciones, 5 departamentos, 3 categorías, 2 clientes, 2 proveedores**. Log: `docs/pruebas/e2e/logs/carga-inicial/paso6-demo-seeder.txt`.

Suites finales:
- `npm run lint:ui` → **OK** (43 archivos)
- `npm run build` → **OK**
- `npm test` → **52/52**
- `php artisan test` → **111 passed (784 assertions)**

## Archivos y estado

- Script e2e: `docs/pruebas/e2e/carga-inicial-produccion.mjs`.
- JSON de resultados: `docs/pruebas/e2e/carga-inicial-produccion.json`.
- Logs: `docs/pruebas/e2e/logs/carga-inicial/`.
- Capturas: `docs/pruebas/capturas/carga-inicial/` (8 PNG).
- No se hizo merge. No se restauró ningún respaldo.
