<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Bases;
use Illuminate\Http\Request;
use App\Http\Resources\BasesResource;
use Faker\Provider\Base;

class BasesController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $consulta = Bases::latest();
        if (!request()->user()->tienePermiso('procesos')) {
            $consulta->where('usuario_id', request()->user()->id);
        }
        $lista = BasesResource::collection($consulta->paginate());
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
        abort_unless($request->user()->esPropioOPuede($request->input('usuario_id'), 'procesos'), 403, 'No puede registrar bases de otro usuario.');
        $data = $request->validate([
            'proceso_id' => 'required|integer|exists:procesos,id,deleted_at,NULL',
            'usuario_id' => 'required|integer|exists:users,id',
            'situacion' => 'nullable|string|max:1',
            'comentario' => 'nullable|string|max:255',
        ]);
        // El participante no decide la situación de sus bases
        if (!$request->user()->tienePermiso('procesos') || empty($data['situacion'])) {
            $data['situacion'] = 'P';
        }
        $obj = Bases::create($data);
        return response()->json($obj);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Bases  $bases
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $obj = Bases::findOrFail($id);
        abort_unless(request()->user()->esPropioOPuede($obj->usuario_id, 'procesos'), 403, 'No tiene permiso para ver estas bases.');
        return new BasesResource($obj);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Bases  $bases
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $obj = Bases::findOrFail($id);
        $obj->update($request->all());
        return response()->json($obj);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Bases  $bases
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $obj = Bases::findOrFail($id);
        if(!empty($obj)){
            $obj->delete();
            return response()->json($obj);
        }

        return response()->json('No encontrado');
    }
}
