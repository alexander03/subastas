<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Opcionmenu;
use App\Models\Tipousuario;

class PermisoController extends Controller
{
    /**
     * Catálogo de permisos. El opcionmenu_id es el que se envía a POST /api/tipousuario/acceso.
     */
    public function index()
    {
        $opciones = Opcionmenu::whereIn('ruta', array_keys(config('permisos')))->pluck('id', 'ruta');
        $lista = [];
        foreach (config('permisos') as $clave => $permiso) {
            $lista[] = ['clave' => $clave] + $permiso + ['opcionmenu_id' => $opciones[$clave] ?? null];
        }

        return response()->json($lista);
    }

    /**
     * Permisos efectivos de un tipo de usuario.
     */
    public function porTipo($id)
    {
        $tipo = Tipousuario::findOrFail($id);

        return response()->json([
            'tipousuario_id' => $tipo->id,
            'nombre' => $tipo->nombre,
            'es_administrador' => $tipo->es_administrador,
            'es_registro' => $tipo->es_registro,
            'permisos' => $tipo->permisos(),
        ]);
    }
}
