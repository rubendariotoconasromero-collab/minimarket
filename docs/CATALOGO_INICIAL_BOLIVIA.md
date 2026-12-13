# Catálogo inicial — 1200 productos

Fecha: 2026-12-13. Estado: **cargado en la base local de revisión `minimarket_catalogo_revision`; producción pendiente**.

## Decisiones aplicadas

- **1200 SKU** típicos de un minisuper boliviano.
- Los **25 productos de muestra conservan su imagen**; los **1175 nuevos no tienen imagen** por decisión de esta carga.
- Imágenes de los 25: genéricas, creadas para el proyecto y con licencia registrada.
- Almacenamiento local en `storage/app/public/uploads/productos/`.
- **Cerveza, vino y singani incluidos**; cigarrillos y tabaco excluidos.
- Las variantes por cantidad, peso o medida son **SKU separados**, porque el sistema no tiene un modelo de variantes.
- Códigos internos EAN-13 `299...` para unidades y PLU de 5 dígitos para granel.
- Precios estimados en bolivianos, revisables antes de producción.

## Archivos

| Archivo | Contenido |
|---|---|
| `database/data/catalogo_minisuper_bolivia.csv` | 1200 productos, 16 columnas |
| `database/data/catalogo-imagenes/` | 25 imágenes PNG de 800×800 px |
| `database/data/LICENCIAS.csv` | 25 licencias, una por imagen |

## Distribución

| Departamento | Existentes | Nuevos | Total |
|---|---:|---:|---:|
| Abarrotes | 5 | 265 | 270 |
| Bebidas | 4 | 176 | 180 |
| Lácteos y huevos | 4 | 86 | 90 |
| Panadería | 1 | 49 | 50 |
| Carnes y embutidos | 2 | 83 | 85 |
| Frutas y verduras | 1 | 74 | 75 |
| Limpieza | 3 | 107 | 110 |
| Cuidado personal | 3 | 92 | 95 |
| Snacks y golosinas | 2 | 98 | 100 |
| Congelados | 0 | 55 | 55 |
| Bebés | 0 | 50 | 50 |
| Mascotas | 0 | 40 | 40 |
| **Total** | **25** | **1175** | **1200** |

El seeder de producción crea además el departamento `General`, que queda sin productos.

## Variantes y medidas

El catálogo incluye presentaciones distintas como SKU independiente:

- Arroz de 500 g, 1 kg, 2 kg, 5 kg, 10 kg y 20 kg.
- Aceite de 500 ml, 900 ml, 1 L, 2 L, 3 L, 5 L y 10 L.
- Leche de 200 ml, 400 ml, 800 ml, 1 L, 1.5 L y 2 L.
- Huevos de 6, 12, 18 y 30 unidades.
- Papel higiénico de 2, 4, 6, 12 y 24 rollos.
- Detergente de 250 g a 5 kg.
- Pañales tallas P, M y G en packs de 30, 50 y 80 unidades.
- Gaseosas y aguas desde 250 ml hasta 20 L.
- Cervezas de 330 ml, 600 ml y 1 L; vinos de 750 ml y 1.5 L; singani de 500 ml y 750 ml.
- Carnes, frutas, verduras y quinua a granel, con precio por kilo y PLU.

Resumen: **100 SKU a granel** (97 nuevos + 3 de muestra) y **367 perecederos** con lote y vencimiento.

## Validación

```bash
php artisan catalogo:validar --esperados=1200 --permitir-sin-imagen
```

Resultado: **1200 productos, 12 departamentos y `Catálogo válido.`**

Comprueba:

- encabezado con las 16 columnas;
- códigos de 5 a 14 dígitos, únicos y sin prefijo `20`;
- descripciones, departamentos y proveedores;
- costo, precio, mayoreo, stock, mínimo y máximo;
- `tipo_venta` `unidad` o `granel`;
- PLU de 5 dígitos, único e igual al código en productos a granel;
- fecha futura en perecederos;
- imágenes existentes, de 800 x 800 px y máximo 150 KB;
- una licencia por imagen, sin imágenes ni licencias huérfanas.

Con `--permitir-sin-imagen`, las filas con `imagen_archivo` vacío son válidas. Sin esa opción, la imagen sigue siendo obligatoria.

## Validador e importador

### Validar

