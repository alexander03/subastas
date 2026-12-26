@component('mail::message')
# Nuevo mensaje de contacto.

@component('mail::datos', ['filas' => [
'Nombre' => $contacto->nombres . ' ' . $contacto->apellidos,
'Documento' => $contacto->tipodocumento . ' ' . $contacto->numero,
'Correo' => $contacto->correo,
'Teléfono' => $contacto->telefono,
'Mensaje' => $contacto->mensaje,
]])
@endcomponent
@endcomponent
