<?php

use Illuminate\Support\Facades\Schedule;

// Copia de seguridad diaria de PostgreSQL (requiere el programador: php artisan schedule:work o cron/tarea programada)
Schedule::command('farmacia:backup')->dailyAt('23:30');
