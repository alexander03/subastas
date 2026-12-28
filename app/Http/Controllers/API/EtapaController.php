<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Etapa;
use App\Http\Resources\EtapaResource;
use Illuminate\Http\Request;

class EtapaController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $request->validate([
            'proceso_id' => 'nullable|integer',
        ]);
        $lista = EtapaResource::collection((Etapa::where('proceso_id','=',$request->input('proceso_id'))->latest()->paginate()));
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
            'tipo' => 'required|integer|between:1,9',
            'fechainicio' => 'required|date',
            'fechafin' => 'required|date|after_or_equal:fechainicio',
            'situacion' => 'required|string|max:1',
            'proceso_id' => 'required|integer|exists:procesos,id,deleted_at,NULL',
        ]);
        $obj = Etapa::create($request->all());
        return response()->json($obj);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $obj = Etapa::findOrFail($id);
        return new EtapaResource($obj);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'tipo' => 'nullable',
            'fechainicio' => 'nullable|date',
            'fechafin' => 'nullable|date',
            'situacion' => 'nullable',
            'proceso_id' => 'nullable|integer',
            'etapa_id' => 'nullable|integer',
        ]);
        $obj = Etapa::findOrFail($id);
        $obj->update($request->all());
        return response()->json($obj);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $obj = Etapa::findOrFail($id);
        if(!empty($obj)){
            $obj->delete();
            return response()->json($obj);
        }

        return response()->json('No encontrado');
    }
}
