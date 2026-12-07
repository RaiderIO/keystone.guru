<?php

return [

    'dungeonroute' => [
        'search' => [
            'gameversion' => [
                'dungeon' => [
                    'title'                                  => 'Suche Routen für :dungeon',
                    'description'                            => 'Suche nach Routen nach Titel, Schlüsselstufe, Affixen, Feindkräften, Bewertung und mehr. Wähle einen Dungeon, um zu beginnen.',
                    'linkpreview_default_description_search' => 'Finde M+ Routen für :dungeon',
                    'linkpreview_title'                      => ':title | Keystone.guru',
                ],
            ],
            'list' => [
                'title'       => 'Routen suchen',
                'header'      => 'Routen suchen',
                'description' => 'Suche nach Routen nach Titel, Schlüsselstufe, Affixen, Feindkräften, Bewertung und mehr. Wähle einen Dungeon, um zu beginnen.',
            ],
        ],
    ],
    'explore' => [
        'gameversion' => [
            'list' => [
                'title'             => 'Dungeons erkunden',
                'header'            => 'Dungeons erkunden',
                'description'       => 'Das Erkunden eines Dungeons ermöglicht es dir, das Layout des Dungeons und die vorhandenen Feinde zu sehen. Ideal, um den Dungeon einfach anzusehen, ohne eine Route zu erstellen.',
                'heatmap_available' => 'Heatmap für Dungeon verfügbar',
            ],
            'embed' => [
                'title'                   => ':dungeon',
                'any'                     => 'Beliebig',
                'select_floor'            => 'Etage auswählen',
                'view_heatmap_fullscreen' => 'Vollbild anzeigen',
            ],
            'view' => [
                'title' => 'Erkunde :dungeon',
            ],
        ],
    ],
    'heatmap' => [
        'gameversion' => [
            'list' => [
                'title'             => 'Heatmaps',
                'header'            => 'Heatmaps',
                'raider_io'         => 'Raider.IO',
                'description'       => 'Angetrieben von :raiderIO liefern dir Heatmaps wertvolle Informationen darüber, welche Gegner Spieler töten, wo Spieler sterben und wo sie bestimmte Zauber wirken. Filter für Schlüsselstufe, Gegenstandsstufe, Gruppenzusammensetzung und viele mehr ermöglichen es dir, dich auf die für deine Bedürfnisse relevanten Daten zu konzentrieren.',
                'heatmap_available' => 'Heatmap für Dungeon verfügbar',
            ],
            'embed' => [
                'title'                   => ':dungeon',
                'any'                     => 'Beliebig',
                'select_floor'            => 'Etage auswählen',
                'view_heatmap_fullscreen' => 'Vollbild anzeigen',
                'not_supported'           => ':dungeon unterstützt keine Heatmaps.',
            ],
        ],
    ],

];
