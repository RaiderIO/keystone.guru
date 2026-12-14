<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Itinéraires hebdomadaires Raider.IO',
                'community_routes' => 'Itinéraires de la communauté',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => 'Adapté aux PUG',
                        'description' => 'Pulls laissant une bonne marge d\'erreur aux groupes de joueurs qui ne se connaissent pas',
                    ],
                    'expert' => [
                        'label'       => 'Expert',
                        'description' => 'Optimisée pour des groupes coordonnés',
                    ],
                    'title' => [
                        'label'       => 'Titre',
                        'description' => 'L\'itinéraire utilisé par les 0,5 % les mieux classés pour faire progresser leur cote',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => 'Itinéraires',
            'title_named'            => 'Itinéraires de :name',
            'popular'                => 'Itinéraires populaires',
            'newly_published_routes' => 'Itinéraires nouvellement publiés',
        ],
        'panel' => [
            'show_more' => 'Afficher plus',
        ],
    ],
    'livesession' => [
        'title' => 'Session en direct - :title',
        'view'  => [
            'any' => 'N\'importe lequel',
        ],
    ],
    'edit' => [
        'title'                                   => 'Modifier %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => 'Modifier la route M+ pour le donjon %s par %s',
        'linkpreview_default_description_sandbox' => 'Modifier la route M+ pour le donjon %s',
    ],
    'embed' => [
        'title'            => 'Intégrer :routeTitle',
        'any'              => 'N\'importe lequel',
        'select_floor'     => 'Sélectionner l\'étage',
        'affixes_title'    => 'Affixes',
        'affixes_selected' => '{0} affixes sélectionnés',
        'view_route'       => 'Voir la route',
        'present_route'    => 'Présenter la route',
        'copy_mdt_string'  => 'Copier la chaîne MDT',
    ],
    'limitreached' => [
        'title'                     => 'Limite atteinte',
        'header'                    => 'Limite atteinte',
        'limit_reached_description' => 'Vous avez atteint le nombre maximum de routes que vous pouvez créer (%s). Veuillez envisager de devenir un Patron pour continuer à créer plus de routes, ou supprimez certaines de vos routes existantes. Merci d\'utiliser le site !',
        'become_a_patreon'          => 'Devenez un Patron %s !',
    ],
    'new' => [
        'title' => 'Nouvelle route',
    ],
    'newtemporary' => [
        'title'  => 'Nouvelle route temporaire',
        'header' => 'Nouvelle route temporaire',
    ],
    'compare' => [
        'title'                   => 'Comparer des itinéraires - :dungeon',
        'linkpreview_description' => 'Comparez :count itinéraires M+ pour :dungeon sur une seule carte.',
    ],
    'compareinvalid' => [
        'title'   => 'Ces itinéraires ne peuvent pas être comparés',
        'explain' => 'Le lien désigne des itinéraires qui ne peuvent pas être affichés ensemble sur une même carte :',
    ],
    'compareembed' => [
        'header_title' => ':count itinéraires - :dungeon',
        'select_floor' => 'Sélectionner l\'étage',
        'view_compare' => 'Comparer',
    ],
    'view' => [
        'any'                                     => 'N\'importe lequel',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => 'Route M+ pour le donjon %s par %s.',
        'linkpreview_default_description_sandbox' => 'Route M+ temporaire pour le donjon %s.',
        'linkpreview_default_description_explore' => 'Explorer %s.',
        'linkpreview_default_description_heatmap' => 'Consultez une carte thermique de %s pour voir les choix que fait la communauté.',
    ],

];
