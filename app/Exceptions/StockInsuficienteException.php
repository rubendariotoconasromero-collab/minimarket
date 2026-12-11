<?php

namespace App\Exceptions;

use DomainException;

class StockInsuficienteException extends DomainException
{
    public function __construct(
        public readonly int $productoId,
        public readonly float $disponible,
        public readonly float $solicitado,
        string $descripcion = '',
    ) {
        $mensaje = $descripcion !== ''
            ? sprintf('Stock insuficiente de "%s" (disponible %s, solicitado %s)', $descripcion, $disponible, $solicitado)
            : sprintf('Stock insuficiente del producto %d (disponible %s, solicitado %s)', $productoId, $disponible, $solicitado);

        parent::__construct($mensaje);
    }
}
