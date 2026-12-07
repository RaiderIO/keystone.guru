<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => 'Este não é um endereço IP ou intervalo CIDR válido.',
        'range_too_broad' => 'Este intervalo é muito amplo - o intervalo mais amplo permitido é /:min.',
        'self_lockout'    => 'Você não pode banir um intervalo que inclua seu próprio endereço IP.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => 'Mantenha os marcadores de posição do texto em inglês exatamente como estão: :placeholders.',
        'tags'         => 'Mantenha as tags HTML do texto em inglês exatamente como estão e não adicione nenhuma.',
        'plural_forms' => 'Mantenha o mesmo número de formas separadas por | que o texto em inglês.',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => 'Npc(s) :npcs diedAt deve ser antes de engagedAt!',
    ],
    'dungeon_route_level_rule' => [
        'message' => 'Você deve selecionar um intervalo de nível de chave.',
    ],
    'faction_selection_required_rule' => [
        'message' => 'Você precisa selecionar uma facção para esta masmorra.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'A string JSON deve ter pelo menos :min_count elementos.',
        'message_max' => 'A string JSON deve ter no máximo :max_count elementos.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => 'Esse tipo de ícone de mapa não está disponível para seu nível de acesso.',
    ],
    'user_slug_available_rule' => [
        'taken' => 'Este nome de usuário já está em uso.',
    ],
    'relative_url_rule' => [
        'not_relative' => 'O link deve ser um caminho deste site, começando com uma única barra.',
    ],
    'vanity_key_rule' => [
        'invalid'  => 'Uma URL personalizada só pode conter letras minúsculas, números e hífens.',
        'length'   => 'Uma URL personalizada deve ter entre :min e :max caracteres.',
        'reserved' => 'Essa URL personalizada está reservada.',
        'taken'    => 'Essa URL personalizada já está em uso.',
    ],
];
