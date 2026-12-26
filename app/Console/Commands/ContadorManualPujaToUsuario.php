<?php

namespace App\Console\Commands;

use App\Models\Bien;
use App\Models\Proceso;
use App\Providers\Subasta;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ContadorManualPujaToUsuario extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'proceso:contadormanual';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Enviar Contador Manual de ultima puja a los usuarios';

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
        $ids = Bien::join('procesos','procesos.id','=','biens.proceso_id')
                        ->whereNull('procesos.deleted_at')
                        ->whereIn('procesos.modalidad', Proceso::MODALIDADES_VIVA_VOZ)
                        ->where('biens.situacion','E')
                        ->pluck('biens.id');
        foreach($ids as $id){
            $avance = DB::transaction(function () use ($id) {
                $bien = Bien::lockForUpdate()->find($id);
                if(!$bien || $bien->situacion !== 'E' || !$bien->bid_id || is_null($bien->segundoactual)){
                    return null;
                }
                $bien->segundoactual = max(0, $bien->segundoactual - 1);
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
                Subasta::dispatch($avance[0], $mensaje);
            }
        }
    }
}
