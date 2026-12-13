<?php

namespace App\Console\Commands\Concerns;

trait MuestraErroresCatalogo
{
    /**
     * @param  list<string>  $errores
     */
    private function mostrarErroresCatalogo(array $errores): void
    {
        $this->error('Se encontraron '.count($errores).' error(es):');

        foreach (array_slice($errores, 0, 50) as $error) {
            $this->line(' - '.$error);
        }

        if (count($errores) > 50) {
            $this->line(' ... y '.(count($errores) - 50).' más.');
        }
    }
}
