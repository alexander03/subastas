<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nombres',
        'apellidopaterno',
        'apellidomaterno',
        'dni',
        'telefono',
        'direccion',
        'distrito_id',
        'fechanacimiento',
        'email',
        'password',
        'tipousuario_id'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function esAdmin()
    {
        return (bool) optional($this->tipousuario)->es_administrador;
    }

    public function permisos()
    {
        return $this->tipousuario ? $this->tipousuario->permisos() : [];
    }

    public function tienePermiso(...$claves)
    {
        return $this->esAdmin() || count(array_intersect($claves, $this->permisos())) > 0;
    }

    /**
     * Es el propio usuario, o tiene el permiso para actuar sobre otros.
     */
    public function esPropioOPuede($usuarioId, $clave)
    {
        return (int) $this->id === (int) $usuarioId || $this->tienePermiso($clave);
    }

    /**
     * Quien no es administrador solo gestiona tipos (y sus usuarios) que no
     * tengan más permisos que los suyos.
     */
    public function puedeGestionarTipo($tipousuarioId)
    {
        if ($this->esAdmin()) {
            return true;
        }
        $tipo = Tipousuario::find($tipousuarioId);
        if (!$tipo) {
            return true;
        }
        $delTipo = array_intersect($tipo->permisos(), array_keys(config('permisos')));

        return !$tipo->es_administrador && count(array_diff($delTipo, $this->permisos())) === 0;
    }

    /**
     * Además, no reparte permisos que no tiene.
     */
    public function puedeAsignarAccesos($tipousuarioId, array $opcionIds = [])
    {
        if ($this->esAdmin()) {
            return true;
        }
        if (!$this->puedeGestionarTipo($tipousuarioId)) {
            return false;
        }
        $pedidos = Opcionmenu::whereIn('id', $opcionIds)->whereIn('ruta', array_keys(config('permisos')))->pluck('ruta')->all();

        return count(array_diff($pedidos, $this->permisos())) === 0;
    }

    public function setPasswordAttribute($value) {
        $this->attributes['password'] = bcrypt($value);
    }

    public function tipousuario()
    {
        return $this->hasOne(Tipousuario::class,'id','tipousuario_id');
    }

    public function distrito()
    {
        return $this->hasOne(Distrito::class,'id','distrito_id');
    }

    public function procesos()
    {
        return $this->belongsToMany(Proceso::class,'bases','usuario_id','proceso_id');
    }
}
