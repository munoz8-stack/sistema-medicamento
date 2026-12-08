<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Lote extends Model
{
    protected $fillable = [
        'presentacion_id', 'numero_lote', 'fecha_fabricacion', 'fecha_vencimiento', 'estado', 'stock_registrado', 'created_by',
    ];

    protected $casts = [
        'fecha_fabricacion' => 'date',
        'fecha_vencimiento' => 'date',
        'stock_registrado' => 'integer',
    ];

    public const ESTADOS = ['activo' => 'Activo', 'agotado' => 'Agotado', 'retirado' => 'Retirado'];

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoStock::class)->latest('id');
    }

    public function scopeVencidos(Builder $q): Builder
    {
        return $q->whereDate('fecha_vencimiento', '<', Carbon::today());
    }

    public function scopeProximosAVencer(Builder $q, int $dias): Builder
    {
        return $q->whereDate('fecha_vencimiento', '>=', Carbon::today())
            ->whereDate('fecha_vencimiento', '<=', Carbon::today()->addDays($dias));
    }

    public function estaVencido(): bool
    {
        return $this->fecha_vencimiento->lt(Carbon::today());
    }

    public function diasParaVencer(): int
    {
        return (int) Carbon::today()->diffInDays($this->fecha_vencimiento, false);
    }

    /** Estado de vigencia para la interfaz: vencido | por_vencer | vigente. */
    public function vigencia(int $diasAlerta): string
    {
        $dias = $this->diasParaVencer();

        return $dias < 0 ? 'vencido' : ($dias <= $diasAlerta ? 'por_vencer' : 'vigente');
    }

    /** Equivalencia del stock oficial en cajas completas + unidades sueltas. */
    public function equivalenteCajas(): array
    {
        $upc = max(1, (int) $this->presentacion->unidades_por_caja);

        return [intdiv($this->stock_registrado, $upc), $this->stock_registrado % $upc];
    }
}
