<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'minimarket:backup {--path= : Ruta del archivo .sql de salida}';

    protected $description = 'Respalda la base de datos (mysqldump) en storage/app/backups';

    public function handle(): int
    {
        $ruta = $this->option('path')
            ?: storage_path('app/backups/minimarket-' . now()->format('Ymd-His') . '.sql');

        File::ensureDirectoryExists(dirname($ruta));

        $db = config('database.connections.mysql');
        $cmd = sprintf(
            'mysqldump --single-transaction -h "%s" -P "%s" -u "%s" "%s" > "%s"',
            $db['host'],
            (string) ($db['port'] ?? 3306),
            $db['username'],
            $db['database'],
            $ruta,
        );

        // Sin MYSQL_PWD cuando la contraseña está vacía: mysqldump entraría en prompt interactivo.
        $env = ! empty($db['password']) ? ['MYSQL_PWD' => (string) $db['password']] : null;
        $process = Process::fromShellCommandline($cmd, null, $env, null, 60);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->error('mysqldump superó el tiempo límite de 60s.');

            return self::FAILURE;
        }

        if (! $process->isSuccessful()) {
            $this->error('mysqldump falló: ' . trim($process->getErrorOutput()));

            return self::FAILURE;
        }

        $this->info('Respaldo creado: ' . $ruta . ' (' . number_format(File::size($ruta)) . ' bytes)');

        return self::SUCCESS;
    }
}
