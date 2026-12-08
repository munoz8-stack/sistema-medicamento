<?php

return [
    // Valores iniciales; se pueden cambiar desde el módulo Configuración.
    'establecimiento' => env('ESTABLECIMIENTO_NOMBRE', 'Posta de Salud'),
    'area' => env('ESTABLECIMIENTO_AREA', 'Área de Farmacia'),

    // Ruta a pg_dump para las copias de seguridad.
    'pg_dump' => env('PG_DUMP_PATH', 'pg_dump'),
    'backups_path' => storage_path('app/backups'),
];
