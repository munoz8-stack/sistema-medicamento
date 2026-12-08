<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('lotes.gestionar');
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::in(['ingreso', 'salida'])],
            'cantidad' => ['required', 'integer', 'min:1', 'max:10000000'],
            'documento' => ['nullable', 'string', 'max:80'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }
}
