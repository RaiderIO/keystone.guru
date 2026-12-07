<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids non trouvé pour :model',
        'api_route_not_found'   => 'Route API non trouvée',
        'internal_server_error' => 'Erreur interne du serveur',
        'unauthenticated'       => 'Non authentifié',
        'missing_scope'         => 'Il manque une autorisation requise à votre jeton d\'accès : :scopes',
        'forbidden'             => 'Interdit',
        'too_many_requests'     => 'Trop de requêtes',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'Cette chaîne MDT semble tronquée : seule une partie a été collée. Copiez à nouveau la chaîne entière depuis MDT et collez-la.',
        'mdt_string_pasted_twice' => 'Cette chaîne MDT semble avoir été collée deux fois. Videz le champ et collez la chaîne depuis MDT une seule fois.',
    ],

];
