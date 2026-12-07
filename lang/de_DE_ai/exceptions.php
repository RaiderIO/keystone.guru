<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids nicht gefunden für :model',
        'api_route_not_found'   => 'API-Route nicht gefunden',
        'internal_server_error' => 'Interner Serverfehler',
        'unauthenticated'       => 'Nicht authentifiziert',
        'missing_scope'         => 'Deinem Zugriffstoken fehlt eine erforderliche Berechtigung: :scopes',
        'forbidden'             => 'Verboten',
        'too_many_requests'     => 'Zu viele Anfragen',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'Dieser MDT-String scheint abgeschnitten zu sein – nur ein Teil davon wurde eingefügt. Kopiere den ganzen String erneut aus MDT und füge ihn ein.',
        'mdt_string_pasted_twice' => 'Dieser MDT-String scheint zweimal eingefügt worden zu sein. Leere das Feld und füge den String aus MDT einmal ein.',
    ],

];
