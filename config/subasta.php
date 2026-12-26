<?php

return [
    // Incremento mínimo entre pujas. Con 0 basta superar la mayor.
    'incremento_minimo' => (float) env('SUBASTA_INCREMENTO_MINIMO', 0),

    // La subasta solo se puede iniciar dentro de las fechas de su etapa (tipo 3).
    'respetar_fechas_etapa' => (bool) env('SUBASTA_RESPETAR_FECHAS', true),

    // Electrónica sin pujas y sin etapa de subasta: minutos hasta declararla desierta.
    'minutos_sin_pujas' => (int) env('SUBASTA_MINUTOS_SIN_PUJAS', 10),

    // Correo que recibe los mensajes del formulario de contacto. Vacío: no se envía.
    'correo_contacto' => env('CONTACT_MAIL_TO'),
];
