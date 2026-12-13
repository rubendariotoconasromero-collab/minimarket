# Catálogo inicial — Muestra de 25 productos

Fecha: 2026-12-13. Estado: **muestra generada, sin cargar en ninguna base**.

## Decisiones aplicadas

- Imágenes **genéricas con licencia**, creadas para este proyecto.
- **Una imagen por SKU** (25 archivos distintos).
- Almacenamiento previsto: servidor local, `storage/app/public/uploads/productos/`.
- No se usan URLs externas ni imágenes de e-commerce sin autorización.
- Los códigos internos no empiezan con `20` para no chocar con etiquetas de báscula.

## Archivos

| Archivo | Contenido |
|---|---|
| `database/data/catalogo_minisuper_bolivia.csv` | 25 productos de muestra, 16 columnas |
| `database/data/catalogo-imagenes/` | 25 imágenes PNG de 800×800 px |
| `database/data/LICENCIAS.csv` | Fuente y licencia de cada imagen |

## Columnas del CSV

```csv
codigo_barras,descripcion,departamento,proveedor,costo,precio,mayoreo,tipo_venta,usa_inventario,usa_vencimiento,stock_inicial,minimo,maximo,fecha_vencimiento,plu,imagen_archivo
```

## Productos de la muestra

| Código | Producto | Departamento | Precio | Tipo |
|---|---|---|---:|---|
| 2990000000019 | Arroz Fino 1 kg | Abarrotes | 7,50 | Unidad |
| 2990000000026 | Aceite Fino 900 ml | Abarrotes | 11,00 | Unidad |
| 2990000000033 | Fideo Fino 500 g | Abarrotes | 6,00 | Unidad |
| 2990000000040 | Azúcar Aguai 1 kg | Abarrotes | 7,00 | Unidad |
| 2990000000057 | Harina Favorita 1 kg | Abarrotes | 8,50 | Unidad |
| 2990000000064 | Leche Pil 1 L | Lácteos y huevos | 7,00 | Unidad, vence |
| 2990000000071 | Yogur Pil 1 L | Lácteos y huevos | 10,50 | Unidad, vence |
| 2990000000088 | Queso Fresco 500 g | Lácteos y huevos | 16,00 | Unidad, vence |
| 2990000000095 | Huevos 12 unidades | Lácteos y huevos | 13,00 | Unidad, vence |
| 2990000000101 | Pan de molde Bimbo 500 g | Panadería | 11,00 | Unidad, vence |
| 2990000000118 | Gaseosa Coca-Cola 2 L | Bebidas | 9,50 | Unidad |
| 2990000000125 | Agua Vital 2 L | Bebidas | 4,00 | Unidad |
| 2990000000132 | Jugo Del Valle 1 L | Bebidas | 8,00 | Unidad |
| 2990000000149 | Refresco Fanta 2 L | Bebidas | 9,00 | Unidad |
| 2990000000156 | Detergente Omo 500 g | Limpieza | 12,00 | Unidad |
| 2990000000163 | Lavandina Clorox 1 L | Limpieza | 7,00 | Unidad |
| 2990000000170 | Papel higiénico Scott 4 rollos | Limpieza | 11,00 | Unidad |
| 2990000000187 | Jabón Dove 90 g | Cuidado personal | 7,50 | Unidad |
| 2990000000194 | Shampoo Sedal 340 ml | Cuidado personal | 16,00 | Unidad |
| 2990000000200 | Pasta dental Colgate 90 g | Cuidado personal | 8,50 | Unidad |
| 2990000000217 | Papas fritas Lays 100 g | Snacks y golosinas | 7,00 | Unidad |
| 2990000000224 | Galletas Oreo 108 g | Snacks y golosinas | 5,00 | Unidad |
| 90001 | Pollo entero 1 kg | Carnes y embutidos | 21,00 | Granel, vence |
| 90002 | Carne molida 1 kg | Carnes y embutidos | 42,00 | Granel, vence |
| 90003 | Tomate 1 kg | Frutas y verduras | 8,00 | Granel, vence |

## Validación de la muestra

Resultado de la revisión local:

```json
{
  "filas": 25,
  "columnas": 16,
  "imagenes_distintas": 25,
  "licencias": 25,
  "errores": []
}
```

Comprobado:

- 25 filas y 16 columnas.
- 25 códigos únicos.
- Ningún código empieza con `20`.
- 25 imágenes existentes y distintas.
- 25 licencias registradas.
- Ninguna imagen supera 150 KB.
- Todos los productos a granel tienen PLU.
- Todos los productos perecederos tienen fecha.
- Todos los precios son mayores que el costo.

## Imágenes

- Formato de la muestra: PNG.
- Tamaño: 800×800 px.
- Fondo e ilustración genéricos por categoría.
- Peso aproximado: 55–70 KB por imagen.
- Licencia registrada: uso libre en este proyecto.
- Para la carga final se puede conservar PNG o convertir a WebP; el importador deberá aceptar ambos.

## Pendiente antes de los 500

1. Revisión visual de la muestra.
2. Ajustar nombres, precios o categorías si hace falta.
3. Implementar `catalogo:validar` e `catalogo:importar`.
4. Probar la muestra en una base temporal.
5. Generar los 500 productos y sus 500 imágenes.

No se cargó nada en `minimarket_laravel` ni en la base de producción.
