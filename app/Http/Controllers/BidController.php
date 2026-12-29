<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Bid;
use App\Models\Bien;
use App\Models\Inscripcion;
use App\Providers\BidPlaced;
use App\Providers\BidManual;
use App\Providers\Contador;
use Illuminate\Support\Facades\DB;

class BidController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'bien_id' => 'required',
        ]);
        $lista = Bid::where('bien_id', $data['bien_id'])->with('user')->get()->each->ocultarDatosDelPostor();
        return response()->json($lista);
    }

    public function store(Request $request)
    {
        // Solo se puja en nombre propio
        if ((int) $request->input('user_id') !== (int) $request->user()->id) {
            return response()->json(['message' => 'No puede pujar en nombre de otro usuario.'], 403);
        }

        $data = $request->validate([
            'user_id' => 'required|integer',
            'bien_id' => 'required|integer',
            'amount' => 'required|numeric|gt:0|max:9999999999999',
        ]);

        // El bien se bloquea para que dos pujas (o una puja y el contador) no se pisen
        [$bid, $bien] = DB::transaction(function () use ($data) {
            $bien = Bien::lockForUpdate()->find($data['bien_id']);
            abort_if(!$bien || !$bien->proceso, 404, 'El bien indicado no existe.');
            abort_if($bien->situacion === 'P', 422, 'Subasta aun no empieza');
            abort_if($bien->situacion !== 'E', 422, 'Subasta finalizada');
            // Pasada la hora ya no entran pujas, aunque el reloj aún no la haya cerrado
            $restan = $bien->proceso->segundosParaElFin();
            abort_if($restan === 0, 422, 'Subasta finalizada');

            $inscrito = Inscripcion::where('bien_id', $bien->id)
                ->where('usuario_id', $data['user_id'])
                ->where('situacion', 'A')
                ->exists();
            abort_unless($inscrito, 403, 'Necesita una inscripción aprobada para pujar por este bien.');

            $mayor = Bid::where('bien_id', $bien->id)->max('amount');
            $monto = round($data['amount'], 2);
            if (is_null($mayor)) {
                $base = (float) ($bien->proceso->preciobase > 0 ? $bien->proceso->preciobase : $bien->valorreferencia);
                abort_if($monto < $base, 422, "La primera puja no puede ser menor que $base.");
            } else {
                $minimo = round((float) $mayor + config('subasta.incremento_minimo'), 2);
                abort_if($monto <= (float) $mayor || $monto < $minimo, 422, "La puja debe ser mayor que $mayor" . ($minimo > $mayor ? " (mínimo $minimo)." : '.'));
            }

            $bid = Bid::create($data);
            //guardo la ultima puja (la más alta) al bien
            $bien->bid_id = $bid->id;
            $bien->segundoactual = $bien->proceso->esVivaVoz() ? null : $bien->proceso->tiempo;
            if (!is_null($restan)) {
                $bien->segundoactual = min($bien->segundoactual, $restan);
            }
            $bien->save();

            return [$bid, $bien];
        });

        $bid->ocultarDatosDelPostor();
        if ($bien->proceso->esVivaVoz()) {
            BidManual::dispatch($bid);
        } else {
            BidPlaced::dispatch($bid);
            Contador::dispatch($bien, ["contador" => $bien->segundoactual, "mensaje" => "Conteo subasta"]);
        }

        return response()->json($bid);
    }
}
