<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tipousuario extends Model
{
    use SoftDeletes, HasFactory;
    // es_administrador y es_registro no son asignables: no se cambian desde la API
    protected $fillable = [
        'nombre'
    ];

    protected $casts = [
        'es_administrador' => 'boolean',
        'es_registro' => 'boolean',
    ];

    /**
     * Claves de config/permisos.php que tiene este tipo.
     */
    public function permisos()
    {
        $claves = array_keys(config('permisos'));
        if ($this->es_administrador) {
            return $claves;
        }

        return Acceso::join('opcionmenus', 'opcionmenus.id', '=', 'accesos.opcionmenu_id')
            ->where('accesos.tipousuario_id', $this->id)
            ->whereIn('opcionmenus.ruta', $claves)
            ->distinct()
            ->pluck('opcionmenus.ruta')
            ->all();
    }
}
