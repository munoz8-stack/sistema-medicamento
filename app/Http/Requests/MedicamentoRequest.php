<?php

namespace App\Http\Requests;

use App\Models\Medicamento;
use App\Services\BarcodeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MedicamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('medicamentos.gestionar');
    }

    public function rules(): array
    {
        $creando = $this->isMethod('post');

        return [
            'dci' => ['required', 'string', 'max:200'],
            'nombre_comercial' => ['nullable', 'string', 'max:200'],
            'concentracion' => ['required', 'string', 'max:100'],
            'forma_farmaceutica' => ['required', 'string', 'max:80'],
            'unidad_medida' => ['required', 'string', 'max:40'],
            'laboratorio' => ['nullable', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'stock_minimo' => ['required', 'integer', 'min:0', 'max:10000000'],
            'activo' => ['sometimes', 'boolean'],
            // Primera presentación y código (solo al registrar)
            'presentacion' => [Rule::requiredIf($creando), 'nullable', 'string', 'max:150'],
            'unidades_por_caja' => [Rule::requiredIf($creando), 'nullable', 'integer', 'min:1', 'max:100000'],
            'codigo_barras' => ['nullable', 'string', 'max:48', 'unique:codigos_barras,codigo'],
        ];
    }

    public function attributes(): array
    {
        return ['dci' => 'nombre genérico (DCI)', 'unidades_por_caja' => 'unidades por caja', 'codigo_barras' => 'código de barras', 'stock_minimo' => 'stock mínimo'];
    }

    public function messages(): array
    {
        return ['codigo_barras.unique' => 'Este código de barras ya está registrado para otro producto.'];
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
            $existe = Medicamento::whereRaw('lower(dci) = lower(?) AND lower(concentracion) = lower(?) AND lower(forma_farmaceutica) = lower(?) AND lower(coalesce(nombre_comercial, \'\')) = lower(?)', [
                (string) $this->dci, (string) $this->concentracion, (string) $this->forma_farmaceutica, (string) $this->nombre_comercial,
            ])->when($this->route('medicamento'), fn ($q, $m) => $q->where('id', '!=', $m->id))->exists();
            if ($existe) {
                $v->errors()->add('dci', 'Ya existe un medicamento con el mismo nombre, concentración y forma farmacéutica.');
            }
        }];
    }
}
