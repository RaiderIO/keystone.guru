<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids no encontrado para :model',
        'api_route_not_found'   => 'Ruta API no encontrada',
        'internal_server_error' => 'Error interno del servidor',
        'unauthenticated'       => 'No autenticado',
        'missing_scope'         => 'A tu token de acceso le falta un permiso obligatorio: :scopes',
        'forbidden'             => 'Prohibido',
        'too_many_requests'     => 'Demasiadas solicitudes',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'Parece que esta cadena MDT está cortada: solo se ha pegado una parte. Vuelve a copiar la cadena completa desde MDT y pégala.',
        'mdt_string_pasted_twice' => 'Parece que esta cadena MDT se ha pegado dos veces. Vacía el cuadro y pega la cadena de MDT una sola vez.',
    ],

];
