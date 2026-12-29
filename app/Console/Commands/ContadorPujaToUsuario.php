<?php

namespace App\Console\Commands;

use App\Models\Bien;
use App\Models\Proceso;
use App\Providers\Contador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ContadorPujaToUsuario extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'proceso:contador';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enviar Contador de ultima puja a los usuarios';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->iniciarProgramadas();

        $ids = Bien::join('procesos','procesos.id','=','biens.proceso_id')
                        ->whereNull('procesos.deleted_at')
                        ->whereNotIn('procesos.modalidad', Proceso::MODALIDADES_VIVA_VOZ)
                        ->where('biens.situacion','E')
                        ->pluck('biens.id');
        foreach($ids as $id){
            $avance = DB::transaction(function () use ($id) {
                $bien = Bien::lockForUpdate()->find($id);
                if(!$bien || $bien->situacion !== 'E'){
                    return null;
                }
                if(!$bien->bid_id){
                    if(now()->lt($this->plazoSinPujas($bien))){
                        // Con hora de fin, la sala recibe la cuenta regresiva aunque nadie haya pujado
                        $restan = optional($bien->proceso)->segundosParaElFin();
                        if(is_null($restan)){
                            return null;
                        }
                        $bien->segundoactual = $restan;
                        $bien->save();
                        return [$bien, [["contador"=>$restan,"mensaje"=>"Conteo subasta"]]];
                    }
                    $bien->situacion='F';
                    $bien->fechafin = date("Y-m-d H:i:s");
                    $bien->save();
                    return [$bien, [["contador"=>"-3","mensaje"=>"Subasta desierta"]]];
                }
                // Con hora de fin, el contador es lo que falta para ella; sin etapa, el tiempo sin pujas
                $bien->segundoactual = optional($bien->proceso)->segundosParaElFin()
                    ?? max(0, $bien->segundoactual - 1);
                $mensajes = [["contador"=>$bien->segundoactual,"mensaje"=>"Conteo subasta"]];
                if($bien->segundoactual === 0){
                    $bien->situacion='F';
                    $bien->fechafin = date("Y-m-d H:i:s");
                    $mensajes[] = ["contador"=>"-3","mensaje"=>"Finalizo subasta"];
                }
                $bien->save();
                return [$bien, $mensajes];
            });
            foreach($avance[1] ?? [] as $mensaje){
                Contador::dispatch($avance[0], $mensaje);
            }
        }
    }

    /**
     * Las electrónicas empiezan solas al llegar la hora de inicio de la etapa de subasta.
     */
    private function iniciarProgramadas()
    {
        $ahora = now();
        $ids = Bien::join('procesos','procesos.id','=','biens.proceso_id')
                        ->join('etapas','etapas.proceso_id','=','procesos.id')
                        ->whereNull('procesos.deleted_at')
                        ->whereNull('etapas.deleted_at')
                        ->whereNotIn('procesos.modalidad', Proceso::MODALIDADES_VIVA_VOZ)
                        ->where('procesos.tiempo','>',0)
                        ->where('etapas.tipo','3')
                        ->where('etapas.fechainicio','<=',$ahora)
                        ->where('etapas.fechafin','>',$ahora)
                        ->where('biens.situacion','P')
                        ->pluck('biens.id');
        foreach($ids as $id){
            $bien = DB::transaction(function () use ($id) {
                $bien = Bien::lockForUpdate()->find($id);
                if(!$bien || $bien->situacion !== 'P'){
                    return null;
                }
                $bien->situacion='E';
                $bien->fechainicio = date("Y-m-d H:i:s");
                $bien->segundoactual = $bien->proceso->tiempo;
                $bien->save();
                return $bien;
            });
            if($bien){
                Contador::dispatch($bien, ["contador"=>"-1","mensaje"=>"Empezo subasta"]);
            }
        }
    }

    /**
     * Sin pujas: hasta el fin de la etapa de subasta o, si no la hay, unos minutos.
     */
    private function plazoSinPujas(Bien $bien)
    {
        $inicio = \Carbon\Carbon::parse($bien->fechainicio);
        $etapa = optional($bien->proceso)->etapaPorTipo('3');
        $fin = $etapa ? \Carbon\Carbon::parse($etapa->fechafin) : null;

        return $fin && $fin->gt($inicio) ? $fin : $inicio->addMinutes(config('subasta.minutos_sin_pujas'));
    }
}
