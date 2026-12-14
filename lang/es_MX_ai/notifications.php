<?php

return [
    'admin_custom' => [
        'title'      => 'Mensaje del equipo de Keystone.guru',
        'preference' => 'Anuncios del equipo de Keystone.guru',
    ],
    'major_release' => [
        'title'      => 'Ya salió Keystone.guru :version',
        'body'       => 'Se lanzó una nueva versión mayor de Keystone.guru. Revisa las notas de la versión para ver qué cambió.',
        'preference' => 'Versiones mayores de Keystone.guru',
    ],
    'favorite_route_changed' => [
        'title'      => 'Se actualizó una ruta de tus favoritos',
        'body'       => 'Su autor modificó :title.',
        'preference' => 'Cambios en las rutas de tus favoritos',
    ],
    'favorite_route_unavailable' => [
        'title'            => 'Una ruta de tus favoritos ya no está disponible',
        'body'             => 'Se eliminó :title.',
        'body_unpublished' => ':title ya no se comparte contigo.',
        'preference'       => 'Rutas de tus favoritos que se eliminan o dejan de estar publicadas',
    ],
    'creator_route_changed' => [
        'title'      => 'Un creador que sigues actualizó sus rutas',
        'body'       => ':name publicó o actualizó una ruta.|:name publicó o actualizó :count rutas.',
        'preference' => 'Rutas publicadas o actualizadas por creadores que sigues',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'Hay una actualización de mapeo disponible',
        'body'                => '{0} Todas tus rutas de :dungeon ya usan el mapeo más reciente.|{1} :count de tus rutas de :dungeon se puede actualizar al mapeo más reciente.|[2,*] :count de tus rutas de :dungeon se pueden actualizar al mapeo más reciente.',
        'body_without_reader' => 'Se actualizó el mapeo de :dungeon; las rutas con su mapeo anterior se pueden actualizar.',
        'preference'          => 'Actualizaciones de mapeo de las mazmorras en las que tienes rutas',
    ],
];
