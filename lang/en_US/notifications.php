<?php

return [
    'admin_custom' => [
        'title'      => 'Message from the Keystone.guru team',
        'preference' => 'Announcements from the Keystone.guru team',
    ],
    'major_release' => [
        'title'      => 'Keystone.guru :version is out',
        'body'       => 'A new major version of Keystone.guru has been released. Have a look at the release notes to see what changed.',
        'preference' => 'Major Keystone.guru releases',
    ],
    'favorite_route_changed' => [
        'title'      => 'A route you favorited was updated',
        'body'       => ':title was changed by its author.',
        'preference' => 'Changes to routes you favorited',
    ],
    'creator_route_changed' => [
        'title'      => 'A creator you follow updated their routes',
        'body'       => ':name published or updated a route.|:name published or updated :count routes.',
        'preference' => 'Routes published or updated by creators you follow',
    ],
    'mapping_version_upgradable' => [
        'title'               => 'A mapping update is available',
        'body'                => '{0} All your :dungeon routes are on the latest mapping.|{1} :count of your :dungeon routes can be upgraded to the latest mapping.|[2,*] :count of your :dungeon routes can be upgraded to the latest mapping.',
        'body_without_reader' => 'The mapping of :dungeon was updated; routes on its previous mapping can be upgraded.',
        'preference'          => 'Mapping updates for dungeons you have routes in',
    ],
    'new_dungeon' => [
        'title'      => 'New dungeons available',
        'body'       => ':dungeons has been added to Keystone.guru.',
        'preference' => 'New dungeons added to Keystone.guru',
    ],
    'new_dungeons' => [
        'body'           => ':dungeons have been added to Keystone.guru.',
        'separator'      => ', ',
        'last_separator' => ' and ',
    ],
];
