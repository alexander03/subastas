<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Acceso;
use Illuminate\Http\Request;
use App\Http\Resources\AccesoResource;

class AccesoController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $request->validate([
            'tipousuario_id' => 'nullable|integer',
        ]);
        $lista = AccesoResource::collection((Acceso::where('tipousuario_id',$request->input('tipousuario_id'))->latest()->paginate()));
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
        $data = $request->validate([
            'tipousuario_id' => 'required|integer|exists:tipousuarios,id,deleted_at,NULL',
            'opcionmenu_id' => 'required|integer|exists:opcionmenus,id',
        ]);
        $this->autorizar($request, $data['tipousuario_id'], $data['opcionmenu_id']);
        $obj = Acceso::create($data);
        return response()->json($obj);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Acceso  $acceso
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $obj = Acceso::findOrFail($id);
        return new AccesoResource($obj);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Acceso  $acceso
     * @return \Illuminate\Http\Response
     */
    public function update($id,Request $request)
    {
        $obj = Acceso::findOrFail($id);
        $data = $request->validate([
            'tipousuario_id' => 'nullable|integer|exists:tipousuarios,id,deleted_at,NULL',
            'opcionmenu_id' => 'nullable|integer|exists:opcionmenus,id',
        ]);
        $data = array_filter($data);
        $this->autorizar($request, $obj->tipousuario_id, $obj->opcionmenu_id);
        $this->autorizar($request, $data['tipousuario_id'] ?? $obj->tipousuario_id, $data['opcionmenu_id'] ?? $obj->opcionmenu_id);
        $obj->update($data);
        return response()->json($obj);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Acceso  $acceso
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $obj = Acceso::findOrFail($id);
        if(!empty($obj)){
            $this->autorizar(request(), $obj->tipousuario_id, $obj->opcionmenu_id);
            $obj->delete();
            return response()->json('Eliminado correctamente');
        }

        return response()->json('No encontrado');
    }

    private function autorizar(Request $request, $tipousuarioId, $opcionId)
    {
        abort_unless($request->user()->puedeAsignarAccesos($tipousuarioId, [$opcionId]), 403, 'No puede asignar ese permiso.');
    }
}
