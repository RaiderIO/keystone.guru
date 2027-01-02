<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'linkpreview_description' => 'The most popular routes for :dungeon, made by players and ranked by popularity. Open one to see every pull on the map of the dungeon.',
                'weekly_routes'           => 'Raider.IO weekly routes',
                'community_routes'        => 'Community routes',
                'archetypes'              => [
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
            'title'                   => 'Routes',
            'title_named'             => ':name routes',
            'linkpreview_description' => 'The most popular :name routes for every dungeon, and the newest ones that players published. Open a route to see its pulls on the map.',
            'popular'                 => 'Popular routes',
            'newly_published_routes'  => 'Newly published routes',
        ],
        'category' => [
            'linkpreview_title_popular'       => 'Popular :name routes',
            'linkpreview_title_new'           => 'New :name routes',
            'linkpreview_description_popular' => 'The most popular :name routes, of all dungeons together. Open a route to see its pulls on an interactive map of the dungeon.',
            'linkpreview_description_new'     => 'The newest :name routes that players published, of all dungeons together. Open a route to see its pulls on an interactive map of the dungeon.',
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
        'title' => 'Edit %s',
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
        'title'                   => 'New route',
        'linkpreview_description' => 'Create a route for any dungeon: from scratch, as a temporary route without an account, or by importing one from Mythic Dungeon Tools.',
    ],
    'newtemporary' => [
        'title'                   => 'New temporary route',
        'linkpreview_description' => 'Create a route without an account: pick a dungeon and plan your pulls on its map. It is deleted after :hours hours unless you claim it.',
        'header'                  => 'New temporary route',
    ],
    'compare' => [
        'title'                   => 'Compare routes - :dungeon',
        'linkpreview_description' => 'Compare :count routes for :dungeon on one map. Switch each route on or off and see which enemies only some of them pull.',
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
        'any' => 'Any',
    ],
    'sections' => [
        'linkpreview' => [
            'route'           => 'Route for :dungeon by :author.',
            'temporary_route' => 'Temporary route for :dungeon.',
            'details'         => 'See which enemies are in each pull, and in what order to pull them, on an interactive map of the dungeon.',
        ],
    ],

];
