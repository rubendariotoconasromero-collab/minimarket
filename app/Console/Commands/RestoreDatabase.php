<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class RestoreDatabase extends Command
{
    protected $signature = 'minimarket:restore {file : Ruta del .sql de respaldo} {--force : Confirmar el reemplazo de los datos actuales}';

    protected $description = 'Restaura la base de datos desde un respaldo (mysql < archivo). Requiere --force.';

    public function handle(): int
    {
        $archivo = $this->argument('file');

        if (! $this->option('force')) {
            $this->error('Debes pasar --force para confirmar el reemplazo de los datos actuales.');

            return self::FAILURE;
        }

        if (! is_file($archivo)) {
            $this->error('No existe el archivo: ' . $archivo);

            return self::FAILURE;
        }

        $db = config('database.connections.mysql');
        $cmd = sprintf(
            'mysql -h "%s" -P "%s" -u "%s" "%s" < "%s"',
            $db['host'],
            (string) ($db['port'] ?? 3306),
            $db['username'],
            $db['database'],
            $archivo,
        );

        $env = ! empty($db['password']) ? ['MYSQL_PWD' => (string) $db['password']] : null;
        $process = Process::fromShellCommandline($cmd, null, $env, null, 120);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->error('mysql superó el tiempo límite de 120s.');

            return self::FAILURE;
        }

        if (! $process->isSuccessful()) {
            $this->error('mysql falló: ' . trim($process->getErrorOutput()));

            return self::FAILURE;
        }

        $this->info('Base de datos restaurada desde ' . $archivo);

        return self::SUCCESS;
    }
}
