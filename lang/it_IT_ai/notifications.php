<?php

return [
    'admin_custom' => [
        'title'      => 'Messaggio dal team di Keystone.guru',
        'preference' => 'Annunci dal team di Keystone.guru',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version è disponibile',
        'body'       => 'È stata rilasciata una nuova versione principale di Keystone.guru. Dai un\'occhiata alle note di rilascio per vedere cosa è cambiato.',
        'preference' => 'Versioni principali di Keystone.guru',
    ],
    'favorite_route_changed' => [
        'title'      => 'Un percorso nei tuoi preferiti è stato aggiornato',
        'body'       => ':title è stato modificato dal suo autore.',
        'preference' => 'Modifiche ai percorsi nei tuoi preferiti',
    ],
    'favorite_route_unavailable' => [
        'title'            => 'Un percorso nei tuoi preferiti non è più disponibile',
        'body'             => ':title è stato eliminato.',
        'body_unpublished' => ':title non è più condiviso con te.',
        'preference'       => 'Percorsi nei tuoi preferiti eliminati o non più pubblicati',
    ],
    'creator_route_changed' => [
        'title'      => 'Un creatore che segui ha aggiornato i suoi percorsi',
        'body'       => ':name ha pubblicato o aggiornato un percorso.|:name ha pubblicato o aggiornato :count percorsi.',
        'preference' => 'Percorsi pubblicati o aggiornati dai creatori che segui',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'È disponibile un aggiornamento della mappatura',
        'body'                => '{0} Tutti i tuoi percorsi per :dungeon usano la mappatura più recente.|{1} :count dei tuoi percorsi per :dungeon può essere aggiornato alla mappatura più recente.|[2,*] :count dei tuoi percorsi per :dungeon possono essere aggiornati alla mappatura più recente.',
        'body_without_reader' => 'La mappatura di :dungeon è stata aggiornata; i percorsi sulla mappatura precedente possono essere aggiornati.',
        'preference'          => 'Aggiornamenti della mappatura per i dungeon in cui hai percorsi',
    ],
];
