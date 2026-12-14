<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => '',
                'community_routes' => '',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => '',
                        'description' => '',
                    ],
                    'expert' => [
                        'label'       => '',
                        'description' => '',
                    ],
                    'title' => [
                        'label'       => '',
                        'description' => '',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => '路線',
            'title_named'            => '',
            'popular'                => '熱門路線',
            'newly_published_routes' => '新發布的路線',
        ],
        'panel' => [
            'show_more' => '顯示更多',
        ],
    ],
    'livesession' => [
        'title' => '即時會議 - :title',
        'view'  => [
            'any' => '任何',
        ],
    ],
    'edit' => [
        'title'                                   => '編輯 %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => '編輯地城 %s 的 M+ 路線，由 %s 提供',
        'linkpreview_default_description_sandbox' => '編輯地城 %s 的 M+ 路線',
    ],
    'embed' => [
        'title'            => '嵌入 :routeTitle',
        'any'              => '任何',
        'select_floor'     => '選擇樓層',
        'affixes_title'    => '詞綴',
        'affixes_selected' => '已選擇 {0} 個詞綴',
        'view_route'       => '查看路線',
        'present_route'    => '當前路線',
        'copy_mdt_string'  => '複製 MDT',
    ],
    'limitreached' => [
        'title'                     => '達到限制',
        'header'                    => '達到限制',
        'limit_reached_description' => '您已達到可以創建的最大路線數量（%s）。請考慮成為贊助者以繼續創建更多路線，或刪除您現有的一些路線。感謝您使用本網站！',
        'become_a_patreon'          => '成為 %s 的贊助者！',
    ],
    'new' => [
        'title' => '新路線',
    ],
    'newtemporary' => [
        'title'  => '創建臨時路線',
        'header' => '新臨時路線',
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
        'linkpreview_default_description'         => '地城 %s 的 M+ 路線，由 %s 提供。',
        'linkpreview_default_description_sandbox' => '地城 %s 的臨時 M+ 路線。',
        'linkpreview_default_description_explore' => '探索 %s。',
        'linkpreview_default_description_heatmap' => '',
    ],

];
