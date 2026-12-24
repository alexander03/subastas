<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\DepartamentoResource;
use App\Http\Resources\DistritoResource;
use App\Models\User;
use App\Models\Tipousuario;
use Illuminate\Http\Request;
use App\Http\Resources\UsuarioResource;

class UsuarioController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $lista = UsuarioResource::collection((User::latest()->paginate()));
        return response()->json($lista);
    }

    private function exigirPoderSobreTipo($autor, $tipousuarioId)
    {
        abort_unless($autor->puedeGestionarTipo($tipousuarioId), 403, 'Ese tipo de usuario tiene permisos que usted no tiene.');
    }

    /**
     * El registro es público: solo quien gestiona usuarios elige el tipo.
     */
    private function datosRegistro(Request $request)
    {
        $datos = $request->all();
        $autor = auth('sanctum')->user();
        if (!$autor || !$autor->tienePermiso('usuario') || empty($datos['tipousuario_id'])) {
            $datos['tipousuario_id'] = Tipousuario::where('es_registro', true)->value('id');
        } else {
            $this->exigirPoderSobreTipo($autor, $datos['tipousuario_id']);
        }

        return $datos;
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $request->validate([
            'nombres' => 'nullable|string',
            'apellidopaterno' => 'nullable|string',
            'apellidomaterno' => 'nullable|string',
            'dni' => 'nullable',
            'telefono' => 'nullable',
            'direccion' => 'nullable|string',
            'distrito_id' => 'nullable|integer',
            'fechanacimiento' => 'nullable|date',
            'email' => 'required|email',
            'password' => 'required|string',
            'tipousuario_id' => 'nullable|integer',
        ]);
        $obj = User::create($this->datosRegistro($request));
        $obj = new UsuarioResource($obj);
        return response()->json($obj);
    }

    public function store2(Request $request)
    {
        $request->validate([
            'nombres' => 'nullable|string',
            'apellidopaterno' => 'nullable|string',
            'apellidomaterno' => 'nullable|string',
            'dni' => 'nullable',
            'telefono' => 'nullable',
            'direccion' => 'nullable|string',
            'distrito_id' => 'nullable|integer',
            'fechanacimiento' => 'nullable|date',
            'email' => 'required|email',
            'password' => 'required|string',
            'tipousuario_id' => 'nullable|integer',
        ]);
        $obj = User::create($this->datosRegistro($request));
        $obj = new UsuarioResource($obj);
        return response()->json($obj);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        abort_unless(request()->user()->esPropioOPuede($id, 'usuario'), 403, 'No tiene permiso para ver este usuario.');
        $obj = User::find($id);
        return new UsuarioResource($obj);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function update($id,Request $request)
    {
        $autor = $request->user();
        abort_unless($autor->esPropioOPuede($id, 'usuario'), 403, 'No tiene permiso para modificar este usuario.');
        $obj = User::findOrFail($id);

        // El tipo propio no se cambia; el de otros, con permiso
        $datos = $request->all();
        $propio = (int) $autor->id === (int) $obj->id;
        if (!$propio) {
            $this->exigirPoderSobreTipo($autor, $obj->tipousuario_id);
        }
        if (!$autor->esAdmin() && ($propio || !$autor->tienePermiso('usuario'))) {
            unset($datos['tipousuario_id']);
        }
        if (isset($datos['tipousuario_id'])) {
            $this->exigirPoderSobreTipo($autor, $datos['tipousuario_id']);
        }
        $obj->update($datos);
        $obj = new UsuarioResource($obj);
        return response()->json($obj);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $obj = User::find($id);
        if(!empty($obj)){
            $this->exigirPoderSobreTipo(request()->user(), $obj->tipousuario_id);
            $obj->delete();
            return response()->json($obj);
        }

        return response()->json('No encontrado');
    }
}
