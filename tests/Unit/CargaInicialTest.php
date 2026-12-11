<?php

namespace Tests\Unit;

use App\Support\CargaInicial;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CargaInicialTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.env' => 'local',
            'minimarket.carga_inicial' => null,
        ]);
    }

    /** @return array<string, array{string, string}> */
    public static function aliasProvider(): array
    {
        return [
            'desarrollo' => ['desarrollo', 'desarrollo'],
            'development' => ['development', 'desarrollo'],
            'dev' => ['dev', 'desarrollo'],
            'local' => ['local', 'desarrollo'],
            'produccion' => ['produccion', 'produccion'],
            'producción' => ['producción', 'produccion'],
            'production' => ['production', 'produccion'],
            'prod' => ['prod', 'produccion'],
            'mayúsculas y espacios' => ['  PRODUCTION  ', 'produccion'],
        ];
    }

    #[DataProvider('aliasProvider')]
    public function test_normaliza_los_alias(string $valor, string $esperado): void
    {
        config(['minimarket.carga_inicial' => $valor]);

        $this->assertSame($esperado, CargaInicial::modo());
    }

    public function test_valor_invalido_lista_los_validos(): void
    {
        config(['minimarket.carga_inicial' => 'staging']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/desarrollo.*production/s');

        CargaInicial::modo();
    }

    public function test_sin_variable_en_local_usa_desarrollo(): void
    {
        config(['app.env' => 'local', 'minimarket.carga_inicial' => null]);

        $this->assertSame('desarrollo', CargaInicial::modo());
    }

    public function test_sin_variable_en_produccion_usa_produccion(): void
    {
        config(['app.env' => 'production', 'minimarket.carga_inicial' => '']);

        $this->assertSame('produccion', CargaInicial::modo());
    }

    public function test_produccion_no_permite_datos_de_desarrollo(): void
    {
        config(['app.env' => 'production', 'minimarket.carga_inicial' => 'desarrollo']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/datos de prueba/i');

        CargaInicial::modo();
    }
}