```bash
php artisan catalogo:validar \
  --file=database/data/catalogo_minisuper_bolivia.csv \
  --images=database/data/catalogo-imagenes \
  --licencias=database/data/LICENCIAS.csv \
  --esperados=1200 \
  --permitir-sin-imagen
```

### Importar

Primero en simulación:

```bash
php artisan catalogo:importar \
  --file=database/data/catalogo_minisuper_bolivia.csv \
  --images=database/data/catalogo-imagenes \
  --licencias=database/data/LICENCIAS.csv \
  --sucursal=1 \
  --esperados=1200 \
  --permitir-sin-imagen \
  --dry-run
```

Luego, con respaldo previo:

```bash
php artisan catalogo:importar \
  --file=database/data/catalogo_minisuper_bolivia.csv \
  --images=database/data/catalogo-imagenes \
  --licencias=database/data/LICENCIAS.csv \
  --sucursal=1 \
  --esperados=1200 \
  --permitir-sin-imagen \
  --force
```

Este worktree usa `APP_ENV=production`, así que las importaciones reales requieren `--force`. La simulación con `--dry-run` no lo requiere.

El importador:

- vuelve a validar antes de escribir;
- crea departamentos y proveedores faltantes;
- copia solo las imágenes presentes y guarda su ruta en `productos.imagen`;
- deja `imagen = ''` en los productos sin imagen;
- crea la fila de stock por sucursal;
- registra stock inicial, lote y Kardex con `StockService`;
- omite los códigos existentes y no sobrescribe precios, stock ni imágenes;
- si una imagen ya existe con otro contenido, se detiene sin reemplazarla;
- usa una transacción y elimina las imágenes copiadas si falla;
- rechaza códigos usados por etiquetas de pesaje;
- en producción exige `--force` después del respaldo.

La segunda ejecución debe reportar `Productos creados: 0` y los 1200 códigos como omitidos.

## Base de revisión

Se creó una base local separada para revisar el catálogo limpio, sin los productos demo:

- Base: `minimarket_catalogo_revision`
- Instalación: `php artisan migrate --seed --force` con `CARGA_INICIAL=produccion`
- Sucursal: `Sucursal Central` (ID 1)
- Usuario: `admin`
- La contraseña y el PIN se entregaron en el chat y no se guardan en el repositorio.
- `ADMIN_PASSWORD` y `PIN_ADMINISTRATIVO` se retiraron del `.env` después de crear el admin. Para reinstalar desde cero hay que definirlos de nuevo.

Resultado de la carga:

```text
Productos creados:        1200
Productos omitidos:          0
Departamentos creados:      12
Proveedores creados:        27
Imágenes reutilizadas:      25
Imágenes copiadas:           0
Lotes creados:             367
Movimientos de Kardex:    1200
```

Verificación posterior:

```text
productos=1200
con_imagen=25
sin_imagen=1175
departamentos=13 (12 del catálogo + General)
proveedores=27
stock_rows=1200
stock_positivo=1200
lotes=367
kardex=1200
granel=100
perecederos=367
descripciones_duplicadas=0
imagenes_faltantes=0
```

La app de revisión se ejecuta con:

```bash
php artisan serve --port=8001
```

Y se abre en `http://127.0.0.1:8001`.

El `.env` de este worktree apunta a `minimarket_catalogo_revision`. La app de `laravel-app` en el puerto 8000 sigue usando `minimarket_laravel`.

## Pruebas

La rama incluye:

- `tests/Unit/ValidadorCatalogoTest.php` — reglas, catálogo real, modo sin imagen y comando de validación.
- `tests/Feature/CatalogoImportarTest.php` — imágenes, stock, lotes, Kardex, idempotencia, no sobrescritura, falta de imagen, simulación y colisión de imágenes.
- `tests/Support/CatalogoFixture.php` — generación de CSV e imágenes temporales.

Resultado: suite completa con **152 pruebas y 1159 aserciones en verde**, incluidas 18 pruebas nuevas del catálogo.

## Pendiente antes de producción

1. Revisar visualmente los 1200 productos en la app de revisión.
2. Ajustar nombres, precios, categorías o stock si hace falta.
3. Definir si se generan imágenes para los 1175 productos restantes en una segunda etapa.
4. Desplegar la rama `catalogo-inicial` al servidor.
5. Respaldar base y `storage/app/public`.
6. Importar en producción con `--force`.

No se cargó nada en la base de producción.
