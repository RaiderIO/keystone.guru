<?php

return [

    'ie_not_supported'                => 'Internet Explorer를 사용하여 Keystone.guru를 검색 중인 것 같습니다. 불행히도 Internet Explorer는 지원되지 않는 브라우저입니다. 정말로 작동하지 않습니다. Google Chrome, Mozilla Firefox 또는 Microsoft Edge를 사용해 보십시오.',
    'header'                          => 'Keystone.guru',
    'tagline'                         => 'M+ 경로 쉽게 만들기',
    'tagline_description'             => '팀과 함께 온라인으로 협력하여 경로를 계획하거나 자신의 플레이 스타일과 실력 수준에 맞는 경로를 발견하세요. Keystone.guru는 M+ 경로를 관리하고 공유할 수 있는 유일한 장소입니다.',
    'discover_routes'                 => '경로 발견',
    'create_route'                    => '경로 생성',
    'discover_new_routes'             => '새로운 경로 발견',
    'discover_new_routes_description' => '다양한 카테고리의 던전별로 경로를 쉽게 찾아서 그룹에 완벽하게 맞는 경로를 찾으세요.
:archon_gg와의 통합을 통해 어떤 던전이 어떤 어픽스에 가장 적합한지 쉽게 확인할 수 있습니다.
여전히 필요에 맞는 경로를 찾을 수 없습니까? :routesearch 페이지를 통해 정확한 요구 사항에 맞는 경로를 찾을 수 있습니다.',
    'discover_new_routes_route_search'   => '경로 검색',
    'create_your_own_routes'             => '자신만의 경로 생성',
    'create_your_own_routes_description' => 'Mythic Dungeon Tools에서 경로를 가져오거나 :createANewRoute에서 새로 시작하세요. Keystone.guru는 자유로운 그리기, 경로 설정 및 아이콘/댓글 배치와 같은 다양한 도구를 제공하여 경로를 기억에 남게 합니다.
적의 힘을 비율 또는 원시 형태로 표시할 수 있습니다. 다양한 설정을 통해 자신의 취향에 맞게 경로 생성 경험을 맞춤 설정할 수 있습니다.',
    'get_organized'                                => '정리하기',
    'get_organized_description'                    => '프로필이나 팀을 통해 경로를 정리하십시오. Keystone.guru는 모든 경로를 정리하고 M+ 팀 구성원이 모두 액세스할 수 있도록 다양한 도구를 제공합니다. 다른 사람과 공유할 수 있도록 항상 경로를 Mythic Dungeon Tools 형식으로 내보낼 수 있습니다.',
    'custom_dungeon_mapping'                       => '사용자 정의 던전 매핑',
    'custom_dungeon_mapping_description'           => 'Keystone.guru는 외부 도구에 대한 의존 없이 자체 던전 매핑을 보유하고 있습니다. 어떤 적이 다른 적을 강화하고, 혈액을 떨어뜨리거나 파티를 폭발시키는지 확인하세요. 매핑은 오픈 소스이며 무료입니다. 항상.',
    'features'                                     => '기능',
    'feature_mdt_import_export'                    => 'MDT 가져오기/내보내기',
    'feature_mdt_import_export_description'        => '기존 경로를 쉽게 시작하고 기존 경로에 대한 MDT 문자열을 생성하여 모든 사람이 최신 정보를 받을 수 있도록 하십시오.',
    'feature_fluid_mapping_experience'             => '유연한 매핑 경험',
    'feature_fluid_mapping_experience_description' => 'Leaflet에 의해 구동되는 AI 향상 던전 지도는 최소한의 사용자 인터페이스로 5단계의 줌 수준을 제공하여 최고의 매핑 경험을 제공합니다.',
    'feature_mobile_friendly'                      => '모바일 친화적',
    'feature_mobile_friendly_description'          => '휴대폰이나 태블릿에서 어디서든 경로를 보고 수정할 수 있어 화장실 휴식 시간을 훨씬 더 흥미롭게 만듭니다.',
    'live_demo'                                    => '라이브 데모',
    'loading'                                      => '로딩 중...',
    'start_planning_today'                         => '오늘 계획을 시작하세요',
    'join_other_users'                             => '%d+명의 다른 사용자와 함께 M+ 경로를 온라인으로 계획하세요!',
    'sections'                                     => [
        'routes' => [
            'weeklyroute' => [
                'header'       => 'Raider.IO 주간 경로',
                'subheader'    => '<a href=":weekly_route_url">Raider.IO 주간 경로 <i class="fas fa-external-link-alt"></i></a>는 <a href=":heatmaps_url">신화+ 히트맵</a>과 기타 관찰/경험에 나타나는 풀 패턴에 따라 매주 업데이트됩니다. Raider.IO는 추측을 제거하고 입증된 경로를 제공합니다.',
                'pug_friendly' => '쉽게 참여 가능',
                'expert'       => '전문가',
                'title'        => '제목',
            ],
            'popular' => [
                'title' => '던전별 가장 인기 있는 커뮤니티 경로',
            ],
        ],
        'featured' => [
            'title'               => '특집',
            'revamped_search_alt' => '개선된 검색',
            'weekly_route_alt'    => 'Raider.IO 주간 경로',
            'patreon_alt'         => 'Patreon',
        ],
        'about' => [
            'title'               => '소개',
            'tagline'             => '쉬운 M+ 경로',
            'tagline_description' => 'Keystone.guru는 월드 오브 워크래프트 (WoW) 신화+ 경로 계획 도구로, 인기 있는 경로를 생성, 관리,
                            발견할 수 있습니다.
                            완전한 MDT 가져오기 및 내보내기 지원으로, 경로는 어디든지 갈 수 있습니다.
                            커뮤니티의 인기 경로를 탐색하고 Raider.IO가 제공하는 히트맵을 사용하여 플레이어가 각
                            던전을 실제로 어떻게 공략하는지 볼 수 있습니다.',
        ],
    ],

];
