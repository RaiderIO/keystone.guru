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
    'favorite_route_unavailable' => [
        'title'            => 'A route you favorited is no longer available',
        'body'             => ':title was deleted.',
        'body_unpublished' => ':title is no longer shared with you.',
        'preference'       => 'Routes you favorited being deleted or unpublished',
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
    'ad_free_giveaway_changed' => [
        'title'        => 'Your ad-free giveaway has paused',
        'title_active' => 'Your ad-free giveaway is active again',
        'body'         => 'The ad-free giveaway you received has paused, so you see ads again.',
        'body_active'  => 'The ad-free giveaway you received is active again, so you no longer see ads.',
        'preference'   => 'Your ad-free giveaway pausing or becoming active again',
    ],
];
