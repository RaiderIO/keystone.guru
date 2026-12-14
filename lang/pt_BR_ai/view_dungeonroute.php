<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Rotas semanais do Raider.IO',
                'community_routes' => 'Rotas da comunidade',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => 'Amigável para PUG',
                        'description' => 'Pulls tolerantes para grupos aleatórios',
                    ],
                    'expert' => [
                        'label'       => 'Especialista',
                        'description' => 'Otimizada para grupos coordenados',
                    ],
                    'title' => [
                        'label'       => 'Título',
                        'description' => 'A rota que os melhores 0,5% usam para aumentar a classificação',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => 'Rotas',
            'title_named'            => 'Rotas de :name',
            'popular'                => 'Rotas populares',
            'newly_published_routes' => 'Rotas recém-publicadas',
        ],
        'panel' => [
            'show_more' => 'Mostrar mais',
        ],
    ],
    'livesession' => [
        'title' => 'Sessão ao vivo - :title',
        'view'  => [
            'any' => 'Qualquer',
        ],
    ],
    'edit' => [
        'title'                                   => 'Editar %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => 'Editar rota M+ para masmorra %s por %s',
        'linkpreview_default_description_sandbox' => 'Editar rota M+ para masmorra %s',
    ],
    'embed' => [
        'title'            => 'Incorporar :routeTitle',
        'any'              => 'Qualquer',
        'select_floor'     => 'Selecionar andar',
        'affixes_title'    => 'Afixos',
        'affixes_selected' => '{0} afixos selecionados',
        'view_route'       => 'Visualizar rota',
        'present_route'    => 'Apresentar rota',
        'copy_mdt_string'  => 'Copiar string MDT',
    ],
    'limitreached' => [
        'title'                     => 'Limite atingido',
        'header'                    => 'Limite atingido',
        'limit_reached_description' => 'Você atingiu a quantidade máxima de rotas que pode criar (%s). Considere tornar-se um Patrono para continuar criando mais rotas ou exclua algumas de suas rotas existentes. Obrigado por usar o site!',
        'become_a_patreon'          => 'Torne-se um Patrono %s!',
    ],
    'new' => [
        'title' => 'Nova rota',
    ],
    'newtemporary' => [
        'title'  => 'Nova rota temporária',
        'header' => 'Nova rota temporária',
    ],
    'compare' => [
        'title'                   => 'Comparar rotas - :dungeon',
        'linkpreview_description' => 'Compare :count rotas M+ para :dungeon em um único mapa.',
    ],
    'compareinvalid' => [
        'title'   => 'Estas rotas não podem ser comparadas',
        'explain' => 'O link indica rotas que não podem ser exibidas juntas em um único mapa:',
    ],
    'compareembed' => [
        'header_title' => ':count rotas - :dungeon',
        'select_floor' => 'Selecionar andar',
        'view_compare' => 'Comparar',
    ],
    'view' => [
        'any'                                     => 'Qualquer',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => 'Rota M+ para masmorra %s por %s.',
        'linkpreview_default_description_sandbox' => 'Rota M+ temporária para masmorra %s.',
        'linkpreview_default_description_explore' => 'Explore %s.',
        'linkpreview_default_description_heatmap' => 'Veja um mapa de calor de %s para descobrir quais escolhas a comunidade está fazendo.',
    ],

];
