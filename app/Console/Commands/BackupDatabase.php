<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'farmacia:backup';

    protected $description = 'Genera una copia de seguridad de la base de datos PostgreSQL (pg_dump)';

    public function handle(BackupService $backups): int
    {
        try {
            $this->info('Copia generada: '.$backups->crear());

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
