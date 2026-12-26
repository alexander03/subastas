<?php

namespace App\Mail;

use App\Models\Contacto;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ContactoRecibidoMail extends Mailable
{
    use Queueable, SerializesModels, ConLogo;

    public $contacto;

    public function __construct(Contacto $contacto)
    {
        $this->contacto = $contacto;
    }

    public function build()
    {
        return $this->conLogo()
            ->subject('Nuevo mensaje de contacto')
            ->markdown('emails.contacto-recibido');
    }
}
