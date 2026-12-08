<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Copia de seguridad de PostgreSQL con pg_dump (formato custom, restaurable con pg_restore).
 */
class BackupService
{
    public function crear(): string
    {
        $dir = config('farmacia.backups_path');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $db = config('database.connections.pgsql');
        $archivo = $dir.DIRECTORY_SEPARATOR.'backup_'.$db['database'].'_'.now()->format('Ymd_His').'.dump';

        $proceso = new Process([
            config('farmacia.pg_dump'), '-h', $db['host'], '-p', (string) $db['port'], '-U', $db['username'],
            '-F', 'c', '-f', $archivo, $db['database'],
        ], null, ['PGPASSWORD' => $db['password']], null, 300);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            @unlink($archivo);
            throw new RuntimeException('No se pudo generar la copia de seguridad: '.trim($proceso->getErrorOutput()));
        }

        return $archivo;
    }

    public function listar(): array
    {
        $dir = config('farmacia.backups_path');
        $archivos = is_dir($dir) ? glob($dir.DIRECTORY_SEPARATOR.'*.dump') : [];
        rsort($archivos);

        return array_map(fn ($f) => ['nombre' => basename($f), 'tamano' => filesize($f), 'fecha' => filemtime($f)], $archivos);
    }

    public function ruta(string $nombre): ?string
    {
        if (! preg_match('/^backup_[A-Za-z0-9_]+\.dump$/', $nombre)) {
            return null;
        }
        $ruta = config('farmacia.backups_path').DIRECTORY_SEPARATOR.$nombre;

        return is_file($ruta) ? $ruta : null;
    }
}
