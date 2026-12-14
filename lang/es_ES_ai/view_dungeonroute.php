<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Rutas semanales de Raider.IO',
                'community_routes' => 'Rutas de la comunidad',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => 'Apta para grupos aleatorios',
                        'description' => 'Pulls tolerantes para grupos de desconocidos',
                    ],
                    'expert' => [
                        'label'       => 'Experta',
                        'description' => 'Optimizada para grupos coordinados',
                    ],
                    'title' => [
                        'label'       => 'Título',
                        'description' => 'La ruta que usa el 0,5% mejor para subir puntuación',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => 'Rutas',
            'title_named'            => 'Rutas de :name',
            'popular'                => 'Rutas populares',
            'newly_published_routes' => 'Rutas recién publicadas',
        ],
        'panel' => [
            'show_more' => 'Mostrar más',
        ],
    ],
    'livesession' => [
        'title' => 'Sesión en vivo - :title',
        'view'  => [
            'any' => 'Cualquiera',
        ],
    ],
    'edit' => [
        'title'                                   => 'Editar %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => 'Editar ruta M+ para la mazmorra %s por %s',
        'linkpreview_default_description_sandbox' => 'Editar ruta M+ para la mazmorra %s',
    ],
    'embed' => [
        'title'            => 'Incrustar :routeTitle',
        'any'              => 'Cualquiera',
        'select_floor'     => 'Seleccionar piso',
        'affixes_title'    => 'Afijos',
        'affixes_selected' => '{0} afijos seleccionados',
        'view_route'       => 'Ver ruta',
        'present_route'    => 'Presentar ruta',
        'copy_mdt_string'  => 'Copiar cadena MDT',
    ],
    'limitreached' => [
        'title'                     => 'Límite alcanzado',
        'header'                    => 'Límite alcanzado',
        'limit_reached_description' => 'Has alcanzado la cantidad máxima de rutas que puedes crear (%s). Por favor considera convertirte en Patron para poder seguir creando más rutas, o elimina algunas de tus rutas existentes. ¡Gracias por usar el sitio!',
        'become_a_patreon'          => '¡Conviértete en un %s Patron!',
    ],
    'new' => [
        'title' => 'Nueva ruta',
    ],
    'newtemporary' => [
        'title'  => 'Nueva ruta temporal',
        'header' => 'Nueva ruta temporal',
    ],
    'compare' => [
        'title'                   => 'Comparar rutas - :dungeon',
        'linkpreview_description' => 'Compara :count rutas M+ de :dungeon en un mismo mapa.',
    ],
    'compareinvalid' => [
        'title'   => 'Estas rutas no se pueden comparar',
        'explain' => 'El enlace incluye rutas que no se pueden mostrar juntas en un mismo mapa:',
    ],
    'compareembed' => [
        'header_title' => ':count rutas - :dungeon',
        'select_floor' => 'Seleccionar planta',
        'view_compare' => 'Comparar',
    ],
    'view' => [
        'any'                                     => 'Cualquiera',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => 'Ruta M+ para la mazmorra %s por %s.',
        'linkpreview_default_description_sandbox' => 'Ruta temporal M+ para la mazmorra %s.',
        'linkpreview_default_description_explore' => 'Explorar %s.',
        'linkpreview_default_description_heatmap' => 'Consulta un mapa de calor de %s para ver qué decisiones está tomando la comunidad.',
    ],

];
