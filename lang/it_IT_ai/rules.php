<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => 'Questo non è un indirizzo IP o un intervallo CIDR valido.',
        'range_too_broad' => 'Questo intervallo è troppo ampio - l\'intervallo più ampio consentito è /:min.',
        'self_lockout'    => 'Non puoi bannare un intervallo che include il tuo indirizzo IP.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => 'Mantieni i segnaposto del testo inglese esattamente come sono: :placeholders.',
        'tags'         => 'Mantieni i tag HTML del testo inglese esattamente come sono, senza aggiungerne altri.',
        'plural_forms' => 'Mantieni lo stesso numero di forme separate da | del testo inglese.',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => 'Npc(s) :npcs diedAt deve essere prima di engagedAt!',
    ],
    'dungeon_route_level_rule' => [
        'message' => 'Devi selezionare un intervallo di livelli chiave.',
    ],
    'faction_selection_required_rule' => [
        'message' => 'Devi selezionare una fazione per questo dungeon.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'La stringa Json deve avere almeno :min_count elementi.',
        'message_max' => 'La stringa Json deve avere al massimo :max_count elementi.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => 'Quel tipo di icona mappa non è disponibile per il tuo livello di accesso.',
    ],
    'user_slug_available_rule' => [
        'taken' => 'Questo nome utente è già in uso.',
    ],
    'relative_url_rule' => [
        'not_relative' => 'Il link deve essere un indirizzo di questo sito che inizia con una singola barra.',
    ],
    'vanity_key_rule' => [
        'invalid'  => 'Un URL personalizzato può contenere solo lettere minuscole, numeri e trattini.',
        'length'   => 'Un URL personalizzato deve essere lungo tra :min e :max caratteri.',
        'reserved' => 'Questo URL personalizzato è riservato.',
        'taken'    => 'Questo URL personalizzato è già in uso.',
    ],
];
