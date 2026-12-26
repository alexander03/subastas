<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Tipousuario;
use App\Models\Acceso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Resources\TipousuarioResource;

class TipousuarioController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $lista = TipousuarioResource::collection((Tipousuario::latest()->paginate()));
        return response()->json($lista);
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
            'nombre' => 'required|string|max:255',
        ]);
        $obj = Tipousuario::create($request->all());
        return response()->json($obj);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Tipousuario  $tipousuario
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $obj = Tipousuario::findOrFail($id);
        return new TipousuarioResource($obj);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Tipousuario  $tipousuario
     * @return \Illuminate\Http\Response
     */
    public function update($id,Request $request)
    {
        $request->validate([
            'nombre' => 'sometimes|required|string|max:255',
        ]);
        $obj = Tipousuario::findOrFail($id);
        abort_unless($request->user()->puedeAsignarAccesos($obj->id), 403, 'No puede modificar ese tipo de usuario.');
        $obj->update($request->all());
        return response()->json($obj);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Tipousuario  $tipousuario
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $obj = Tipousuario::findOrFail($id);
        if(!empty($obj)){
            abort_if($obj->es_administrador || $obj->es_registro, 422, 'Este tipo de usuario es del sistema y no se puede borrar.');
            abort_unless(request()->user()->puedeGestionarTipo($obj->id), 403, 'No puede borrar ese tipo de usuario.');
            $obj->delete();
            return response()->json($obj);
        }

        return response()->json('No encontrado');
    }

    /**
     * Reemplaza los accesos (permisos) de un tipo de usuario.
     * "accesos" es la lista de opcionmenu_id, como arreglo o como texto JSON.
     */
    public function acceso(Request $request)
    {
        if (is_string($request->input('accesos'))) {
            $request->merge(['accesos' => json_decode($request->input('accesos'), true)]);
        }
        $data = $request->validate([
            'id' => 'required|integer|exists:tipousuarios,id,deleted_at,NULL',
            'accesos' => 'present|array',
            'accesos.*' => 'integer|distinct|exists:opcionmenus,id',
        ]);
        $obj = Tipousuario::findOrFail($data['id']);
        abort_unless($request->user()->puedeAsignarAccesos($obj->id, $data['accesos']), 403, 'No puede asignar esos permisos.');

        DB::transaction(function () use ($obj, $data) {
            Acceso::where('tipousuario_id', $obj->id)->delete();
            foreach ($data['accesos'] as $opcionId) {
                Acceso::create(['tipousuario_id' => $obj->id, 'opcionmenu_id' => $opcionId]);
            }
        });

        return response()->json($obj);
    }
}
