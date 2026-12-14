<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Raider.IO 每周路线',
                'community_routes' => '社区路线',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => 'PUG 友好',
                        'description' => '为陌生人组成的队伍提供宽容的拉怪安排',
                    ],
                    'expert' => [
                        'label'       => '专家',
                        'description' => '为配合默契的队伍优化',
                    ],
                    'title' => [
                        'label'       => '头衔',
                        'description' => '前 0.5% 的玩家用于冲刺评分的路线',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => '路线',
            'title_named'            => '',
            'popular'                => '热门路线',
            'newly_published_routes' => '新发布的路线',
        ],
        'panel' => [
            'show_more' => '显示更多',
        ],
    ],
    'livesession' => [
        'title' => '实时会话 - :title',
        'view'  => [
            'any' => '任何',
        ],
    ],
    'edit' => [
        'title'                                   => '编辑 %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => '编辑地下城%s的M+路线，由%s提供',
        'linkpreview_default_description_sandbox' => '编辑地下城%s的M+路线',
    ],
    'embed' => [
        'title'            => '嵌入 :routeTitle',
        'any'              => '任何',
        'select_floor'     => '选择楼层',
        'affixes_title'    => '词缀',
        'affixes_selected' => '已选择 {0} 个词缀',
        'view_route'       => '查看路线',
        'present_route'    => '当前路线',
        'copy_mdt_string'  => '复制 MDT',
    ],
    'limitreached' => [
        'title'                     => '已达上限',
        'header'                    => '已达上限',
        'limit_reached_description' => '您已达到可以创建的路线的最大数量（%s）。请考虑成为Patron以继续创建更多路线，或删除一些现有路线。感谢您使用本网站！',
        'become_a_patreon'          => '成为%s的Patron！',
    ],
    'new' => [
        'title' => '新路线',
    ],
    'newtemporary' => [
        'title'  => '新建临时路线',
        'header' => '新临时路线',
    ],
    'compare' => [
        'title'                   => '',
        'linkpreview_description' => '',
    ],
    'compareinvalid' => [
        'title'   => '',
        'explain' => '',
    ],
    'compareembed' => [
        'header_title' => '',
        'select_floor' => '',
        'view_compare' => '',
    ],
    'view' => [
        'any'                                     => '任何',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => '地下城%s的M+路线，由%s提供。',
        'linkpreview_default_description_sandbox' => '地下城%s的临时M+路线。',
        'linkpreview_default_description_explore' => '探索%s。',
        'linkpreview_default_description_heatmap' => '查看%s的热力图，了解社区正在做出哪些选择。',
    ],

];
