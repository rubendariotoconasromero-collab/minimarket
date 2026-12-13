<?php

namespace App\Domain\Catalogo;

class ResultadoValidacion
{
    /**
     * @param  list<string>  $errores
     * @param  list<string>  $advertencias
     * @param  list<array<string, string>>  $filas
     * @param  array<string, int>  $porDepartamento
     */
    public function __construct(
        public array $errores,
        public array $advertencias,
        public array $filas,
        public array $porDepartamento,
    ) {}

    public function esValido(): bool
    {
        return $this->errores === [];
    }
}
