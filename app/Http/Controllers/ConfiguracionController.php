<?php

namespace App\Http\Controllers;

use App\Services\AuditoriaService;
use App\Services\BackupService;
use App\Services\ConfiguracionService;
use Illuminate\Http\Request;

class ConfiguracionController extends Controller
{
    public function index(Request $request, ConfiguracionService $cfg, BackupService $backups)
    {
        return view('configuracion.index', [
            'valores' => $cfg->todas(),
            'backups' => $request->user()->tienePermiso('configuracion.gestionar') ? $backups->listar() : [],
        ]);
    }

    public function update(Request $request, ConfiguracionService $cfg, AuditoriaService $auditoria)
    {
        $datos = $request->validate([
            'nombre_establecimiento' => ['required', 'string', 'max:150'],
            'area' => ['required', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'dias_alerta_vencimiento' => ['required', 'integer', 'min:1', 'max:730'],
            'escaneo_pausa_ms' => ['required', 'integer', 'min:800', 'max:10000'],
        ]);
        $datos['escaneo_sonido'] = $request->boolean('escaneo_sonido') ? '1' : '0';
        $datos['escaneo_vibracion'] = $request->boolean('escaneo_vibracion') ? '1' : '0';
        $antes = $cfg->todas();
        $cfg->guardar($datos);
        $auditoria->registrar('configuracion.actualizada', null, 'Parámetros del sistema', $antes, $datos);

        return back()->with('ok', 'Configuración guardada.');
    }

    public function backup(BackupService $backups, AuditoriaService $auditoria)
    {
        try {
            $archivo = $backups->crear();
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $auditoria->registrar('backup.creado', null, basename($archivo));

        return back()->with('ok', 'Copia de seguridad generada: '.basename($archivo));
    }

    public function descargarBackup(string $nombre, BackupService $backups, AuditoriaService $auditoria)
    {
        $ruta = $backups->ruta($nombre) ?? abort(404);
        $auditoria->registrar('backup.descargado', null, $nombre);

        return response()->download($ruta);
    }
}
