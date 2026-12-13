<?php

namespace App\Domain\Catalogo;

use DateTimeImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ValidadorCatalogo
{
    private const TIPOS_VENTA = ['unidad', 'granel'];

    private const EXTENSIONES_IMAGEN = ['png', 'jpg', 'jpeg', 'webp'];

    private const MIMES_IMAGEN = ['image/png', 'image/jpeg', 'image/webp'];

    private const PESO_MAXIMO_IMAGEN = 150 * 1024;

    private const LADO_IMAGEN = 800;

    public function __construct(private LectorCatalogo $lector) {}

    public function validar(
        string $archivo,
        string $directorioImagenes,
        string $archivoLicencias,
        ?int $filasEsperadas = null,
        bool $permitirSinImagen = false,
    ): ResultadoValidacion {
        try {
            $filas = $this->lector->leer($archivo);
        } catch (InvalidArgumentException $e) {
            return new ResultadoValidacion([$e->getMessage()], [], [], []);
        }

        $errores = [];
        $codigos = [];
        $descripciones = [];
        $plus = [];
        $archivosImagen = [];
        $porDepartamento = [];
        $carpetaImagenesExiste = is_dir($directorioImagenes);

        if (! $carpetaImagenesExiste) {
            $errores[] = "No existe la carpeta de imágenes: {$directorioImagenes}";
        }

        foreach ($filas as $fila) {
            $linea = $fila['_linea'];
            $codigo = $fila['codigo_barras'];
            $descripcion = $fila['descripcion'];
            $departamento = $fila['departamento'];

            if ($codigo === '' || ! ctype_digit($codigo) || strlen($codigo) < 5 || strlen($codigo) > 14) {
                $errores[] = "Fila {$linea}: el código de barras debe tener entre 5 y 14 dígitos.";
            } else {
                if (str_starts_with($codigo, '20')) {
                    $errores[] = "Fila {$linea}: el código {$codigo} usa el prefijo 20 reservado para etiquetas de báscula.";
                }

                if (isset($codigos[$codigo])) {
                    $errores[] = "Fila {$linea}: el código de barras {$codigo} está duplicado.";
                }
                $codigos[$codigo] = true;
            }

            if ($descripcion === '') {
                $errores[] = "Fila {$linea}: la descripción es obligatoria.";
            } elseif (mb_strlen($descripcion) > 255) {
                $errores[] = "Fila {$linea}: la descripción supera los 255 caracteres.";
            } else {
                $clave = mb_strtolower(preg_replace('/\s+/u', ' ', Str::ascii($descripcion)));
                if (isset($descripciones[$clave])) {
                    $errores[] = "Fila {$linea}: la descripción se repite con la fila {$descripciones[$clave]}.";
                }
                $descripciones[$clave] = $linea;
            }

            if ($departamento === '') {
                $errores[] = "Fila {$linea}: el departamento es obligatorio.";
            } elseif (mb_strlen($departamento) > 120) {
                $errores[] = "Fila {$linea}: el departamento supera los 120 caracteres.";
            } else {
                $porDepartamento[$departamento] = ($porDepartamento[$departamento] ?? 0) + 1;
            }

            if ($fila['proveedor'] === '') {
                $errores[] = "Fila {$linea}: el proveedor es obligatorio.";
            } elseif (mb_strlen($fila['proveedor']) > 160) {
                $errores[] = "Fila {$linea}: el proveedor supera los 160 caracteres.";
            }

            $costo = $this->numero($fila['costo']);
            $precio = $this->numero($fila['precio']);
            $mayoreo = $fila['mayoreo'] === '' ? 0.0 : $this->numero($fila['mayoreo']);

            if ($costo === null || $costo < 0) {
                $errores[] = "Fila {$linea}: el costo debe ser un número mayor o igual a 0.";
            }

            if ($precio === null || $precio <= 0) {
                $errores[] = "Fila {$linea}: el precio debe ser un número mayor que 0.";
            }

            if ($costo !== null && $precio !== null && $precio <= $costo) {
                $errores[] = "Fila {$linea}: el precio debe ser mayor que el costo.";
            }

            if ($mayoreo === null || $mayoreo < 0) {
                $errores[] = "Fila {$linea}: el precio de mayoreo debe ser un número mayor o igual a 0.";
            } elseif ($mayoreo > 0 && $precio !== null) {
                if ($mayoreo > $precio) {
                    $errores[] = "Fila {$linea}: el precio de mayoreo no puede superar el precio de venta.";
                }
                if ($costo !== null && $mayoreo < $costo) {
                    $errores[] = "Fila {$linea}: el precio de mayoreo no puede ser menor que el costo.";
                }
            }

            $tipoVenta = $fila['tipo_venta'];
            if (! in_array($tipoVenta, self::TIPOS_VENTA, true)) {
                $errores[] = $tipoVenta === 'paquete'
                    ? "Fila {$linea}: los paquetes se cargan en una segunda etapa."
                    : "Fila {$linea}: el tipo de venta debe ser unidad o granel.";
            }

            $usaInventario = $fila['usa_inventario'];
            $usaVencimiento = $fila['usa_vencimiento'];

            if (! in_array($usaInventario, ['0', '1'], true)) {
                $errores[] = "Fila {$linea}: usa_inventario debe ser 0 o 1.";
            }

            if (! in_array($usaVencimiento, ['0', '1'], true)) {
                $errores[] = "Fila {$linea}: usa_vencimiento debe ser 0 o 1.";
            }

            $stock = $this->numero($fila['stock_inicial']);
            $minimo = $this->numero($fila['minimo']);
            $maximo = $this->numero($fila['maximo']);

            if ($stock === null || $stock < 0) {
                $errores[] = "Fila {$linea}: el stock inicial debe ser un número mayor o igual a 0.";
            }

            if ($minimo === null || $minimo < 0) {
                $errores[] = "Fila {$linea}: el mínimo debe ser un número mayor o igual a 0.";
            }

            if ($maximo === null || $maximo < 0) {
                $errores[] = "Fila {$linea}: el máximo debe ser un número mayor o igual a 0.";
            }

            if ($minimo !== null && $maximo !== null && $maximo > 0 && $minimo > $maximo) {
                $errores[] = "Fila {$linea}: el mínimo no puede superar el máximo.";
            }

            if ($usaInventario === '0' && $stock !== null && $stock > 0) {
                $errores[] = "Fila {$linea}: un producto sin inventario no puede tener stock inicial.";
            }

            if ($usaVencimiento === '1' && $usaInventario === '0') {
                $errores[] = "Fila {$linea}: un producto con vencimiento debe usar inventario.";
            }

            if ($tipoVenta === 'granel' && $usaInventario === '0') {
                $errores[] = "Fila {$linea}: un producto a granel debe usar inventario.";
            }

            $this->validarVencimiento($fila, $errores);
            $this->validarPlu($fila, $errores, $plus);
            $this->validarImagen($fila, $errores, $archivosImagen, $directorioImagenes, $carpetaImagenesExiste, $permitirSinImagen);
        }

        if ($filasEsperadas !== null && count($filas) !== $filasEsperadas) {
            $errores[] = "Se esperaban {$filasEsperadas} productos y el archivo tiene ".count($filas).'.';
        }

        $this->validarImagenesHuerfanas($directorioImagenes, $archivosImagen, $errores);

        if ($archivosImagen !== [] || ! $permitirSinImagen) {
            $this->validarLicencias($archivoLicencias, $archivosImagen, $errores);
        }

        ksort($porDepartamento);

        return new ResultadoValidacion($errores, [], $filas, $porDepartamento);
    }

    private function numero(string $valor): ?float
    {
        if ($valor === '' || ! is_numeric($valor)) {
            return null;
        }

        return (float) $valor;
    }

    /**
     * @param  array<string, string>  $fila
     * @param  list<string>  $errores
     */
    private function validarVencimiento(array $fila, array &$errores): void
    {
        $linea = $fila['_linea'];
        $fecha = $fila['fecha_vencimiento'];
        $usaVencimiento = $fila['usa_vencimiento'];

        if ($usaVencimiento === '1') {
            if ($fecha === '') {
                $errores[] = "Fila {$linea}: un producto con vencimiento requiere fecha de vencimiento.";

                return;
            }

            $parseada = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            if (! $parseada || $parseada->format('Y-m-d') !== $fecha) {
                $errores[] = "Fila {$linea}: la fecha de vencimiento debe usar el formato YYYY-MM-DD.";

                return;
            }

            if ($parseada < new DateTimeImmutable('today')) {
                $errores[] = "Fila {$linea}: la fecha de vencimiento ya pasó.";
            }
        } elseif ($fecha !== '') {
            $errores[] = "Fila {$linea}: la fecha de vencimiento solo aplica a productos con vencimiento.";
        }
    }

    /**
     * @param  array<string, string>  $fila
     * @param  list<string>  $errores
     * @param  array<string, true>  $plus
     */
    private function validarPlu(array $fila, array &$errores, array &$plus): void
    {
        $linea = $fila['_linea'];
        $plu = $fila['plu'];

        if ($fila['tipo_venta'] !== 'granel') {
            if ($plu !== '') {
                $errores[] = "Fila {$linea}: el PLU solo aplica a productos a granel.";
            }

            return;
        }

        if (! preg_match('/^\d{5}$/', $plu)) {
            $errores[] = "Fila {$linea}: un producto a granel requiere un PLU de 5 dígitos.";

            return;
        }

        if ($plu !== $fila['codigo_barras']) {
            $errores[] = "Fila {$linea}: el PLU debe coincidir con el código de barras del producto a granel.";
        }

        if (isset($plus[$plu])) {
            $errores[] = "Fila {$linea}: el PLU {$plu} está duplicado.";
        }
        $plus[$plu] = true;
    }

    /**
     * @param  array<string, string>  $fila
     * @param  list<string>  $errores
     * @param  array<string, true>  $archivosImagen
     */
    private function validarImagen(
        array $fila,
        array &$errores,
        array &$archivosImagen,
        string $directorioImagenes,
        bool $carpetaExiste,
        bool $permitirSinImagen,
    ): void {
        $linea = $fila['_linea'];
        $archivo = $fila['imagen_archivo'];

        if ($archivo === '') {
            if (! $permitirSinImagen) {
                $errores[] = "Fila {$linea}: la imagen es obligatoria.";
            }

            return;
        }

        if (basename($archivo) !== $archivo) {
            $errores[] = "Fila {$linea}: el archivo de imagen no es válido.";

            return;
        }

        $extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        if (! in_array($extension, self::EXTENSIONES_IMAGEN, true)) {
            $errores[] = "Fila {$linea}: la imagen debe ser PNG, JPG o WebP.";

            return;
        }

        if (isset($archivosImagen[$archivo])) {
            $errores[] = "Fila {$linea}: la imagen {$archivo} está repetida.";
        }
        $archivosImagen[$archivo] = true;

        if (! $carpetaExiste) {
            return;
        }

        $ruta = rtrim($directorioImagenes, '/\\').DIRECTORY_SEPARATOR.$archivo;
        if (! is_file($ruta)) {
            $errores[] = "Fila {$linea}: no existe la imagen {$archivo}.";

            return;
        }

        $peso = filesize($ruta);
        if ($peso === false || $peso > self::PESO_MAXIMO_IMAGEN) {
            $errores[] = "Fila {$linea}: la imagen {$archivo} supera el límite de 150 KB.";
        }

        $info = @getimagesize($ruta);
        if ($info === false) {
            $errores[] = "Fila {$linea}: la imagen {$archivo} no es un archivo de imagen válido.";

            return;
        }

        if ($info[0] !== self::LADO_IMAGEN || $info[1] !== self::LADO_IMAGEN) {
            $errores[] = "Fila {$linea}: la imagen {$archivo} debe medir 800 x 800 px.";
        }

        if (! in_array($info['mime'] ?? '', self::MIMES_IMAGEN, true)) {
            $errores[] = "Fila {$linea}: la imagen {$archivo} debe ser PNG, JPG o WebP.";
        }
    }

    /**
     * @param  array<string, true>  $archivosImagen
     * @param  list<string>  $errores
     */
    private function validarImagenesHuerfanas(string $directorioImagenes, array $archivosImagen, array &$errores): void
    {
        if (! is_dir($directorioImagenes)) {
            return;
        }

        foreach (scandir($directorioImagenes) ?: [] as $archivo) {
            if (in_array($archivo, ['.', '..'], true)) {
                continue;
            }

            $ruta = $directorioImagenes.DIRECTORY_SEPARATOR.$archivo;
            if (! is_file($ruta)) {
                continue;
            }

            $extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
            if (! in_array($extension, self::EXTENSIONES_IMAGEN, true)) {
                continue;
            }

            if (! isset($archivosImagen[$archivo])) {
                $errores[] = "La imagen {$archivo} no está referenciada en el CSV.";
            }
        }
    }

    /**
     * @param  array<string, true>  $archivosImagen
     * @param  list<string>  $errores
     */
    private function validarLicencias(string $archivoLicencias, array $archivosImagen, array &$errores): void
    {
        $licencias = $this->leerLicencias($archivoLicencias, $errores);

        if ($licencias === null) {
            return;
        }

        foreach (array_keys($archivosImagen) as $archivoImagen) {
            $licencia = $licencias[$archivoImagen] ?? null;

            if ($licencia === null) {
                $errores[] = "La imagen {$archivoImagen} no tiene licencia registrada.";

                continue;
            }

            foreach (['fuente', 'autor', 'licencia'] as $campo) {
                if (($licencia[$campo] ?? '') === '') {
                    $errores[] = "Licencias: {$archivoImagen} no tiene {$campo}.";
                }
            }

            $url = $licencia['url'] ?? '';
            if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) === false) {
                $errores[] = "Licencias: la URL de {$archivoImagen} no es válida.";
            }
        }

        foreach (array_keys($licencias) as $archivoLicencia) {
            if (! isset($archivosImagen[$archivoLicencia])) {
                $errores[] = "Licencias: {$archivoLicencia} no corresponde a ninguna imagen del CSV.";
            }
        }
    }

    /**
     * @param  list<string>  $errores
     * @return array<string, array<string, string>>|null
     */
    private function leerLicencias(string $archivo, array &$errores): ?array
    {
        if (! is_file($archivo) || ! is_readable($archivo)) {
            $errores[] = "No se puede leer el archivo de licencias: {$archivo}";

            return null;
        }

        $handle = fopen($archivo, 'rb');
        if ($handle === false) {
            $errores[] = "No se puede abrir el archivo de licencias: {$archivo}";

            return null;
        }

        try {
            $encabezado = fgetcsv($handle, 0, ',', '"', '');
            if ($encabezado === false) {
                $errores[] = 'El archivo de licencias está vacío.';

                return null;
            }

            $columnas = array_map(fn ($columna) => trim((string) $columna), $encabezado);
            $columnas[0] = preg_replace('/^\xEF\xBB\xBF/', '', $columnas[0]);

            $faltantes = array_values(array_diff(['archivo', 'fuente', 'autor', 'licencia'], $columnas));
            if ($faltantes !== []) {
                $errores[] = 'Faltan columnas en el archivo de licencias: '.implode(', ', $faltantes);

                return null;
            }

            $licencias = [];
            $numero = 1;

            while (($valores = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $numero++;

                if ($this->filaVacia($valores)) {
                    continue;
                }

                $valores = array_pad($valores, count($columnas), '');
                $fila = [];

                foreach ($columnas as $indice => $columna) {
                    $fila[$columna] = trim((string) ($valores[$indice] ?? ''));
                }

                $archivoImagen = $fila['archivo'] ?? '';
                if ($archivoImagen === '') {
                    $errores[] = "Licencias fila {$numero}: el archivo es obligatorio.";

                    continue;
                }

                if (isset($licencias[$archivoImagen])) {
                    $errores[] = "Licencias fila {$numero}: el archivo {$archivoImagen} está duplicado.";

                    continue;
                }

                $licencias[$archivoImagen] = $fila;
            }

            return $licencias;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<string|null>  $valores
     */
    private function filaVacia(array $valores): bool
    {
        foreach ($valores as $valor) {
            if (trim((string) $valor) !== '') {
                return false;
            }
        }

        return true;
    }
}
