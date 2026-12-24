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
        return [
            'process' => 'required|array',
            'products' => 'present|array',
            'products.*.id' => 'required|integer',
            'products.*.garantia' => 'present|nullable|numeric',
            'stages' => 'present|array',
            'stages.*.tipo' => 'required',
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
