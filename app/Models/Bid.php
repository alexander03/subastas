<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bid extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'bien_id',
        'amount',
    ];

    protected $with = ['user'];

    public const DATOS_PUBLICOS_USUARIO = ['id', 'nombres', 'apellidopaterno', 'apellidomaterno'];

    public function ocultarDatosDelPostor()
    {
        optional($this->user)->setVisible(self::DATOS_PUBLICOS_USUARIO);

        return $this;
    }

    public function bien()
    {
        return $this->belongsTo(Bien::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class,'user_id');
    }
}
