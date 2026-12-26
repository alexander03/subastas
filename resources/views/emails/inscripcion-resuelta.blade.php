@component('mail::message')
# Su inscripción fue {{ $inscripcion->situacion === 'A' ? 'aprobada' : 'rechazada' }}.

<p class="lead">Hola {{ optional($inscripcion->usuario)->nombres }}.</p>

@component('mail::datos', ['filas' => [
'Proceso' => optional(optional($inscripcion->bien)->proceso)->nombre,
'Bien' => optional(optional($inscripcion->bien)->producto)->nombre,
'Estado' => $inscripcion->situacion === 'A' ? 'Aprobada' : 'Rechazada',
'Comentario' => $inscripcion->comentario ?: '-',
]])
@endcomponent

@component('mail::button', ['url' => config('app.front_url')])
Ir a Subasta Perú
@endcomponent
@endcomponent
