<?php

return [
    'admin_custom' => [
        'title'      => 'Message de l\'équipe Keystone.guru',
        'preference' => 'Annonces de l\'équipe Keystone.guru',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version est disponible',
        'body'       => 'Une nouvelle version majeure de Keystone.guru a été publiée. Consultez les notes de version pour voir ce qui a changé.',
        'preference' => 'Versions majeures de Keystone.guru',
    ],
    'favorite_route_changed' => [
        'title'      => 'Un itinéraire de vos favoris a été mis à jour',
        'body'       => ':title a été modifié par son auteur.',
        'preference' => 'Modifications des itinéraires de vos favoris',
    ],
    'favorite_route_unavailable' => [
        'title'            => 'Un itinéraire de vos favoris n\'est plus disponible',
        'body'             => ':title a été supprimé.',
        'body_unpublished' => ':title n\'est plus partagé avec vous.',
        'preference'       => 'Itinéraires de vos favoris supprimés ou retirés de la publication',
    ],
    'creator_route_changed' => [
        'title'      => 'Un créateur que vous suivez a mis à jour ses itinéraires',
        'body'       => ':name a publié ou mis à jour un itinéraire.|:name a publié ou mis à jour :count itinéraires.',
        'preference' => 'Itinéraires publiés ou mis à jour par les créateurs que vous suivez',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'Une mise à jour de la cartographie est disponible',
        'body'                => '{0} Tous vos itinéraires pour :dungeon utilisent la dernière cartographie.|{1} :count de vos itinéraires pour :dungeon peut être mis à niveau vers la dernière cartographie.|[2,*] :count de vos itinéraires pour :dungeon peuvent être mis à niveau vers la dernière cartographie.',
        'body_without_reader' => 'La cartographie de :dungeon a été mise à jour ; les itinéraires qui utilisent l\'ancienne cartographie peuvent être mis à niveau.',
        'preference'          => 'Mises à jour de la cartographie des donjons dans lesquels vous avez des itinéraires',
    ],
];
