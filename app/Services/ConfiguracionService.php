<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ConfiguracionService
{
    public const DEFAULTS = [
        'nombre_establecimiento' => 'Posta de Salud',
        'area' => 'Área de Farmacia',
        'direccion' => '',
        'dias_alerta_vencimiento' => '90',
        'escaneo_pausa_ms' => '2000',
        'escaneo_sonido' => '1',
        'escaneo_vibracion' => '1',
    ];

    private ?array $valores = null;

    public function todas(): array
    {
        if ($this->valores === null) {
            $guardadas = Cache::remember('configuracion', 300, function () {
                return Schema::hasTable('configuraciones')
                    ? Configuracion::pluck('valor', 'clave')->all()
                    : [];
            });
            $defaults = self::DEFAULTS;
            $defaults['nombre_establecimiento'] = config('farmacia.establecimiento', $defaults['nombre_establecimiento']);
            $defaults['area'] = config('farmacia.area', $defaults['area']);
            $this->valores = array_merge($defaults, $guardadas);
        }

        return $this->valores;
    }

    public function get(string $clave, $default = null)
    {
        return $this->todas()[$clave] ?? $default;
    }

    public function int(string $clave): int
    {
        return (int) $this->get($clave, self::DEFAULTS[$clave] ?? 0);
    }

    public function guardar(array $valores): void
    {
        foreach ($valores as $clave => $valor) {
            if (array_key_exists($clave, self::DEFAULTS)) {
                Configuracion::updateOrCreate(['clave' => $clave], ['valor' => (string) $valor]);
            }
        }
        Cache::forget('configuracion');
        $this->valores = null;
    }
}
