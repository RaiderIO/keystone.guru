<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids no encontrado para :model',
        'api_route_not_found'   => 'Ruta de API no encontrada',
        'internal_server_error' => 'Error interno del servidor',
        'unauthenticated'       => 'No autenticado',
        'missing_scope'         => 'A tu token de acceso le falta un permiso requerido: :scopes',
        'forbidden'             => 'Prohibido',
        'too_many_requests'     => 'Demasiadas solicitudes',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'Parece que esta cadena MDT está incompleta: solo se pegó una parte. Copia de nuevo la cadena completa desde MDT y pégala.',
        'mdt_string_pasted_twice' => 'Parece que esta cadena MDT se pegó dos veces. Borra el contenido del cuadro y pega la cadena de MDT una sola vez.',
    ],

];
