<?php

return [
    'admin_custom' => [
        'title'      => 'Mensagem da equipe do Keystone.guru',
        'preference' => 'Anúncios da equipe do Keystone.guru',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version foi lançado',
        'body'       => 'Uma nova versão principal do Keystone.guru foi lançada. Confira as notas de versão para ver o que mudou.',
        'preference' => 'Versões principais do Keystone.guru',
    ],
    'favorite_route_changed' => [
        'title'      => 'Uma rota que você favoritou foi atualizada',
        'body'       => 'A rota :title foi alterada pelo autor.',
        'preference' => 'Alterações em rotas que você favoritou',
    ],
    'favorite_route_unavailable' => [
        'title'            => 'Uma rota que você favoritou não está mais disponível',
        'body'             => 'A rota :title foi excluída.',
        'body_unpublished' => 'A rota :title não está mais compartilhada com você.',
        'preference'       => 'Rotas que você favoritou sendo excluídas ou deixando de ser publicadas',
    ],
    'creator_route_changed' => [
        'title'      => 'Um criador que você segue atualizou as rotas dele',
        'body'       => ':name publicou ou atualizou uma rota.|:name publicou ou atualizou :count rotas.',
        'preference' => 'Rotas publicadas ou atualizadas por criadores que você segue',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'Uma atualização de mapeamento está disponível',
        'body'                => '{0} Todas as suas rotas para :dungeon estão no mapeamento mais recente.|{1} :count das suas rotas para :dungeon pode ser atualizada para o mapeamento mais recente.|[2,*] :count das suas rotas para :dungeon podem ser atualizadas para o mapeamento mais recente.',
        'body_without_reader' => 'O mapeamento para :dungeon foi atualizado; as rotas no mapeamento anterior podem ser atualizadas.',
        'preference'          => 'Atualizações de mapeamento para masmorras em que você tem rotas',
    ],
];
