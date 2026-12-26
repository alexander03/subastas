<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Opcionmenu;
use Illuminate\Http\Request;
use App\Http\Resources\OpcionmenuResource;

class OpcionmenuController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $lista = OpcionmenuResource::collection((Opcionmenu::latest()->paginate()));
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
        $this->protegerPermisos($request->input('ruta'));
        $request->validate([
            'nombre' => 'required|string|max:255',
            'ruta' => 'required|string|max:255',
            'orden' => 'required|integer',
            'icono' => 'required|string|max:255',
            'grupomenu_id' => 'required|integer|exists:grupomenus,id',
        ]);
        $obj = Opcionmenu::create($request->all());
        return response()->json($obj);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Opcionmenu  $opcionmenu
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $obj = Opcionmenu::findOrFail($id);
        return new OpcionmenuResource($obj);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Opcionmenu  $opcionmenu
     * @return \Illuminate\Http\Response
     */
    public function update($id,Request $request)
    {
        $obj = Opcionmenu::findOrFail($id);
        if ($request->has('ruta') && $request->input('ruta') !== $obj->ruta) {
            abort_if(array_key_exists($obj->ruta, config('permisos')), 422, 'No se puede cambiar la ruta: de ella depende un permiso.');
            $this->protegerPermisos($request->input('ruta'));
        }
        $obj->update($request->all());
        return response()->json($obj);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Opcionmenu  $opcionmenu
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $obj = Opcionmenu::findOrFail($id);
        if(!empty($obj)){
            abort_if(array_key_exists($obj->ruta, config('permisos')), 422, 'No se puede borrar: de esta opción depende un permiso.');
            $obj->delete();
            return response()->json($obj);
        }

        return response()->json('No encontrado');
    }

    private function protegerPermisos($ruta)
    {
        $repetida = array_key_exists((string) $ruta, config('permisos')) && Opcionmenu::where('ruta', $ruta)->exists();
        abort_if($repetida, 422, 'Ya existe una opción para ese permiso.');
    }
}
