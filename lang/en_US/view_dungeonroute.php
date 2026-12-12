<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Raider.IO weekly routes',
                'community_routes' => 'Community routes',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => 'PUG-friendly',
                        'description' => 'Forgiving pulls for groups of strangers',
                    ],
                    'expert' => [
                        'label'       => 'Expert',
                        'description' => 'Optimized for coordinated groups',
                    ],
                    'title' => [
                        'label'       => 'Title',
                        'description' => 'The route the top 0.5% use to push rating',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => 'Routes',
            'title_named'            => ':name routes',
            'popular'                => 'Popular routes',
            'newly_published_routes' => 'Newly published routes',
        ],
        'panel' => [
            'show_more' => 'Show more',
        ],
    ],
    'livesession' => [
        'title' => 'Live session - :title',
        'view'  => [
            'any' => 'Any',
        ],
    ],
    'edit' => [
        'title'                                   => 'Edit %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => 'Edit M+ route for dungeon %s by %s',
        'linkpreview_default_description_sandbox' => 'Edit M+ route for dungeon %s',
    ],
    'embed' => [
        'title'            => 'Embed :routeTitle',
        'any'              => 'Any',
        'select_floor'     => 'Select floor',
        'affixes_title'    => 'Affixes',
        'affixes_selected' => '{0} affixes selected',
        'view_route'       => 'View route',
        'present_route'    => 'Present route',
        'copy_mdt_string'  => 'Copy MDT',
    ],
    'limitreached' => [
        'title'                     => 'Limit reached',
        'header'                    => 'Limit reached',
        'limit_reached_description' => 'You have reached the maximum amount of routes you may create (%s). Please consider becoming a Patron to continue making more routes, or delete some of your existing routes. Thank you for using the site!',
        'become_a_patreon'          => 'Become a %s Patron!',
    ],
    'new' => [
        'title' => 'New route',
    ],
    'newtemporary' => [
        'title'  => 'New temporary route',
        'header' => 'New temporary route',
    ],
    'compare' => [
        'title'                   => 'Compare routes - :dungeon',
        'linkpreview_description' => 'Compare :count M+ routes for :dungeon on one map.',
    ],
    'compareinvalid' => [
        'title'   => 'These routes cannot be compared',
        'explain' => 'The link names routes that cannot be shown together on one map:',
    ],
    'compareembed' => [
        'header_title' => ':count routes - :dungeon',
        'select_floor' => 'Select floor',
        'view_compare' => 'Compare',
    ],
    'view' => [
        'any'                                     => 'Any',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => 'M+ route for dungeon %s by %s.',
        'linkpreview_default_description_sandbox' => 'Temporary M+ route for dungeon %s.',
        'linkpreview_default_description_explore' => 'Explore %s.',
        'linkpreview_default_description_heatmap' => 'View a heatmap of %s to see which choices the community is making.',
    ],

];
