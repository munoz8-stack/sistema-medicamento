<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('lotes.gestionar') || ($this->isMethod('post') && $this->user()->tienePermiso('lotes.crear'));
    }

    public function rules(): array
    {
        $lote = $this->route('lote');
        $presentacionId = $lote?->presentacion_id ?? $this->input('presentacion_id');

        return [
            'presentacion_id' => [$lote ? 'prohibited' : 'required', 'integer', 'exists:presentaciones,id'],
            'numero_lote' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\/\.]+$/',
                Rule::unique('lotes')->where('presentacion_id', $presentacionId)->ignore($lote)],
            'fecha_fabricacion' => ['nullable', 'date', 'before_or_equal:today'],
            'fecha_vencimiento' => ['required', 'date', 'after_or_equal:fecha_fabricacion'],
            'estado' => [$lote ? 'required' : 'nullable', Rule::in(['activo', 'agotado', 'retirado'])],
            // Solo gestores pueden cargar stock inicial
            'stock_inicial' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'documento' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function attributes(): array
    {
        return ['numero_lote' => 'número de lote', 'fecha_vencimiento' => 'fecha de vencimiento', 'fecha_fabricacion' => 'fecha de fabricación', 'presentacion_id' => 'presentación'];
    }

    public function messages(): array
    {
        return ['numero_lote.unique' => 'Ese lote ya está registrado para esta presentación.', 'numero_lote.regex' => 'El lote solo admite letras, números, guiones, puntos y barras.'];
    }
}
