<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Proceso;
use App\Models\Bien;
use App\Models\Bid;
use App\Models\Producto;
use App\Models\Etapa;
use App\Models\Inscripcion;
use App\Http\Requests\ProcesoRequest;
use App\Http\Resources\ProcesoResource;
use App\Models\Bases;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

class ProcesoController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $lista = ProcesoResource::collection((Proceso::latest()->paginate()));
        return response()->json($lista);
    }

    public function list()
    {
        $lista = Proceso::with(['bienes', 'etapas','media','empresa'])->latest()->get();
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
            'nombre' => 'required|string|max:100',
            'descripcion' => 'required|string',
            'fechainicio' => 'required|date',
            'fechafin' => 'required|date|after_or_equal:fechainicio',
            'tipo' => 'required|string|max:20',
            'situacion' => 'required|string|max:1',
            'modalidad' => 'required|string|max:20',
            'empresa_id' => 'required|integer|exists:empresas,id',
        ]);
        $obj = Proceso::create($request->all());
        return response()->json($obj);
    }

    public function store2(ProcesoRequest $request)
    {
        $data = json_decode($request->input('data'));
        $bienes = $data->products;
        $etapas = $data->stages;
        $obj = DB::transaction(function () use ($request, $data, $bienes, $etapas) {
        $obj = Proceso::create((array) $data->process);
        foreach ($bienes as $key => $value) {
            $producto = Producto::find(intval($value->id));
            if (!is_null($producto)) {
                $input = array(
                    "producto_id" => intval($value->id),
                    "proceso_id" => $obj->id,
                    "situacion" => 'P',
                    "garantia" => $value->garantia,
                    "valorreferencia" => $producto->valor
                );
                Bien::create($input);
            }
        }
        foreach ($etapas as $key => $value) {
            $input = $value;
            $input->proceso_id = $obj->id;
            Etapa::create((array) $input);
        }
        if (isset($request['image'])) {
            $obj->clearMediaCollection('images');
            $obj->addMediaFromRequest('image')->toMediaCollection('images');
        }
        if (isset($request['bases'])) {
            $obj->clearMediaCollection('bases');
            $obj->addMediaFromRequest('bases')->toMediaCollection('bases');
        }
        return $obj;
        });
        $obj->load(['bienes', 'etapas','empresa']);
        return response()->json($obj);
    }

    public function show($id)
    {
        $obj = Proceso::findOrFail($id);
        return new ProcesoResource($obj);
    }

    public function update2(ProcesoRequest $request)
    {
        $data = json_decode($request->input('data'));
        $obj = DB::transaction(function () use ($request, $data) {
            $obj = Proceso::findOrFail($request->input('id'));
            $actuales = Bien::where('proceso_id', $obj->id)->lockForUpdate()->get()->keyBy('producto_id');
            $pedidos = collect($data->products)->keyBy(fn ($b) => (int) $b->id);
            $quitados = $actuales->reject(fn ($bien, $productoId) => $pedidos->has($productoId));
            abort_if($quitados->contains('situacion', 'F'), 422, 'No se puede quitar un bien que ya fue subastado.');
            // Con una subasta en curso se puede editar, pero no las reglas con las que se está pujando
            if ($actuales->contains('situacion', 'E')) {
                abort_if($quitados->contains('situacion', 'E'), 422, 'No se puede quitar un bien que está en subasta.');
                foreach (['modalidad', 'tiempo', 'preciobase'] as $campo) {
                    abort_if(
                        property_exists($data->process, $campo) && $data->process->$campo != $obj->$campo,
                        422,
                        "No se puede cambiar el campo $campo mientras hay un bien en subasta."
                    );
                }
            }

            // Con pujas, la hora solo se cambia aplazando: ahí se decide qué pasa con ellas
            if (Bid::whereIn('bien_id', $actuales->where('situacion', 'E')->pluck('id'))->exists()) {
                $etapa = $obj->etapaPorTipo('3');
                $minuto = fn ($fecha) => \Carbon\Carbon::parse($fecha)->format('Y-m-d H:i');
                foreach ($data->stages as $nueva) {
                    abort_if(
                        (string) $nueva->tipo === '3' && $etapa
                            && ($minuto($nueva->fechainicio) !== $minuto($etapa->fechainicio) || $minuto($nueva->fechafin) !== $minuto($etapa->fechafin)),
                        422,
                        'No se puede cambiar la hora de una subasta con pujas. Use la opción de aplazar.'
                    );
                }
            }

            $obj->update((array) $data->process);
            foreach ($pedidos as $productoId => $pedido) {
                $producto = Producto::find($productoId);
                $bien = $actuales->get($productoId);
                // Los bienes en subasta o ya subastados se conservan como están
                if (is_null($producto) || in_array(optional($bien)->situacion, ['E', 'F'], true)) {
                    continue;
                }
                $valores = ['garantia' => $pedido->garantia, 'valorreferencia' => $producto->valor];
                if ($bien) {
                    $bien->update($valores);
                } else {
                    Bien::create($valores + ['producto_id' => $productoId, 'proceso_id' => $obj->id, 'situacion' => 'P']);
                }
            }
            $quitados->each->delete();

            foreach ($data->stages as $etapa) {
                Etapa::updateOrCreate(
                    ['proceso_id' => $obj->id, 'tipo' => $etapa->tipo],
                    ['proceso_id' => $obj->id] + (array) $etapa
                );
            }

            if (isset($request['image'])) {
                $obj->clearMediaCollection('images');
                $obj->addMediaFromRequest('image')->toMediaCollection('images');
            }
            if (isset($request['bases'])) {
                $obj->clearMediaCollection('bases');
                $obj->addMediaFromRequest('bases')->toMediaCollection('bases');
            }

            return $obj;
        });
        $obj->load(['bienes', 'etapas','empresa']);
        return response()->json($obj);
    }

    public function destroy($id)
    {
        $obj = Proceso::findOrFail($id);
        DB::transaction(function () use ($obj) {
            $bienes = Bien::where('proceso_id', $obj->id)->lockForUpdate()->get();
            abort_if($bienes->contains('situacion', 'E'), 422, 'No se puede borrar un proceso con un bien en subasta.');
            Inscripcion::whereIn('bien_id', $bienes->pluck('id'))->delete();
            $bienes->each->delete();
            Etapa::where('proceso_id', $obj->id)->delete();
            $obj->delete();
        });
        return response()->json($obj);
    }

    public function obtenerProcesosDeUsuario($usuarioId)
    {
        abort_unless(request()->user()->esPropioOPuede($usuarioId, 'procesos'), 403, 'No tiene permiso para ver esos procesos.');
        $usuario = User::findOrFail($usuarioId);

        // Accede a las procesos del usuario
        $procesos = $usuario->procesos;

        // $procesos contendrá una colección de objetos Inscripcion
        return response()->json($procesos);
    }

    public function obtenerGanadorProceso(Request $request)
    {
        $request->validate([
            'proceso_id' => 'nullable|integer',
            'bien_id' => 'nullable|integer',
        ]);
        $proceso_id = $request->input('proceso_id');
        $bien_id = $request->input('bien_id');
        $lista = Bien::where('situacion','like','F');
        if($request->filled('proceso_id') && $proceso_id!="0"){
            $lista = $lista->where('proceso_id','=',$proceso_id);
        }
        if($request->filled('bien_id') && $bien_id!="0"){
            $lista = $lista->where('id','=',$bien_id);
        }
        // Informacion con las puja ganadora
        $data = $lista->with('bid')->get();
        if (!$request->user()->tienePermiso('subastas')) {
            $data->each(fn ($bien) => optional($bien->bid)->ocultarDatosDelPostor());
        }
        // $procesos contendrá una colección de objetos Inscripcion
        return response()->json($data);
    }

    public function obtenerProcesosUltimos(){
        $data = Proceso::join('etapas','etapas.proceso_id','=','procesos.id')
                    ->where('etapas.tipo','like','3')
                    ->orderBy('etapas.fechainicio','asc')
                    ->with(['media','bienes','empresa','etapas'])
                    ->select('procesos.*')
                    ->get();
        return response()->json($data);
    }

    public function obtenerFiltroWeb(Request $request){
        $request->validate([
            'modalidad' => 'nullable|string',
            'categoria_id' => 'nullable|integer',
            'provincia' => 'nullable|string',
            'empresa_id' => 'nullable|integer',
            'preciomin' => 'nullable|numeric',
            'preciomax' => 'nullable|numeric',
        ]);
        $lista = Proceso::join('biens','biens.proceso_id','=','procesos.id')
                ->join('etapas','etapas.proceso_id','=','procesos.id')
                ->join('productos','productos.id','=','biens.producto_id')
                //->where('biens.situacion','like','P')
                ->where('etapas.tipo','like','3')
                ->orderBy('etapas.fechainicio','asc')
                ->whereNull('biens.deleted_at')
                ->whereNull('productos.deleted_at');
        if($request->input('modalidad')!="" && !is_null($request->input('modalidad'))){
            $lista = $lista->where('procesos.modalidad','like',$request->input('modalidad'));
        }
        if($request->input('categoria_id')!="" && !is_null($request->input('categoria_id'))){
            $lista = $lista->where('productos.categoria_id','=',$request->input('categoria_id'));
        }
        if($request->input('provincia')!="" && !is_null($request->input('provincia'))){
            $lista = $lista->where('productos.distrito_id','like',$request->input('provincia').'%');
        }
        if($request->input('empresa_id')!="" && !is_null($request->input('empresa_id'))){
            $lista = $lista->where('procesos.empresa_id','=',$request->input('empresa_id'));
        }
        if($request->input('preciomin')!="" && !is_null($request->input('preciomin'))){
            $lista = $lista->where('biens.valorreferencia','>=',$request->input('preciomin'));
        }
        if($request->input('preciomax')!="" && !is_null($request->input('preciomax'))){
            $lista = $lista->where('biens.valorreferencia','<=',$request->input('preciomax'));
        }
        $lista = $lista->select('procesos.*')
                    ->with(['media','bienes','empresa','etapas'])
                    ->get();
        return response()->json($lista);
    }

    public function obtenerProceso(Request $request){
        // Solo documenta los parametros en Scramble; son opcionales para no cambiar el comportamiento actual.
        $request->validate([
            'proceso_id' => 'nullable|integer',
            'bien_id' => 'nullable|integer',
        ]);
        $lista = Proceso::join('biens','biens.proceso_id','=','procesos.id')
                ->join('productos','productos.id','=','biens.producto_id')
                //->where('biens.situacion','like','P')
                ->whereNull('biens.deleted_at')
                ->whereNull('productos.deleted_at')
                ->where('procesos.id','=',$request->input('proceso_id'))
                ->where('biens.id','=',$request->input('bien_id'));
        $lista = $lista->select('procesos.*')
                    ->orderBy('procesos.fechainicio','asc')
                    ->with('bienes', function ($query) use($request) {
                        $query->where('id','=',$request->input('bien_id'));
                    })
                    ->with(['media'])
                    ->get();
        return response()->json($lista);
    }

    public function listaPDF(Request $request)
    {
        $request->validate([
            'fechainicio' => 'nullable|date',
            'fechafin' => 'nullable|date',
        ]);
        $lista = Proceso::query();
        if($request->filled('fechainicio')){
            $lista = $lista->where('procesos.fechainicio','>=',$request->input('fechainicio'));
        }
        if(!is_null($request->input('fechafin')) && !empty($request->input('fechafin'))){
            $lista = $lista->where('procesos.fechainicio','<=',$request->input('fechafin'));
        }
        $lista = $lista->select('procesos.*')
                    ->orderBy('procesos.fechainicio','asc')
                    ->with(['media','empresa'])
                    ->get();
        
        $pdf = Pdf::loadView('proceso', [
            'lista' => $lista,
        ]);

        //return $pdf->stream('proceso.pdf');
        return $pdf->download('procesos_' . date('Y-m-d') . '.pdf');
    }

    public function listaBienesPDF(Request $request)
    {
        $request->validate([
            'proceso_id' => 'nullable|integer',
        ]);
        $lista = Proceso::join('biens','biens.proceso_id','=','procesos.id')
                ->join('productos','productos.id','=','biens.producto_id')
                ->whereNull('biens.deleted_at')
                ->whereNull('productos.deleted_at');
        if(!is_null($request->input('proceso_id')) && $request->input('proceso_id')!=""){
            $lista = $lista->where('procesos.id','=',$request->input('proceso_id'));
        }
        $lista = $lista->select('procesos.*','biens.id as bien_id')
                    ->orderBy('procesos.fechainicio','asc')
                    ->with(['media','empresa','bienes'])
                    ->get();
        
        $pdf = Pdf::loadView('procesoBien', [
            'lista' => $lista,
        ]);

        //return $pdf->stream('proceso.pdf');
        return $pdf->download('procesosBienes_' . date('Y-m-d') . '.pdf');
    }

    public function listaParticipantesPDF(Request $request)
    {
        $request->validate([
            'proceso_id' => 'nullable|integer',
            'bien_id' => 'nullable|integer',
        ]);
        $proceso_id = $request->input('proceso_id');
        $bien_id = $request->input('bien_id');
        $lista = Proceso::join('biens','biens.proceso_id','=','procesos.id')
                ->join('productos','productos.id','=','biens.producto_id')
                ->join('inscripcions','inscripcions.bien_id','=','biens.id')
                ->join('users','inscripcions.usuario_id','=','users.id')
                ->whereNull('biens.deleted_at')
                ->whereNull('inscripcions.deleted_at')
                ->whereNull('productos.deleted_at');
        if(!is_null($proceso_id) && $proceso_id!=""){
            $lista = $lista->where('procesos.id','=',$proceso_id);
        }
        if(!is_null($bien_id) && $bien_id!=""){
            $lista = $lista->where('biens.id','=',$bien_id);
        }
        $lista = $lista->select('procesos.*','biens.id as bien_id','users.nombres','users.apellidopaterno','users.apellidomaterno','inscripcions.situacion as situacion_inscripcion')
                    ->orderBy('procesos.fechainicio','asc')
                    ->with(['media','empresa','bienes'])
                    ->get();
        
        $pdf = Pdf::loadView('procesoParticipantes', [
            'lista' => $lista,
        ]);

        //return $pdf->stream('proceso.pdf');
        return $pdf->download('procesosParticipantes_' . date('Y-m-d') . '.pdf');
        
    }

    public function listaGanadorPDF(Request $request)
    {
        $request->validate([
            'proceso_id' => 'nullable|integer',
            'bien_id' => 'nullable|integer',
        ]);
        $proceso_id = $request->input('proceso_id');
        $bien_id = $request->input('bien_id');
        $lista = Proceso::join('biens','biens.proceso_id','=','procesos.id')
                ->join('productos','productos.id','=','biens.producto_id')
                ->where('biens.situacion','F')
                ->whereNull('biens.deleted_at')
                ->whereNull('productos.deleted_at');
        if(!is_null($proceso_id) && $proceso_id!=""){
            $lista = $lista->where('procesos.id','=',$proceso_id);
        }
        if(!is_null($bien_id) && $bien_id!=""){
            $lista = $lista->where('biens.id','=',$bien_id);
        }
        $lista = $lista->select('procesos.*','biens.id as bien_id')
                    ->orderBy('procesos.fechainicio','asc')
                    ->with(['media','empresa','bienes'])
                    ->get();

        $pdf = Pdf::loadView('procesoGanadores', [
            'lista' => $lista,
        ]);

        //return $pdf->stream('proceso.pdf');
        return $pdf->download('procesosGanador_' . date('Y-m-d') . '.pdf');
    }

}
