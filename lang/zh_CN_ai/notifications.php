<?php

return [
    'admin_custom' => [
        'title'      => '来自 Keystone.guru 团队的消息',
        'preference' => '来自 Keystone.guru 团队的公告',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version 已发布',
        'body'       => 'Keystone.guru 的一个新的主要版本已经发布。请查看发行说明，了解有哪些更改。',
        'preference' => 'Keystone.guru 主要版本发布',
    ],
    'favorite_route_changed' => [
        'title'      => '您收藏的路线已更新',
        'body'       => ':title 已被其作者修改。',
        'preference' => '您收藏的路线的更改',
    ],
    'favorite_route_unavailable' => [
        'title'            => '您收藏的一条路线已不可用',
        'body'             => ':title 已被删除。',
        'body_unpublished' => ':title 已不再与您共享。',
        'preference'       => '您收藏的路线被删除或取消发布',
    ],
    'creator_route_changed' => [
        'title'      => '您关注的创作者更新了路线',
        'body'       => ':name 发布或更新了路线。|:name 发布或更新了 :count 条路线。',
        'preference' => '您关注的创作者发布或更新的路线',
    ],
    'mapping_version_upgradable' => [
        'title'               => '有可用的映射更新',
        'body'                => '{0} 您所有的 :dungeon 路线都已使用最新映射。|{1} 您有 :count 条 :dungeon 路线可以升级到最新映射。|[2,*] 您有 :count 条 :dungeon 路线可以升级到最新映射。',
        'body_without_reader' => ':dungeon 的映射已更新；使用其旧映射的路线可以升级。',
        'preference'          => '您有路线的地下城的映射更新',
    ],
];
