<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => 'This is not a valid IP address or CIDR range.',
        'range_too_broad' => 'This range is too broad - the widest allowed range is /:min.',
        'self_lockout'    => 'You cannot ban a range that includes your own IP address.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => 'Keep the placeholders of the English text exactly as they are: :placeholders.',
        'tags'         => 'Keep the HTML tags of the English text exactly as they are, and add none.',
        'plural_forms' => 'Keep the same number of | separated forms as the English text.',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => 'Npc(s) :npcs diedAt must be before engagedAt!',
    ],
    'dungeon_route_level_rule' => [
        'message' => 'You must select a key level range.',
    ],
    'faction_selection_required_rule' => [
        'message' => 'You need to select a faction for this dungeon.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'Json string must have at least :min_count elements.',
        'message_max' => 'Json string must have at most :max_count elements.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => 'That map icon type is not available for your access level.',
    ],
    'user_slug_available_rule' => [
        'taken' => 'This username is taken.',
    ],
    'relative_url_rule' => [
        'not_relative' => 'The link must be a path on this site, starting with a single slash.',
    ],
    'valid_utf8_rule' => [
        'invalid' => 'This text contains characters that cannot be read. Type it again or paste it from another source.',
    ],
    'vertices_json_rule' => [
        'message' => 'Every point must have a numeric latitude and longitude.',
    ],
    'vanity_key_rule' => [
        'invalid'  => 'A custom URL may only contain lowercase letters, numbers and dashes.',
        'length'   => 'A custom URL must be between :min and :max characters long.',
        'reserved' => 'That custom URL is reserved.',
        'taken'    => 'That custom URL is already taken.',
    ],
];
