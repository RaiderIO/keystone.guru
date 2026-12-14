<?php

return [
    'admin_custom' => [
        'title'      => 'Nachricht vom Keystone.guru-Team',
        'preference' => 'Ankündigungen vom Keystone.guru-Team',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version ist erschienen',
        'body'       => 'Eine neue Hauptversion von Keystone.guru ist erschienen. Wirf einen Blick in die Versionshinweise, um zu sehen, was sich geändert hat.',
        'preference' => 'Große Keystone.guru-Versionen',
    ],
    'favorite_route_changed' => [
        'title'      => 'Eine Route aus deinen Favoriten wurde aktualisiert',
        'body'       => ':title wurde vom Autor geändert.',
        'preference' => 'Änderungen an Routen in deinen Favoriten',
    ],
    'favorite_route_unavailable' => [
        'title'            => 'Eine Route aus deinen Favoriten ist nicht mehr verfügbar',
        'body'             => ':title wurde gelöscht.',
        'body_unpublished' => ':title wird nicht mehr mit dir geteilt.',
        'preference'       => 'Gelöschte oder nicht mehr veröffentlichte Routen aus deinen Favoriten',
    ],
    'creator_route_changed' => [
        'title'      => 'Ein Creator, dem du folgst, hat seine Routen aktualisiert',
        'body'       => ':name hat eine Route veröffentlicht oder aktualisiert.|:name hat :count Routen veröffentlicht oder aktualisiert.',
        'preference' => 'Von Creatorn, denen du folgst, veröffentlichte oder aktualisierte Routen',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'Ein Mapping-Update ist verfügbar',
        'body'                => '{0} Alle deine Routen für :dungeon nutzen bereits das neueste Mapping.|{1} :count deiner Routen für :dungeon kann auf das neueste Mapping aktualisiert werden.|[2,*] :count deiner Routen für :dungeon können auf das neueste Mapping aktualisiert werden.',
        'body_without_reader' => 'Das Mapping von :dungeon wurde aktualisiert; Routen auf dem vorherigen Mapping können aktualisiert werden.',
        'preference'          => 'Mapping-Updates für Dungeons, in denen du Routen hast',
    ],
];
