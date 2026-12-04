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
];
