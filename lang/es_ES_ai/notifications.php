<?php

return [
    'admin_custom' => [
        'title'      => 'Mensaje del equipo de Keystone.guru',
        'preference' => 'Anuncios del equipo de Keystone.guru',
    ],
    'major_release' => [
        'title'      => 'Ya está disponible Keystone.guru :version',
        'body'       => 'Se ha publicado una nueva versión principal de Keystone.guru. Echa un vistazo a las notas de la versión para ver qué ha cambiado.',
        'preference' => 'Versiones principales de Keystone.guru',
    ],
    'favorite_route_changed' => [
        'title'      => 'Se ha actualizado una ruta de tus favoritos',
        'body'       => 'Su autor ha modificado :title.',
        'preference' => 'Cambios en las rutas de tus favoritos',
    ],
    'favorite_route_unavailable' => [
        'title'            => 'Una ruta de tus favoritos ya no está disponible',
        'body'             => 'Se ha eliminado :title.',
        'body_unpublished' => ':title ya no se comparte contigo.',
        'preference'       => 'Rutas de tus favoritos que se eliminan o dejan de estar publicadas',
    ],
    'creator_route_changed' => [
        'title'      => 'Un creador al que sigues ha actualizado sus rutas',
        'body'       => ':name ha publicado o actualizado una ruta.|:name ha publicado o actualizado :count rutas.',
        'preference' => 'Rutas publicadas o actualizadas por creadores a los que sigues',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'Hay una actualización de mapeo disponible',
        'body'                => '{0} Todas tus rutas de :dungeon ya usan el mapeo más reciente.|{1} :count de tus rutas de :dungeon se puede actualizar al mapeo más reciente.|[2,*] :count de tus rutas de :dungeon se pueden actualizar al mapeo más reciente.',
        'body_without_reader' => 'Se ha actualizado el mapeo de :dungeon; las rutas con su mapeo anterior se pueden actualizar.',
        'preference'          => 'Actualizaciones de mapeo de mazmorras en las que tienes rutas',
    ],
];
