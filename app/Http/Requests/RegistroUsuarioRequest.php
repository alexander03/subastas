<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Va en una clase para que la documentación (Scramble) muestre el body del registro
class RegistroUsuarioRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'nombres' => 'required|string|max:255',
            'apellidopaterno' => 'required|string|max:255',
            'apellidomaterno' => 'required|string|max:255',
            'dni' => 'required|max:20',
            'telefono' => 'required|max:20',
            'direccion' => 'required|string|max:255',
            'distrito_id' => 'required|exists:ubigeo_peru_districts,id',
            'fechanacimiento' => 'nullable|date',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string',
            'tipousuario_id' => 'nullable|integer|exists:tipousuarios,id,deleted_at,NULL',
        ];
    }
}
