<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => 'Esta no es una dirección IP o rango CIDR válido.',
        'range_too_broad' => 'Este rango es demasiado amplio; el rango más amplio permitido es /:min.',
        'self_lockout'    => 'No puedes bloquear un rango que incluya tu propia dirección IP.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => '',
        'tags'         => '',
        'plural_forms' => '',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => '¡Npc(s) :npcs diedAt debe estar antes de engagedAt!',
    ],
    'dungeon_route_level_rule' => [
        'message' => 'Debes seleccionar un rango de nivel de llave.',
    ],
    'faction_selection_required_rule' => [
        'message' => 'Necesitas seleccionar una facción para este calabozo.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'La cadena JSON debe tener al menos :min_count elementos.',
        'message_max' => 'La cadena JSON debe tener como máximo :max_count elementos.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => 'Ese tipo de ícono de mapa no está disponible para tu nivel de acceso.',
    ],
    'user_slug_available_rule' => [
        'taken' => 'Este nombre de usuario ya está en uso.',
    ],
    'relative_url_rule' => [
        'not_relative' => 'El enlace debe ser una dirección de este sitio que empiece con una sola diagonal.',
    ],
    'vanity_key_rule' => [
        'invalid'  => '',
        'length'   => '',
        'reserved' => '',
        'taken'    => '',
    ],
];
