<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProcesoRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    // Las claves a validar vienen dentro del campo "data", como texto JSON.
    public function validationData()
    {
        $data = json_decode((string) $this->input('data'), true);

        return is_array($data) ? $data : [];
    }

    public function rules()
    {
        $edicion = $this->routeIs('proceso.update2');
        // Al editar se admite enviar solo lo que cambia
        $campo = fn (string $reglas) => ($edicion ? 'sometimes|' : '') . 'required|' . $reglas;

        return [
            'process' => 'required|array',
            'process.nombre' => $campo('string|max:100'),
            'process.descripcion' => $campo('string'),
            'process.fechainicio' => $campo('date'),
            'process.fechafin' => $campo('date|after_or_equal:process.fechainicio'),
            'process.tipo' => $campo('string|max:20'),
            'process.situacion' => $campo('string|max:1'),
            'process.modalidad' => $campo('string|max:20'),
            'process.empresa_id' => $campo('integer|exists:empresas,id'),
            'process.bases' => 'nullable|string|max:255',
            'process.tiempo' => 'required_with:process.modalidad|nullable|integer|min:1',
            'process.preciobase' => 'nullable|numeric|min:0',
            'products' => 'required|array|min:1',
            'products.*.id' => 'required|integer|distinct|exists:productos,id' . ($edicion ? '' : ',deleted_at,NULL'),
            'products.*.garantia' => 'required|numeric|min:0',
            'stages' => 'present|array',
            'stages.*.tipo' => 'required|integer|between:1,9|distinct', // el front lo envía como número o texto
            'stages.*.fechainicio' => 'required|date',
            'stages.*.fechafin' => 'required|date|after_or_equal:stages.*.fechainicio',
            'stages.*.situacion' => 'required|string|max:1',
        ];
    }

    // Responde siempre JSON 422, aunque el cliente no envíe "Accept: application/json".
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
