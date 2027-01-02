<?php

return [

    'dungeonroute' => [
        'search' => [
            'gameversion' => [
                'dungeon' => [
                    'title'                   => 'Search routes for :dungeon',
                    'description'             => 'Search for routes by title, key level, affixes, enemy forces, rating and more. Select a dungeon to get started.',
                    'linkpreview_description' => 'Find a route for :dungeon that fits your group. Search by title, key level, affixes, enemy forces, rating and more.',
                ],
            ],
            'list' => [
                'title'       => 'Search routes',
                'header'      => 'Search routes',
                'description' => 'Search for routes by title, key level, affixes, enemy forces, rating and more. Select a dungeon to get started.',
            ],
        ],
    ],
    'explore' => [
        'gameversion' => [
            'list' => [
                'title'                   => 'Explore dungeons',
                'linkpreview_description' => 'Pick a dungeon to explore its map: every floor, where the enemies and bosses stand and how they are grouped, without creating a route.',
                'header'                  => 'Explore dungeons',
                'description'             => 'Exploring a dungeon allows you to see the layout of the dungeon and the enemies that are present. Ideal for simply viewing the dungeon without creating a route.',
                'heatmap_available'       => 'Heatmap available for dungeon',
            ],
            'embed' => [
                'title'                   => ':dungeon',
                'any'                     => 'Any',
                'select_floor'            => 'Select floor',
                'view_heatmap_fullscreen' => 'View fullscreen',
            ],
            'view' => [
                'title'                   => 'Explore :dungeon',
                'linkpreview_description' => 'Explore :dungeon on an interactive map: every floor, where each enemy and boss stands and which packs they form.',
            ],
        ],
    ],
    'heatmap' => [
        'gameversion' => [
            'list' => [
                'title'                   => 'Heatmaps',
                'linkpreview_description' => 'Pick a dungeon to see on its map which enemies players kill, where they die and where they cast certain spells, powered by Raider.IO.',
                'header'                  => 'Heatmaps',
                'raider_io'               => 'Raider.IO',
                'description'             => 'Powered by :raiderIO, heatmaps can show you invaluable information about which enemies are slain by players, where they are getting themselves killed or are casting certain spells. Filters for key level, item level, team composition and many more allow you to focus on the data that is relevant for your needs.',
                'heatmap_available'       => 'Heatmap available for dungeon',
            ],
            'embed' => [
                'title'                   => ':dungeon',
                'any'                     => 'Any',
                'select_floor'            => 'Select floor',
                'view_heatmap_fullscreen' => 'View fullscreen',
                'not_supported'           => ':dungeon does not support heatmaps.',
            ],
            'view' => [
                'title'                   => 'Heatmap of :dungeon',
                'linkpreview_description' => 'See on the map of :dungeon which enemies players kill, where they die and where they cast certain spells. Filter by key level, item level and more.',
            ],
        ],
    ],

];
