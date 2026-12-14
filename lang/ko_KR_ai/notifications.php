<?php

return [
    'admin_custom' => [
        'title'      => 'Keystone.guru 팀의 메시지',
        'preference' => 'Keystone.guru 팀의 공지',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version 출시',
        'body'       => 'Keystone.guru의 새로운 주요 버전이 출시되었습니다. 무엇이 바뀌었는지 릴리스 노트에서 확인하세요.',
        'preference' => 'Keystone.guru 주요 릴리스',
    ],
    'favorite_route_changed' => [
        'title'      => '즐겨찾기한 경로가 업데이트되었습니다',
        'body'       => ':title 경로를 작성자가 변경했습니다.',
        'preference' => '즐겨찾기한 경로의 변경 사항',
    ],
    'favorite_route_unavailable' => [
        'title'            => '즐겨찾기한 경로를 더 이상 이용할 수 없습니다',
        'body'             => ':title 경로가 삭제되었습니다.',
        'body_unpublished' => ':title 경로가 더 이상 공유되지 않습니다.',
        'preference'       => '즐겨찾기한 경로의 삭제 또는 발행 취소',
    ],
    'creator_route_changed' => [
        'title'      => '팔로우하는 제작자가 경로를 업데이트했습니다',
        'body'       => ':name 님이 경로를 게시하거나 업데이트했습니다.|:name 님이 경로 :count개를 게시하거나 업데이트했습니다.',
        'preference' => '팔로우하는 제작자가 게시하거나 업데이트한 경로',
    ],
    'mapping_version_upgradable' => [
        'title'               => '매핑 업데이트가 있습니다',
        'body'                => '{0} 모든 :dungeon 경로가 최신 매핑을 사용하고 있습니다.|{1} :dungeon 경로 :count개를 최신 매핑으로 업그레이드할 수 있습니다.|[2,*] :dungeon 경로 :count개를 최신 매핑으로 업그레이드할 수 있습니다.',
        'body_without_reader' => ':dungeon의 매핑이 업데이트되었습니다. 이전 매핑을 사용하는 경로는 업그레이드할 수 있습니다.',
        'preference'          => '경로가 있는 던전의 매핑 업데이트',
    ],
];
