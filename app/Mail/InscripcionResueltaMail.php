<?php

namespace App\Mail;

use App\Models\Inscripcion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Avisa al participante que su inscripción fue aprobada o rechazada.
 */
class InscripcionResueltaMail extends Mailable
{
    use Queueable, SerializesModels, ConLogo;

    public $inscripcion;

    public function __construct(Inscripcion $inscripcion)
    {
        $this->inscripcion = $inscripcion;
    }

    public function build()
    {
        return $this->conLogo()
            ->subject($this->inscripcion->situacion === 'A' ? 'Inscripción aprobada' : 'Inscripción rechazada')
            ->markdown('emails.inscripcion-resuelta');
    }
}
