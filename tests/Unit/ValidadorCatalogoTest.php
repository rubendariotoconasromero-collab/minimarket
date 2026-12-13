<?php

namespace Tests\Unit;

use App\Domain\Catalogo\ResultadoValidacion;
use App\Domain\Catalogo\ValidadorCatalogo;
use Illuminate\Support\Facades\File;
use Tests\Support\CatalogoFixture;
use Tests\TestCase;

class ValidadorCatalogoTest extends TestCase
{
    use CatalogoFixture;

    protected function tearDown(): void
    {
        $this->limpiarEntornoCatalogo();
        parent::tearDown();
    }

    public function test_el_catalogo_real_de_1200_productos_es_valido(): void
    {
        $resultado = app(ValidadorCatalogo::class)->validar(
            database_path('data/catalogo_minisuper_bolivia.csv'),
            database_path('data/catalogo-imagenes'),
            database_path('data/LICENCIAS.csv'),
            1200,
            true,
        );

        $this->assertTrue($resultado->esValido(), implode(PHP_EOL, $resultado->errores));
        $this->assertCount(1200, $resultado->filas);
        $this->assertCount(12, $resultado->porDepartamento);
    }

    public function test_el_comando_valida_el_catalogo_real(): void
    {
        $this->artisan('catalogo:validar', [
            '--esperados' => '1200',
            '--permitir-sin-imagen' => true,
        ])
            ->expectsOutputToContain('Productos: 1200')
            ->expectsOutputToContain('Catálogo válido.')
            ->assertExitCode(0);
    }

    public function test_detecta_codigos_duplicados_y_prefijo_reservado(): void
    {
        $codigo = $this->codigoAleatorio();
        $original = $this->filaCatalogo(['codigo_barras' => $codigo]);
        $duplicada = $this->filaCatalogo([
            'codigo_barras' => $codigo,
            'descripcion' => 'Otro producto',
            'imagen_archivo' => $this->codigoAleatorio().'.png',
        ]);
        $reservada = $this->filaCatalogo([
            'codigo_barras' => '200000000001',
            'imagen_archivo' => '200000000001.png',
        ]);
        $entorno = $this->crearEntornoCatalogo([$original, $duplicada, $reservada]);

        $resultado = $this->validar($entorno);
        $texto = implode(PHP_EOL, $resultado->errores);

        $this->assertFalse($resultado->esValido());
        $this->assertStringContainsString('está duplicado', $texto);
        $this->assertStringContainsString('prefijo 20 reservado', $texto);
    }

    public function test_detecta_granel_sin_plu_y_perecedero_sin_fecha(): void
    {
        $granel = $this->filaCatalogo([
            'codigo_barras' => '90001',
            'descripcion' => 'Pollo entero 1 kg',
            'tipo_venta' => 'granel',
            'plu' => '',
            'usa_vencimiento' => '1',
            'fecha_vencimiento' => '',
            'imagen_archivo' => '90001.png',
        ]);
        $entorno = $this->crearEntornoCatalogo([$granel]);

        $resultado = $this->validar($entorno);
        $texto = implode(PHP_EOL, $resultado->errores);

        $this->assertStringContainsString('PLU de 5 dígitos', $texto);
        $this->assertStringContainsString('fecha de vencimiento', $texto);
    }

    public function test_detecta_imagen_faltante_y_licencia_faltante(): void
    {
        $fila = $this->filaCatalogo();
        $entorno = $this->crearEntornoCatalogo([$fila], []);
        File::delete($entorno['imagenes'].'/'.$fila['imagen_archivo']);

        $resultado = $this->validar($entorno);
        $texto = implode(PHP_EOL, $resultado->errores);

        $this->assertStringContainsString('no existe la imagen', $texto);
        $this->assertStringContainsString('no tiene licencia registrada', $texto);
    }

    public function test_detecta_imagen_con_dimensiones_incorrectas_y_peso_excesivo(): void
    {
        $pequena = $this->filaCatalogo();
        $pesada = $this->filaCatalogo();
        $entorno = $this->crearEntornoCatalogo([$pequena, $pesada]);

        $this->escribirImagen($entorno['imagenes'].'/'.$pequena['imagen_archivo'], 400, 400);
        file_put_contents(
            $entorno['imagenes'].'/'.$pesada['imagen_archivo'],
            str_repeat('0', 160 * 1024),
            FILE_APPEND
        );

        $resultado = $this->validar($entorno);
        $texto = implode(PHP_EOL, $resultado->errores);

        $this->assertStringContainsString('800 x 800', $texto);
        $this->assertStringContainsString('150 KB', $texto);
    }

    public function test_detecta_columnas_faltantes(): void
    {
        $entorno = $this->crearEntornoCatalogo([$this->filaCatalogo()]);
        File::put($entorno['archivo'], "codigo_barras,descripcion\n299000000001,Arroz\n");

        $resultado = $this->validar($entorno);

        $this->assertFalse($resultado->esValido());
        $this->assertStringContainsString('Faltan columnas obligatorias', implode(PHP_EOL, $resultado->errores));
    }

    public function test_detecta_imagenes_huerfanas(): void
    {
        $entorno = $this->crearEntornoCatalogo([$this->filaCatalogo()]);
        $this->escribirImagen($entorno['imagenes'].'/huerfana.png');

        $resultado = $this->validar($entorno);

        $this->assertStringContainsString(
            'no está referenciada en el CSV',
            implode(PHP_EOL, $resultado->errores)
        );
    }

    public function test_rechaza_filas_sin_imagen_por_defecto(): void
    {
        $entorno = $this->crearEntornoCatalogo([
            $this->filaCatalogo(['imagen_archivo' => '']),
        ]);

        $resultado = $this->validar($entorno);

        $this->assertStringContainsString(
            'imagen es obligatoria',
            implode(PHP_EOL, $resultado->errores)
        );
    }

    public function test_permite_filas_sin_imagen_con_la_opcion(): void
    {
        $entorno = $this->crearEntornoCatalogo([
            $this->filaCatalogo(['imagen_archivo' => '']),
        ]);

        $resultado = $this->validar($entorno, true);

        $this->assertTrue($resultado->esValido(), implode(PHP_EOL, $resultado->errores));
        $this->assertCount(1, $resultado->filas);
    }

    /**
     * @param  array{archivo: string, imagenes: string, licencias: string}  $entorno
     */
    private function validar(array $entorno, bool $permitirSinImagen = false): ResultadoValidacion
    {
        return app(ValidadorCatalogo::class)->validar(
            $entorno['archivo'],
            $entorno['imagenes'],
            $entorno['licencias'],
            null,
            $permitirSinImagen,
        );
    }
}
