<?php

namespace App\Http\Requests;

use App\Services\BarcodeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PresentacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('medicamentos.gestionar');
    }

    public function rules(): array
    {
        $medicamentoId = $this->route('medicamento')?->id ?? $this->route('presentacion')?->medicamento_id;

        return [
            'descripcion' => ['required', 'string', 'max:150',
                Rule::unique('presentaciones')->where('medicamento_id', $medicamentoId)->ignore($this->route('presentacion'))],
            'unidades_por_caja' => ['required', 'integer', 'min:1', 'max:100000'],
            'codigo_barras' => ['nullable', 'string', 'max:48', 'unique:codigos_barras,codigo'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['codigo_barras.unique' => 'Este código de barras ya está registrado para otro producto.', 'descripcion.unique' => 'Ya existe esa presentación para el medicamento.'];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($codigo = $this->input('codigo_barras')) {
                $r = app(BarcodeService::class)->validar($codigo, ctype_digit($codigo) ? null : 'CODE_128');
                if (! $r['valido']) {
                    $v->errors()->add('codigo_barras', $r['mensaje']);
                }
            }
        }];
    }
}
