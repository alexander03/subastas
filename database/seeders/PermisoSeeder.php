<?php

namespace Database\Seeders;

use App\Models\Acceso;
use App\Models\Grupomenu;
use App\Models\Opcionmenu;
use App\Models\Tipousuario;
use Illuminate\Database\Seeder;

/**
 * Deja en base lo que pide config/permisos.php. Se puede ejecutar varias veces.
 */
class PermisoSeeder extends Seeder
{
    public function run()
    {
        $this->marcarTipos();

        $orden = 1;
        foreach (config('permisos') as $clave => $permiso) {
            $orden++;
            if (Opcionmenu::where('ruta', $clave)->exists()) {
                continue;
            }
            $grupo = Grupomenu::orderBy('id')->first()
                ?: Grupomenu::create(['nombre' => 'Configuracion', 'icono' => '', 'orden' => '1']);
            Opcionmenu::create(['nombre' => $permiso['nombre'], 'ruta' => $clave, 'icono' => '-', 'orden' => $orden, 'grupomenu_id' => $grupo->id]);
        }

        $opciones = Opcionmenu::whereIn('ruta', array_keys(config('permisos')))->pluck('id');
        foreach (Tipousuario::where('es_administrador', true)->get() as $tipo) {
            foreach ($opciones as $opcionId) {
                Acceso::firstOrCreate(['tipousuario_id' => $tipo->id, 'opcionmenu_id' => $opcionId]);
            }
        }
    }

    private function marcarTipos()
    {
        if (!Tipousuario::where('es_administrador', true)->exists()) {
            $admin = Tipousuario::orderBy('id')->first() ?: Tipousuario::create(['nombre' => 'Super Admin']);
            $admin->forceFill(['es_administrador' => true])->save();
        }

        if (!Tipousuario::where('es_registro', true)->exists()) {
            // En la instalación actual los participantes son el tipo 2
            $registro = Tipousuario::where('id', 2)->where('es_administrador', false)->first()
                ?: Tipousuario::create(['nombre' => 'Participante']);
            $registro->forceFill(['es_registro' => true])->save();
        }
    }
}
