<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => 'Dies ist keine gültige IP-Adresse oder CIDR-Range.',
        'range_too_broad' => 'Diese Range ist zu weit gefasst - die größte erlaubte Range ist /:min.',
        'self_lockout'    => 'Du kannst keine Range sperren, die deine eigene IP-Adresse enthält.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => 'Übernimm die Platzhalter des englischen Textes genau so, wie sie sind: :placeholders.',
        'tags'         => 'Übernimm die HTML-Tags des englischen Textes genau so, wie sie sind, und füge keine hinzu.',
        'plural_forms' => 'Behalte dieselbe Anzahl an durch | getrennten Formen wie im englischen Text bei.',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => 'Npc(s) :npcs diedAt muss vor engagedAt sein!',
    ],
    'dungeon_route_level_rule' => [
        'message' => 'Du musst einen Schlüsselstufenbereich auswählen.',
    ],
    'faction_selection_required_rule' => [
        'message' => 'Du musst eine Fraktion für diesen Dungeon auswählen.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'Json-String muss mindestens :min_count Elemente enthalten.',
        'message_max' => 'Json-String darf höchstens :max_count Elemente enthalten.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => 'Dieser Kartensymboltyp ist für dein Zugriffslevel nicht verfügbar.',
    ],
    'user_slug_available_rule' => [
        'taken' => 'Dieser Benutzername ist bereits vergeben.',
    ],
    'relative_url_rule' => [
        'not_relative' => 'Der Link muss ein Pfad auf dieser Website sein, der mit einem einzelnen Schrägstrich beginnt.',
    ],
    'vanity_key_rule' => [
        'invalid'  => 'Eine eigene URL darf nur Kleinbuchstaben, Zahlen und Bindestriche enthalten.',
        'length'   => 'Eine eigene URL muss zwischen :min und :max Zeichen lang sein.',
        'reserved' => 'Diese eigene URL ist reserviert.',
        'taken'    => 'Diese eigene URL ist bereits vergeben.',
    ],
];
