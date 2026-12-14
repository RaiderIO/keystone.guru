<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Raider.IO 주간 경로',
                'community_routes' => '커뮤니티 경로',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => '쉽게 참여 가능',
                        'description' => '낯선 사람들로 이루어진 그룹에게 관대한 풀입니다.',
                    ],
                    'expert' => [
                        'label'       => '전문가',
                        'description' => '손발이 맞는 그룹에 최적화되어 있습니다.',
                    ],
                    'title' => [
                        'label'       => '타이틀',
                        'description' => '레이팅을 올리기 위해 상위 0.5%가 사용하는 경로입니다.',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => '경로',
            'title_named'            => ':name 경로',
            'popular'                => '인기 있는 경로',
            'newly_published_routes' => '새로 게시된 경로',
        ],
        'panel' => [
            'show_more' => '더 보기',
        ],
    ],
    'livesession' => [
        'title' => '실시간 세션 - :title',
        'view'  => [
            'any' => '아무것이나',
        ],
    ],
    'edit' => [
        'title'                                   => '%s 편집',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => '던전 %s의 M+ 경로를 %s가 편집',
        'linkpreview_default_description_sandbox' => '던전 %s의 M+ 경로 편집',
    ],
    'embed' => [
        'title'            => ':routeTitle 포함',
        'any'              => '아무것이나',
        'select_floor'     => '층 선택',
        'affixes_title'    => '어픽스',
        'affixes_selected' => '{0}개의 어픽스 선택됨',
        'view_route'       => '경로 보기',
        'present_route'    => '경로 표시',
        'copy_mdt_string'  => 'MDT 문자열 복사',
    ],
    'limitreached' => [
        'title'                     => '제한 도달',
        'header'                    => '제한 도달',
        'limit_reached_description' => '생성할 수 있는 최대 경로 수에 도달했습니다 (%s). 더 많은 경로를 생성하려면 후원자가 되거나 기존 경로 중 일부를 삭제해 주세요. 사이트를 이용해 주셔서 감사합니다!',
        'become_a_patreon'          => '%s 후원자가 되세요!',
    ],
    'new' => [
        'title' => '새 경로',
    ],
    'newtemporary' => [
        'title'  => '새 임시 경로',
        'header' => '새 임시 경로',
    ],
    'compare' => [
        'title'                   => '경로 비교 - :dungeon',
        'linkpreview_description' => ':dungeon의 M+ 경로 :count개를 한 지도에서 비교합니다.',
    ],
    'compareinvalid' => [
        'title'   => '이 경로들은 비교할 수 없습니다',
        'explain' => '링크에 한 지도에 함께 표시할 수 없는 경로가 포함되어 있습니다:',
    ],
    'compareembed' => [
        'header_title' => '경로 :count개 - :dungeon',
        'select_floor' => '층 선택',
        'view_compare' => '비교',
    ],
    'view' => [
        'any'                                     => '아무것이나',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => '던전 %s의 M+ 경로입니다. %s 작성.',
        'linkpreview_default_description_sandbox' => '던전 %s의 임시 M+ 경로.',
        'linkpreview_default_description_explore' => '%s 탐색.',
        'linkpreview_default_description_heatmap' => '%s의 히트맵을 확인하여 커뮤니티가 어떤 선택을 하는지 알아보세요.',
    ],

];
