<?php

return [

    'discover' => [
        'dungeon' => [
            'overview' => [
                'weekly_routes'    => 'Еженедельные маршруты Raider.IO',
                'community_routes' => 'Маршруты сообщества',
                'archetypes'       => [
                    'pug_friendly' => [
                        'label'       => 'Подходит для PUG',
                        'description' => 'Щадящие пуллы для групп незнакомцев',
                    ],
                    'expert' => [
                        'label'       => 'Экспертный',
                        'description' => 'Оптимизирован для слаженных групп',
                    ],
                    'title' => [
                        'label'       => 'Титульный',
                        'description' => 'Маршрут, который топ 0.5% использует для повышения рейтинга',
                    ],
                ],
            ],
        ],
        'discover' => [
            'title'                  => 'Маршруты',
            'title_named'            => 'Маршруты: :name',
            'popular'                => 'Популярные маршруты',
            'newly_published_routes' => 'Новые маршруты',
        ],
        'panel' => [
            'show_more' => 'Показать еще',
        ],
    ],
    'livesession' => [
        'title' => 'Живая сессия - :title',
        'view'  => [
            'any' => 'Все',
        ],
    ],
    'edit' => [
        'title'                                   => 'Редактировать %s',
        'linkpreview_title'                       => '%s | Keystone.guru',
        'linkpreview_default_description'         => 'Редактировать маршрут М+ для подземелья %s от %s',
        'linkpreview_default_description_sandbox' => 'Редактировать маршрут М+ для подземелья %s',
    ],
    'embed' => [
        'title'            => 'Встроить :routeTitle',
        'any'              => 'Все',
        'select_floor'     => 'Выбрать уровень',
        'affixes_title'    => 'Аффикс',
        'affixes_selected' => '{0} аффиксов выбрано',
        'view_route'       => 'Просмотреть маршрут',
        'present_route'    => 'Представить маршрут',
        'copy_mdt_string'  => 'Скопировать строку MDT',
    ],
    'limitreached' => [
        'title'                     => 'Достигнут предел',
        'header'                    => 'Достигнут предел',
        'limit_reached_description' => 'Вы создали максимального количества маршрутов, которое можете создать (%s). Пожалуйста, подумайте о том, чтобы стать подписчиком Patron, чтобы увеличить максимальное количество доступных маршрутов на аккаунте, или удалите некоторые из ваших существующих маршрутов. Спасибо, что пользуетесь сайтом!',
        'become_a_patreon'          => 'Стать подписчиком Patron %s!',
    ],
    'new' => [
        'title' => 'Новый маршрут',
    ],
    'newtemporary' => [
        'title'  => 'Новый временный маршрут',
        'header' => 'Новый временный маршрут',
    ],
    'compare' => [
        'title'                   => 'Сравнение маршрутов - :dungeon',
        'linkpreview_description' => 'Сравнение маршрутов М+ (:count) для подземелья «:dungeon» на одной карте.',
    ],
    'compareinvalid' => [
        'title'   => 'Эти маршруты нельзя сравнить',
        'explain' => 'В ссылке указаны маршруты, которые нельзя показать вместе на одной карте:',
    ],
    'compareembed' => [
        'header_title' => 'Маршрутов: :count - :dungeon',
        'select_floor' => 'Выбрать уровень',
        'view_compare' => 'Сравнить',
    ],
    'view' => [
        'any'                                     => 'Все',
        'linkpreview_title'                       => '%s',
        'linkpreview_default_description'         => 'Маршрут М+ для подземелья %s от %s.',
        'linkpreview_default_description_sandbox' => 'Временный маршрут М+ для подземелья %s.',
        'linkpreview_default_description_explore' => 'Исследовать %s.',
        'linkpreview_default_description_heatmap' => 'Посмотрите тепловую карту %s, чтобы увидеть, какие решения принимает сообщество.',
    ],

];
