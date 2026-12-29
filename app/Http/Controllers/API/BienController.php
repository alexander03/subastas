<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Bien;
use Carbon\Carbon;
use App\Models\Etapa;
use App\Models\Bid;
use App\Http\Resources\BienResource;
use Illuminate\Http\Request;
use App\Providers\Subasta;
use App\Providers\Contador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class BienController extends Controller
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
        $lista = BienResource::collection((Bien::where('proceso_id', '=', $request->input('proceso_id'))->latest()->paginate()));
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
            'proceso_id' => 'required|integer|exists:procesos,id,deleted_at,NULL',
            'producto_id' => 'required|integer|exists:productos,id,deleted_at,NULL',
            'valorreferencia' => 'required|numeric|min:0',
            'garantia' => 'required|numeric|min:0',
        ]);
        $obj = Bien::create($data + ['situacion' => 'P']);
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
        $obj = Bien::with('proceso')->findOrFail($id);
        $obj->descripcionProceso = optional($obj->proceso)->descripcion;
        // Horario programado; fechainicio y fechafin del bien son cuando de verdad empezó y cerró
        $etapa = optional($obj->proceso)->etapaPorTipo('3');
        $obj->fechainiciosubasta = optional($etapa)->fechainicio;
        $obj->fechafinsubasta = optional($etapa)->fechafin;
        // Cuánto falta para que cierre: null si no ha empezado, o a viva voz sin conteo
        $obj->segundosrestantes = ['F' => 0, 'E' => $obj->bid_id ? $obj->segundoactual : optional($obj->proceso)->segundosParaElFin()][$obj->situacion] ?? null;
        unset($obj->proceso);
        return response()->json($obj);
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
        $data = $request->validate([
            'situacion' => 'nullable|string|in:P,E,F',
            'valorreferencia' => 'nullable|numeric|min:0',
            'garantia' => 'nullable|numeric|min:0',
            'proceso_id' => 'nullable|integer|exists:procesos,id,deleted_at,NULL',
            'producto_id' => 'nullable|integer|exists:productos,id',
            'bid_id' => 'nullable|integer',
            'segundoactual' => 'nullable|integer',
            'fechainicio' => 'nullable|date',
            'fechafin' => 'nullable|date',
        ]);
        $obj = Bien::findOrFail($id);
        abort_if($obj->situacion !== 'P', 422, 'No se puede modificar un bien en subasta o finalizado.');

        // El estado de la subasta solo lo cambian las acciones de la subasta
        foreach (['situacion', 'bid_id', 'segundoactual', 'fechainicio', 'fechafin'] as $campo) {
            abort_if($request->filled($campo) && (string) $request->input($campo) !== (string) $obj->$campo, 422, "El campo $campo no se puede cambiar a mano.");
        }
        $obj->update(array_filter(
            array_intersect_key($data, array_flip(['valorreferencia', 'garantia', 'proceso_id', 'producto_id'])),
            fn ($v) => !is_null($v)
        ));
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
        $obj = Bien::findOrFail($id);
        abort_if($obj->situacion !== 'P', 422, 'No se puede borrar un bien en subasta o finalizado.');
        $obj->delete();
        return response()->json($obj);
    }

    public function empezarSubasta(Request $request){
        $request->validate(['bien_id' => 'required|integer']);

        return $this->cambiarSubasta($request, 'P', Contador::class, function (Bien $bien) {
            abort_if($bien->proceso->esVivaVoz(), 422, 'Este proceso es a viva voz: use el inicio manual.');
            abort_if(!$bien->proceso->tiempo, 422, 'El proceso no tiene tiempo configurado.');
            $this->exigirEtapaVigente($bien);
            $bien->situacion='E';
            $bien->fechainicio = date("Y-m-d H:i:s");
            $bien->segundoactual = $bien->proceso->tiempo;
            return ["contador"=>"-1","mensaje"=>"Empezo subasta"];
        }, "Empezo subasta");
    }

    public function empezarSubastaManual(Request $request){
        $request->validate(['bien_id' => 'required|integer']);

        return $this->cambiarSubasta($request, 'P', Subasta::class, function (Bien $bien) {
            abort_unless($bien->proceso->esVivaVoz(), 422, 'Este proceso es electrónico: use el inicio automático.');
            $this->exigirEtapaVigente($bien);
            $bien->situacion='E';
            $bien->fechainicio = date("Y-m-d H:i:s");
            $bien->segundoactual = null;
            return ["contador"=>"-1","mensaje"=>"Empezo subasta"];
        }, "Empezo subasta");
    }

    public function contadorSubastaManual(Request $request){
        $request->validate(['bien_id' => 'required|integer']);

        return $this->cambiarSubasta($request, 'E', Subasta::class, function (Bien $bien) {
            abort_if(!$bien->proceso->tiempo, 422, 'El proceso no tiene tiempo configurado.');
            $bien->segundoactual = $bien->proceso->tiempo;
            return ["contador"=>$bien->segundoactual,"mensaje"=>"Conteo subasta"];
        }, "Empezo contador");
    }

    public function finalizarSubastaManual(Request $request){
        $request->validate(['bien_id' => 'required|integer']);

        return $this->cambiarSubasta($request, 'E', Subasta::class, function (Bien $bien) {
            $bien->situacion='F';
            $bien->fechafin = date("Y-m-d H:i:s");
            return ["contador"=>"-3","mensaje"=>"Finalizo subasta"];
        }, "Finalizo subasta");
    }

    /**
     * Aplaza la subasta: mueve la etapa de subasta del proceso y devuelve a pendiente
     * sus bienes en curso, y el indicado aunque ya haya finalizado (se reabre).
     * La etapa es de todo el proceso: si alguno de esos tiene pujas
     * solo se aplaza pidiendo anularlas (anular_pujas).
     */
    public function aplazarSubasta(Request $request)
    {
        $data = $request->validate([
            'bien_id' => 'required|integer',
            'fechainicio' => 'required|date|after:now',
            'fechafin' => 'required|date|after:fechainicio',
            'anular_pujas' => 'nullable|boolean',
        ]);

        [$bien, $detenidos] = DB::transaction(function () use ($data) {
            $bien = Bien::findOrFail($data['bien_id']);
            abort_if(!$bien->proceso, 422, 'El proceso del bien no existe.');
            // Se bloquean para que no entre una puja mientras se aplaza
            $bienes = Bien::where('proceso_id', $bien->proceso_id)->lockForUpdate()->get()->keyBy('id');
            $bien = $bienes->get($bien->id);
            // Los demás finalizados del proceso no se tocan
            $enCurso = $bienes->where('situacion', 'E');
            if ($bien->situacion === 'F') {
                $enCurso->put($bien->id, $bien);
            }
            $pujas = Bid::whereIn('bien_id', $enCurso->pluck('id'));
            if (!empty($data['anular_pujas'])) {
                $pujas->delete();
            } else {
                abort_if($pujas->exists(), 422, 'No se puede aplazar: la subasta ya tiene pujas.');
            }

            Etapa::updateOrCreate(
                ['proceso_id' => $bien->proceso_id, 'tipo' => '3'],
                ['fechainicio' => Carbon::parse($data['fechainicio']), 'fechafin' => Carbon::parse($data['fechafin']), 'situacion' => 'P']
            );
            foreach ($enCurso as $detenido) {
                $detenido->situacion = 'P';
                $detenido->bid_id = null;
                $detenido->segundoactual = null;
                $detenido->fechainicio = null;
                $detenido->fechafin = null;
                $detenido->save();
            }

            return [$bien->fresh(), $enCurso];
        });

        // Aviso a las salas que estaban abiertas, por el canal de cada modalidad
        foreach ($detenidos as $detenido) {
            $evento = $detenido->proceso->esVivaVoz() ? Subasta::class : Contador::class;
            $evento::dispatch($detenido, ["contador" => "-2", "mensaje" => "Subasta aplazada"]);
        }

        return response()->json($bien);
    }

    private function exigirEtapaVigente(Bien $bien)
    {
        $etapa = $bien->proceso->etapaPorTipo('3');
        if (!config('subasta.respetar_fechas_etapa') || !$etapa) {
            return;
        }
        abort_if(now()->lt(\Carbon\Carbon::parse($etapa->fechainicio)), 422, 'La etapa de subasta aún no inicia.');
        abort_if(now()->gt(\Carbon\Carbon::parse($etapa->fechafin)), 422, 'La etapa de subasta ya venció.');
    }

    /**
     * Aplica un cambio de la subasta sobre el bien bloqueado y avisa del resultado.
     */
    private function cambiarSubasta(Request $request, $desde, $evento, callable $cambio, $respuesta)
    {
        $data = $request->only('bien_id');

        [$bien, $mensaje] = DB::transaction(function () use ($data, $desde, $cambio) {
            $bien = Bien::lockForUpdate()->findOrFail($data['bien_id']);
            abort_if(!$bien->proceso, 422, 'El proceso del bien no existe.');
            abort_if($bien->situacion !== $desde, 422, [
                'P' => 'Subasta no iniciada',
                'E' => 'Subasta en proceso',
                'F' => 'Subasta ya finalizada',
            ][$bien->situacion] ?? 'Estado no válido.');
            $mensaje = $cambio($bien);
            $bien->save();

            return [$bien, $mensaje];
        });

        $evento::dispatch($bien, $mensaje);

        return response()->json($respuesta);
    }
}
