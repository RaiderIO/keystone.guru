<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids non trovato per :model',
        'api_route_not_found'   => 'Percorso API non trovato',
        'internal_server_error' => 'Errore interno del server',
        'unauthenticated'       => 'Non autenticato',
        'missing_scope'         => 'Al tuo token di accesso manca un permesso richiesto: :scopes',
        'forbidden'             => 'Vietato',
        'too_many_requests'     => 'Troppe richieste',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'Questa stringa MDT sembra troncata: ne è stata incollata solo una parte. Copia di nuovo l\'intera stringa da MDT e incollala.',
        'mdt_string_pasted_twice' => 'Questa stringa MDT sembra essere stata incollata due volte. Svuota il campo e incolla la stringa da MDT una sola volta.',
    ],

];
