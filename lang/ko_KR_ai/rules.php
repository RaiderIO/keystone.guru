<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => '유효한 IP 주소 또는 CIDR 범위가 아닙니다.',
        'range_too_broad' => '이 범위가 너무 넓습니다. 허용되는 최대 범위는 /:min입니다.',
        'self_lockout'    => '자신의 IP 주소가 포함된 범위는 차단할 수 없습니다.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => '영어 텍스트의 플레이스홀더를 그대로 유지하세요: :placeholders.',
        'tags'         => '영어 텍스트의 HTML 태그를 그대로 유지하고, 새로 추가하지 마세요.',
        'plural_forms' => '| 로 구분된 형식의 수를 영어 텍스트와 동일하게 유지하세요.',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => 'Npc(s) :npcs diedAt는 engagedAt보다 이전이어야 합니다!',
    ],
    'dungeon_route_level_rule' => [
        'message' => '키 레벨 범위를 선택해야 합니다.',
    ],
    'faction_selection_required_rule' => [
        'message' => '이 던전에 대한 진영을 선택해야 합니다.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'JSON 문자열은 최소 :min_count개의 요소를 포함해야 합니다.',
        'message_max' => 'JSON 문자열은 최대 :max_count개의 요소를 포함할 수 있습니다.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => '해당 지도 아이콘 유형은 사용자의 접근 수준에서 사용할 수 없습니다.',
    ],
    'user_slug_available_rule' => [
        'taken' => '이미 사용 중인 사용자 이름입니다.',
    ],
    'relative_url_rule' => [
        'not_relative' => '링크는 슬래시 하나로 시작하는 이 사이트의 주소여야 합니다.',
    ],
    'vanity_key_rule' => [
        'invalid'  => '사용자 지정 URL에는 영문 소문자, 숫자, 대시만 사용할 수 있습니다.',
        'length'   => '사용자 지정 URL은 :min~:max자여야 합니다.',
        'reserved' => '해당 사용자 지정 URL은 예약되어 있습니다.',
        'taken'    => '해당 사용자 지정 URL은 이미 사용 중입니다.',
    ],
];
