<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Bien;
use App\Models\Inscripcion;
use Illuminate\Http\Request;

class AccesoSubastaController extends Controller
{
    /**
     * Indica si un usuario puede ingresar a la sala de subasta de un bien.
     *
     * | Momento | Inscrito aprobado | Los demás |
     * |---|---|---|
     * | Inscripciones abiertas | Espera | No entra |
     * | Inscripciones cerradas, antes de la subasta | Entra | No entra |
     * | Subasta en curso | Entra | No entra |
     * | Subasta finalizada | No entra | No entra |
     *
     * Enviar el token del usuario (`Authorization: Bearer`): sin él se le trata como "los demás".
     * "Inscrito aprobado" es quien tiene una inscripción aprobada para ese bien.
     */
    public function verificar(Request $request)
    {
        $data = $request->validate([
            'bien_id' => 'required|integer',
        ]);

        $bien = Bien::find($data['bien_id']);
        if (is_null($bien)) {
            return response()->json(['puede_ingresar' => false, 'motivo' => 'Bien no encontrado.'], 404);
        }

        if ($bien->situacion === 'F') {
            return response()->json(['puede_ingresar' => false, 'motivo' => 'La subasta ya finalizó.']);
        }

        // La ruta es pública: el usuario solo se conoce si la petición trae su token
        $usuario = auth('sanctum')->user();
        $aprobado = $usuario && Inscripcion::where('bien_id', $bien->id)
            ->where('usuario_id', $usuario->id)
            ->where('situacion', 'A')
            ->exists();

        if (!$aprobado) {
            return response()->json([
                'puede_ingresar' => false,
                'motivo' => 'Solo pueden ingresar los participantes con inscripción aprobada.',
            ]);
        }

        $inicio = $bien->proceso->inicioSubasta();
        $iniciada = $bien->situacion === 'E' || ($inicio && now()->gte($inicio));
        $inscripcionVigente = $bien->proceso->etapaPorTipo('2') && $bien->proceso->estadoInscripcion() !== 'cerrada';

        if (!$iniciada && $inscripcionVigente) {
            return response()->json([
                'puede_ingresar' => false,
                'motivo' => 'La sala se abre al cerrar las inscripciones.',
            ]);
        }

        return response()->json(['puede_ingresar' => true, 'motivo' => null]);
    }

    /**
     * Instrucciones de uso de la plataforma (apartado de ayuda).
     */
    public function instrucciones()
    {
        return response()->json([
            'manual_url' => url('manual-usuario'),
            'pasos' => [
                ['titulo' => 'Crear una cuenta', 'detalle' => 'Regístrese con sus datos. La cuenta creada puede participar en todas las etapas del proceso.'],
                ['titulo' => 'Inscribirse', 'detalle' => 'Elija el bien de su interés e inscríbase dentro del horario de inscripciones.'],
                ['titulo' => 'Subir voucher de pago', 'detalle' => 'Es obligatorio subir su voucher de pago; sin él no se puede aprobar su inscripción.'],
                ['titulo' => 'Esperar la aprobación', 'detalle' => 'El organizador revisará su inscripción y la aprobará o rechazará.'],
                ['titulo' => 'Ingresar a la subasta', 'detalle' => 'Con su inscripción aprobada puede ingresar desde que cierran las inscripciones y mientras la subasta no haya finalizado.'],
                ['titulo' => 'Pujar', 'detalle' => 'Realice sus pujas durante la subasta. Al finalizar se muestra el ganador.'],
            ],
        ]);
    }
}
