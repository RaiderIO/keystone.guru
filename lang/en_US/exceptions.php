<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids not found for :model',
        'api_route_not_found'   => 'API route not found',
        'internal_server_error' => 'Internal server error',
        'unauthenticated'       => 'Unauthenticated',
        'missing_scope'         => 'Your access token is missing a required scope: :scopes',
        'forbidden'             => 'Forbidden',
        'too_many_requests'     => 'Too many requests',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'This MDT string looks cut off - only part of it was pasted. Copy the whole string from MDT again and paste it.',
        'mdt_string_pasted_twice' => 'This MDT string looks like it was pasted twice. Clear the box and paste the string from MDT once.',
    ],

];
