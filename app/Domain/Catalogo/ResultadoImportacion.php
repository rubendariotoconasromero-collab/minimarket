<?php

namespace App\Domain\Catalogo;

class ResultadoImportacion
{
    public int $creados = 0;

    public int $omitidos = 0;

    public int $departamentosCreados = 0;

    public int $proveedoresCreados = 0;

    public int $imagenesCopiadas = 0;

    public int $imagenesReutilizadas = 0;

    public int $lotesCreados = 0;

    public int $movimientosKardex = 0;

    /** @var list<string> */
    public array $omitidosCodigos = [];

    /** @var list<string> */
    public array $datosDistintos = [];

    public bool $dryRun = false;
}
