<?php

return [
    // User ids of the admins that may grant or revoke the admin role and delete other admins
    'super_admin_user_ids' => [
        1,
    ],

    // sh/worktree.sh sets COMPOSE_PROJECT_NAME to "ksg-<branch>" for a worktree stack; unset on the
    // main stack and in production, so this is null there.
    'worktree' => ($composeProjectName = env('COMPOSE_PROJECT_NAME')) !== null && str_starts_with($composeProjectName, 'ksg-')
        ? substr($composeProjectName, strlen('ksg-'))
        : null,

    'db_backup_dir'            => env('DB_BACKUP_DIR'),
    'mapping_backup_dir'       => env('MAPPING_BACKUP_DIR'),
    'assets_base_url'          => env('ASSETS_BASE_URL', '/'),
    'assets_base_url_internal' => env('ASSETS_BASE_URL_INTERNAL', env('ASSETS_BASE_URL', '/')),
    'images_base_url'          => sprintf('%s/images', env('ASSETS_BASE_URL', '')),
    'tiles_base_url'           => sprintf('%s/tiles_webp', env('ASSETS_BASE_URL', '')),
    'tiles_base_url_internal'  => sprintf('%s/tiles_webp', env('ASSETS_BASE_URL_INTERNAL', env('ASSETS_BASE_URL', ''))),

    'github_username'         => 'Wotuu',
    'github_repository_owner' => 'RaiderIO',
    'github_repository'       => 'Keystone.guru',

    'sanitize_text' => [
        'allowed_tags'    => ['a', 'h4', 'h5', 'h6', 'b', 'i', 'br'],
        'allowed_domains' => [
            'keystone.guru',
            'raider.io',
            'raiderio.com',
            'twitch.tv',
            'youtube.com',
            'wowhead.com',
            'icy-veins.com',
            'worldofwarcraft.blizzard.com',
            'wowpedia.fandom.com',
            'wowwiki-archive.fandom.com',
            'wago.io',
            'curseforge.com',
            'warcraftlogs.com',
            'archon.gg',
        ],
    ],

    'character' => [
        /** Base run speed is 7 (https://wowpedia.fandom.com/wiki/Movement); groups in M+ move faster with speed buffs, measured on real runs */
        'default_movement_speed_yards_second' => 8.5,
        'mounted_movement_speed_yards_second' => 14,
        'mount_cast_time_seconds'             => 1.5,
    ],

    'simulationcraft' => [
        'travel' => [
            /** How far along the path to the next pull the group already is when the previous pull dies, measured on real runs */
            'drift_fraction_after_trash' => 0.14,
            'drift_fraction_after_boss'  => 0.04,
            /** Time between pulls that is not travel: dropping combat, a sip of mana */
            'overhead_seconds' => 1,
        ],
    ],

    'keystone' => [
        'timer' => [
            'plustwofactor'   => 0.8,
            'plusthreefactor' => 0.6,
        ],
        'levels' => [
            'default_min' => 2,
            'default_max' => 30,
        ],

        // Enemy health by key level - see Npc::getScalingFactor() for the formula and #4094 for the combat log
        // measurements (Murder Row at +2, +4..+10, +12) that every number below was fitted to. +1 is the base, every
        // level through +10 adds 7%, every level from +11 adds 10% (Xal'atath's Guile), and the game rounds that
        // per-level multiplier to two decimals before applying the affixes below.
        'scaling_factor'         => 1.07,
        'scaling_factor_past_10' => 1.1,

        'affix_scaling_factor' => [
            'fortified'  => 1.2,
            'tyrannical' => 1.25,
            'thundering' => 1.05,
        ],
        // Fortified (non-bosses) and Tyrannical (bosses): from +10 both are always active, regardless of what the
        // route's affix group says; between +7 and +9 only one of them is, and which one swaps every other week, so
        // there it follows the affixes passed in (the route's affix group). Below +7 neither applies. The #4094
        // measurements at +7..+9 were taken in a Fortified week (trash x1.2, bosses untouched).
        'affix_scaling_factor_min_key_level'      => 7,
        'affix_scaling_factor_both_min_key_level' => 10,

        // Most hostile non-boss enemies have 5% less health at +2..+5 (Lindormi's Guidance, Midnight S2) - measured on
        // every trash NPC of Murder Row and 10 of 14 in The Blinding Vale at +2..+5, absent from +6 on. The affix
        // "weakens select enemies", and which ones is not knowable from our data, so this is the majority behaviour:
        // the minority (and summoned units, which also skip Fortified) is overstated by 5% below +6. A +6 log has
        // neither this nor Fortified in play, which is why combatlog:extractnpchealth prefers one. Set the factor to 1
        // when a season drops the affix.
        'low_key_non_boss_health' => [
            'max_key_level' => 5,
            'factor'        => 0.95,
        ],
    ],

    'cache' => [
        'npcs' => [
            'ttl' => '1 hour',
        ],
        'dungeonData' => [
            'ttl' => '10 minutes',
        ],
        'static_data' => [
            'ttl' => '1 day',
        ],
        'mdt' => [
            'ttl' => '1 hour',
        ],
        'displayed_affix_groups' => [
            'ttl' => '15 minutes',
        ],
        'dungeon_views' => [
            'ttl' => '6 hours',
        ],
        'global_view_variables' => [
            'ttl' => '1 hour',
        ],
        'seasons_of_expansion' => [
            'ttl'     => 3600,
            'enabled' => env('SEASONS_OF_EXPANSION_CACHE_ENABLED', true),
        ],
        'default_game_region' => [
            'ttl' => '1 hour',
        ],
        'default_game_version' => [
            'ttl' => '1 hour',
        ],
        'raider_io_team' => [
            'ttl' => '1 hour',
        ],
        // Raider.IO caches its answers itself, for up to 6 hours; this only saves repeated requests to it
        'raiderio_heatmap_grid' => [
            'ttl' => '5 minutes',
        ],
        'mdt_export_strings' => [
            'ttl' => 1800, // 30 minutes
        ],
    ],

    'reverb' => [
        'url'    => env('REVERB_INTERNAL_URL'),
        'port'   => env('REVERB_INTERNAL_PORT'),
        'client' => [
            'app_id' => env('REVERB_APP_ID'),
            'key'    => env('REVERB_APP_KEY'),
        ],

        'randomsuffixes' => [
            // Basilisks
            'Stonegazer',
            // Bats
            'Shrieker',
            'Duskbat',
            // Bears
            'Grizzly',
            'Shardtooth',
            // Birds
            'Falcon',
            'Raven',
            'Seagull',
            // Cat
            'Shadow Stalker',
            'Sabercat',
            'Panther',
            'Frostsaber',
            'Lynx',
            // Clefthoof
            'Clefthoof',
            'Calf',
            'Bull',
            // Crab
            'Sharpclaw',
            'Glimmershell',
            'Crab',
            'Rockshell',
            'Crawler',
            // Devilsaur
            'Devilsaur',
            'Fleshrender',
            // Dog
            'Hound',
            'Darkhound',
            'Watchdog',
            'Mastiff',
            'Deathhound',
            'Felbeast',

            // Can add more here, see https://www.wowhead.com/basilisk-npcs
        ],
    ],

    /** The minimum size for enemies for floors if none was set */
    'min_enemy_size_default' => 12,

    /** The maximum size for enemies for floors if none was set */
    'max_enemy_size_default' => 26,

    /** When generating dungeon routes, this is the maximum range from engagement of an enemy where we consider enemies in the mapping to match up */
    'enemy_engagement_max_range_default' => 150,

    /** The range after which we start considering patrols too */
    'enemy_engagement_max_range_patrols_default' => 50,

    /** Clustering and classification of Auto Route Creator enemy failures (admin heatmap cluster layer, combatlog:analyzeenemyfailures) */
    'enemy_failure_analysis' => [
        /** Failures of one npc on one floor within this many ingame yards of each other form one cluster. About a quarter of the
         *  engagement range: far enough to absorb the scatter of one engagement, close enough to keep adjacent packs apart. */
        'cluster_radius_yd' => 40,
        /** A cluster with fewer failures than this is flagged low-volume */
        'min_count' => 5,
        /** A cluster affecting fewer distinct routes than this is flagged low-volume */
        'min_routes' => 3,
    ],

    /** Recording and display of how far the Auto Route Creator's successful enemy matches were off */
    'enemy_resolution' => [
        /** Only matches at least this many ingame yards off are recorded; measured over real runs, the median match is 12.7 and p90 38.0 yards off */
        'record_min_distance_yd' => 40,
        /** A heatmap cell needs this many recorded matches before it is drawn - one body pull is noise, the same spot repeatedly is a mapping problem */
        'heatmap_min_samples' => 3,
        /** How long a recorded match is kept around for - short enough that the data always describes the mapping as it is
         *  now, including a hotfix that moved enemies around mid-season, and long enough to gather volume across routes */
        'retention_days' => 14,
    ],

    /** Grouping and classification of recorded enemy resolutions per mapped pack (admin distance heatmap group layer, combatlog:analyzeenemyresolutions) */
    'enemy_resolution_analysis' => [
        /** A group seen in fewer distinct routes than this is flagged low-volume */
        'min_routes' => 5,
        /** A group seen in less than this share of the routes that recorded anything at all is flagged low-volume */
        'min_route_share' => 0.05,
        /** Length of the mean unit offset vector (0 = every direction, 1 = one direction) below which a group is scatter.
         *  Measured on production: groups repeated across routes sit around 0.95, body pulls and patrols well below 0.6. */
        'min_direction_consistency' => 0.6,
        /** Spread of the members' engaged positions divided by the spread of their mapped positions. At or above this the
         *  pack kept its shape and is mapped in the wrong place; below it the pack bunched up, which is what running to
         *  the tank before the first logged event looks like. Measured on production: 1.2 vs 0.4 for the two groups. */
        'min_shape_ratio' => 0.6,
    ],

    /** What a dungeon route's mapping version upgrade is reported to have changed (MappingVersionUpgradeDiffService) */
    'mapping_version_upgrade_diff' => [
        /** A pull enemy the upgrade kept but that moved at least this many ingame yards is reported as moved. Below it
         *  the pull still sits where the author drew it and a mapping nudge is not something to act on. */
        'enemy_moved_min_distance_yd' => 10,
    ],

    /** The default max zoom level on the map */
    'zoom_max_default' => 5,

    /**
     * Size of a party for a M+ dungeon. Used for a bunch of stuff, changing this value does not mean it's 100% fine though,
     * some layout will need to be re-made for a smaller or higher value.
     */
    'party_size' => 5,

    /**
     * Limits on the relationships that a DungeonRoute can have to ensure performance.
     */
    'dungeon_route_limits' => [
        'kill_zones' => 50,
        'brushlines' => 150,
        'paths'      => 150,
        'arrows'     => 50,
        'polygons'   => 50,
        'map_texts'  => 50,
        'map_icons'  => 150,
    ],

    /**
     * Showing several routes of one dungeon together on one map (the DungeonRouteCompare feature).
     */
    'dungeon_route_compare' => [
        // Each route gets one of the map's overlay colours, of which there are five
        'max_routes' => 5,
    ],

    /**
     * The amount of dungeon routes that a normal registered user can make (1 for each dungeon, teeming + non-teeming).
     */
    'registered_user_dungeonroute_limit' => 999,

    /**
     * The amount of time that must pass before a view will be counted again. This is to prevent every single F5 from
     * increasing the view count of a page. When visiting the page, this amount of time in minutes must pass before
     * the view is counted for a second time.
     */
    'view_time_threshold_mins' => 30,

    'page_views' => [
        /** The number of days page view records are kept before being pruned. Only the last X days are needed for popularity calculations. */
        'retention_days' => 30,
        /** The number of days of daily page view counts that the dungeon strip compares the dungeons' views over. */
        'dungeon_views_days' => 90,
        /** The views per user, dungeon and week that `page-views:prune` keeps for the yearly recap. */
        'dungeon_view_weeks' => [
            /** The number of months a week is kept. */
            'retention_months' => 15,
            /** The first Monday that is stored. The privacy page names it as the day it takes effect. */
            'first_week_start' => '2026-12-28',
        ],
    ],

    /** The World of Warcraft characters of a linked Battle.net account (see the BattleNetCharacters feature flag) */
    'characters' => [
        /** The highest level a character can reach in the current retail expansion. */
        'level_cap' => 90,
        /** Characters are listed from this many levels below the cap; all of them are stored. */
        'listed_levels_below_cap' => 10,
    ],

    'notifications' => [
        /** The number of days a delivered notification is kept after its reader read it, before `notifications:prune` deletes it. */
        'read_retention_days' => 90,
        /** The number of days a delivered notification that was never read is kept, before `notifications:prune` deletes it. */
        'unread_retention_days' => 365,

        /**
         * How long a route has to go without a change before a route-change scan notifies about it, so
         * a route that is being edited right now is picked up once the editing session ends.
         */
        'route_change_settle_minutes' => (int)env('NOTIFICATIONS_ROUTE_CHANGE_SETTLE_MINUTES', 30),

        /**
         * How far back a route-change scan looks for changes, counted from the start of the source's
         * cooldown. The scans keep no state of their own, so
         * this is what stops a first run from notifying about every route ever changed; it has to be
         * comfortably longer than the scan interval so a missed run is still caught by the next one.
         */
        'route_change_lookback_hours' => (int)env('NOTIFICATIONS_ROUTE_CHANGE_LOOKBACK_HOURS', 48),

        /** The number of days after a favorited route's change notification before that route notifies again. */
        'favorite_route_cooldown_days' => (int)env('NOTIFICATIONS_FAVORITE_ROUTE_COOLDOWN_DAYS', 7),
    ],

    'telemetry' => [
        /** The number of days operational telemetry metric records (scheduled command run times, queue/mysql gauges) are kept before being pruned. */
        'retention_days' => 30,

        /**
         * Measurements excluded from `telemetry:prune` entirely, kept forever for long-term
         * site-growth trends instead of the operational `retention_days` window.
         *
         * @var array<int, string>
         */
        'growth_measurements' => [
            'user_count',
            'team_count',
            'dungeon_route_count',
            'upload_storage',
        ],

        /**
         * AWS read access for the ECS worker count and upload storage gauges. The cron task gets the cluster and
         * its stage's comma-separated service names from keystoneguru-infra; only `AWS_*` variables survive cron.
         * The upload storage gauge reads the `s3_user_uploads` disk's bucket.
         */
        'aws' => [
            'region'       => env('AWS_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
            'ecs_cluster'  => env('AWS_ECS_CLUSTER'),
            'ecs_services' => env('AWS_ECS_SERVICES'),
        ],

        /**
         * A successful scheduled command run raises an error-level alert (Discord + Sentry) when it took at least
         * `factor` times the median of the same command's successful runs over the previous `window_days`.
         */
        'slow_run_alert' => [
            'factor'      => 5,
            'window_days' => 7,
            /** A command with fewer successful runs in the window has no baseline yet and is never judged. */
            'min_runs' => 10,
            /** Runs shorter than this are never judged: 5 ms -> 40 ms is noise. Also skips the median query. */
            'min_duration_ms' => 10000,
            /** At most one alert per command within this many minutes. */
            'cooldown_minutes' => 60,
            /** How long a command's median is cached, so a slow per-minute command does not query it every run. */
            'median_cache_minutes' => 10,
        ],
    ],

    'thumbnail' => [
        /**
         * A secret key that must be provided to get access to the preview routes (no other auth available)
         */
        'preview_secret' => env('THUMBNAIL_PREVIEW_SECRET'),

        /**
         * When set, the base URL prefixed to the (relative) preview route for puppeteer to
         * navigate to, instead of the app's absolute URL. Needed when the app's public URL isn't
         * reachable from inside the app container itself (e.g. a separate nginx container in dev).
         */
        'preview_base_url' => env('THUMBNAIL_PREVIEW_BASE_URL'),

        /**
         * The amount of time in minutes that must pass before a thumbnail is generated again from a changed dungeon route.
         */
        'refresh_min' => 30,

        /**
         * The amount of hours when a thumbnail refresh must be in the queue for before it is re-queued. Must stay
         * above the longest realistic thumbnail queue backlog, or every still-pending route gets dispatched again.
         */
        'refresh_requeue_hours' => 72,

        /**
         * The amount of days after its last edit that the scheduled refresh still renders a route's changed
         * thumbnail. Older stale routes are only rendered when they are displayed.
         */
        'refresh_recent_days' => 7,

        /**
         * The amount of days without an edit or a display after which the hourly sweep deletes a route's standard and
         * front page thumbnails. The next display renders them again.
         */
        'expire_inactive_days' => 90,

        /**
         * The maximum amount of routes the hourly sweep expires in a single run, so a large backlog is worked off gradually.
         */
        'expire_inactive_count' => 10000,

        /**
         * The amount of days after a route left the discover hero set that its hero and front page thumbnails are deleted.
         */
        'hero_expire_days' => 14,

        /**
         * The maximum attempts a thumbnail generation can take before it is failed and not queued again
         */
        'max_attempts' => 3,

        /**
         * The maximum amount of routes that will be queued in a single run of the scheduled refresh.
         */
        'refresh_outdated_count' => 500,
    ],

    /**
     * The amount of hours it takes before a dungeon route that is created through the 'sandbox' functionality expires and
     * is deleted from the server.
     */
    'sandbox_dungeon_route_expires_hours' => 24,

    'shrouded' => [
        'npc_id'           => 189878,
        'npc_id_zul_gamux' => 190128,
    ],

    /**
     * The page where users suggest translations
     */
    'translations' => [
        'project' => 'keystone.guru',

        /** Game data and admin-only text: synced from the game client, or not worth a translator's time */
        'excluded_groups' => ['datatables', 'dungeons', 'npcs', 'spells', 'validation', 'view_admin'],

        'excluded_locales' => ['en_US', 'ho_HO'],

        'strings_per_page' => 50,

        'max_suggestion_length' => 5000,

        /** The deployment `translation:pullsuggestions` fetches from, through its `api/v1/translation-suggestions` export. */
        'pull_url' => env('TRANSLATION_PULL_URL') ?: (env('KSG_REMOTE_PRODUCTION_URL') ?: 'https://keystone.guru'),

        /** Holds an Authorization header value ("Bearer <token>") or one "user:password" line of an admin. */
        'pull_credentials_path' => env('TRANSLATION_PULL_CREDENTIALS_PATH') ?: '~/.config/keystone-guru/combatlog-production-basic-auth',

        /** Suggestions per page of the export */
        'pull_page_size' => 500,
    ],

    /**
     * The creator directory (see the CreatorProfiles feature flag)
     */
    'creators' => [
        /**
         * How many world-published routes a user needs before they are listed automatically.
         * Listing is opt-out: users below this bar never appear, and anyone can remove themselves
         * with the hide_from_creator_directory switch on their profile.
         */
        'min_published_routes' => 3,

        /** How many creators to show per page of the directory */
        'per_page' => 24,

        /** How many creators to feature in the rail - four is what fits its 70rem measure without the shelf needing to scroll on a desktop */
        'featured_count' => 4,

        /** The rail is hidden below this many creators for its dungeon */
        'featured_min_count' => 2,

        /** The rail is cached per dungeon off a heavy GROUP BY, so it may go this stale - see getFeaturedCreators() */
        'featured_ttl' => '1 hour',

        /** A creator's average rating is only shown once their routes have this many ratings between them */
        'min_ratings_shown' => 5,
    ],

    /**
     * The public page browsing world published route collections (see the CreatorProfiles feature flag)
     */
    'collections' => [
        /** How many collections to show per page - a multiple of the one, two and three tiles a row holds */
        'per_page' => 24,
    ],

    /**
     * For the discover section of the site - this controls various variables
     */
    'discover' => [
        /** Limits for how much dungeonroutes to display on certain pages */
        'limits' => [
            'overview'       => 12,
            'category'       => 12,
            'affix_overview' => 12,
            'per_dungeon'    => 8,
            /** Routes per page on the dungeon leaderboard */
            'leaderboard' => 18,
        ],
        /** How many routes to load more when the user uses the infinite scroll */
        'loadmore' => [
            'count' => 12,
        ],
        'service' => [
            /** Redis prefix */
            'cache_prefix' => 'discover',

            /** The penalty that is applied when the route has an incorrect season. This is multiplicative. */
            'popular_wrong_season_penalty' => 0.25,

            /** The amount of days a pageview may be old for it to be counted towards the 'popular' count */
            'popular_days' => 7,

            /** The amount of days a route can be old before the popularity counter will drop off to 0 */
            'popular_falloff_days' => 60,

            /** The penalty that is applied when the mapping version is out of date. This is multiplicative. */
            'popular_out_of_date_mapping_version_penalty' => 0.25,

            /** Popular routes are cached since they are extra heavy and aren't likely to change much at all */
            'popular' => [
                // Refreshed every 2 hours - cache needs to outlive that
                'ttl' => '3 hours',
            ],

            //            'popular' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'popular_limit_%d',
            //            ],
            //
            //            'popular_by_affix_group' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'popular_by_affix_group_%d',
            //            ],
            //
            //            'popular_by_dungeon' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'popular_by_dungeon_%d',
            //            ],
            //
            //            'popular_by_dungeon_and_affix_group' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'popular_by_dungeon_%d_and_affix_group_%d',
            //            ],
            //
            //
            //            'new' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'popular',
            //            ],
            //
            //            'new_by_affix_group' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'new_by_affix_group_%d',
            //            ],
            //
            //            'new_by_dungeon' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'new_by_dungeon_%d',
            //            ],
            //
            //            'new_by_dungeon_and_affix_group' => [
            //                'ttl'       => '5 min',
            //                'cache_key' => 'new_by_dungeon_%d_and_affix_group_%d',
            //            ],
        ],
    ],

    'view' => [
        'common' => [
            'dungeonroute' => [
                'card' => [
                    'cache' => [
                        'ttl' => '1 hour',
                    ],
                    'allowed_tags' => config('keystoneguru.sanitize_text.allowed_tags'),
                ],
            ],
        ],
    ],

    'live_sessions' => [
        'expires_hours' => 1,

        'combat_log' => [
            // Caps one POSTed batch. The longest real line in the test fixtures is a 2850-character COMBATANT_INFO
            'max_lines_per_batch' => 5000,
            'max_line_length'     => 8192,
            // How long a batch that arrived behind a missing batch_sequence waits for it before the gap is skipped
            'sequence_gap_grace_seconds' => 30,
            // Where each pass writes the combat log it parses; shared memory, so the pass does not touch the disk
            'tmp_directory' => '/dev/shm',
        ],

        // How long marking or taking back an overpull, and overpull detection, wait for one another to finish
        'overpull_lock_wait_seconds' => 3,

        // How long broadcasting the state waits for another broadcast of the same session; a broadcast that gives up is retried
        'broadcast_lock_wait_seconds' => 3,

        // How long the broadcast lock is held at most. Publishing to Reverb may take up to the Pusher client's 30 s
        // request timeout, and the state is read under the same lock, so this has to outlast both
        'broadcast_lock_lease_seconds' => 60,
    ],

    'webhook' => [
        'github' => [
            'url'    => env('DISCORD_GITHUB_WEBHOOK'),
            'secret' => env('GITHUB_WEBHOOK_SECRET'),
        ],

        'discord' => [
            // Seconds, for every call to Discord: the webhooks here and the `discord` log channel, which is called
            // inline by whatever request, job or command logs an error
            'connect_timeout' => 2,
            'timeout'         => 5,
            'new_release'     => [
                'url' => env('DISCORD_NEW_RELEASE_WEBHOOK'),
            ],
        ],

        'raiderio' => [
            'user'     => env('RAIDERIO_WEBHOOK_USER'),
            'password' => env('RAIDERIO_WEBHOOK_PASSWORD'),
        ],
    ],

    'raiderio' => [
        'api_key' => env('RAIDERIO_API_KEY'),
        // Local envs hit the real production RaiderIO API by default. Set this to true to use the
        // local opensearch-backed mock service instead (requires a running local opensearch node).
        'use_local_mock_service' => env('RAIDERIO_USE_LOCAL_MOCK_SERVICE', false),
    ],

    // Other deployments of keystone.guru that local tooling (e.g. combatlog:importenemyfailures) may pull data from,
    // keyed by the --host value those commands accept. Credentials are never configured here - they are read from a
    // file/stdin per invocation.
    'remote_hosts' => [
        'production' => [
            // `?:` rather than the env() default: .env.example ships the key blank, and a blank must still mean the default
            'base_url' => env('KSG_REMOTE_PRODUCTION_URL') ?: 'https://keystone.guru',
        ],
        'staging' => [
            'base_url' => env('KSG_REMOTE_STAGING_URL') ?: 'https://staging.keystone.guru',
        ],
    ],

    'patreon' => [
        'api_url' => 'https://www.patreon.com/api/oauth2/v2/',
        // Seconds, for every single request to Patreon. Linking an account sends several one after another within a web
        // request, which Octane ends after 30 seconds
        'connect_timeout' => 3,
        'timeout'         => 10,
        'oauth'           => [
            'token_url' => 'https://api.patreon.com/oauth2/token',
            // Seconds the hourly sync waits for a new admin token. Patreon accepts a refresh token once, so giving up
            // on an answer that is still coming loses the token for good
            'scheduled_refresh_timeout' => 60,
            'client_id'                 => env('PATREON_CLIENT_ID'),
            'secret'                    => env('PATREON_CLIENT_SECRET'),
            // https://docs.patreon.com/#scopes
            'scope' => 'identity identity[email] identity.memberships campaigns',
        ],
        'campaign_id' => env('PATREON_CAMPAIGN_ID'),
        // The amount of ad-free giveaways that one may have in total
        'ad_free_giveaways' => 4,
    ],

    'nitro_pay' => [
        'user_id' => env('NITRO_PAY_USER_ID'),
    ],

    'playwire' => [
        'param_1' => env('PLAYWIRE_PARAM_1'),
        'param_2' => env('PLAYWIRE_PARAM_2'),
    ],

    'sentry' => [
        'browser_dsn'         => env('SENTRY_BROWSER_DSN'),
        'browser_sample_rate' => in_array(env('SENTRY_BROWSER_SAMPLE_RATE'), [null, ''], true) ? 1.0 : (float)env('SENTRY_BROWSER_SAMPLE_RATE'),
    ],

    'cloudflare' => [
        'id' => env('CLOUDFLARE_ID'),
    ],

    'heatmap' => [
        'service' => [
            'data' => [
                // Player data can get away with less accurate positioning
                'player' => [
                    'size_x' => 300,
                    'size_y' => 200,
                ],
                // Enemy requires precise positioning, this resolution is too much
                // for raw since the buckets would be too small, but since the coordinates
                // are equal to enemy positions this only just increases the accuracy of the
                // points, while still having a low bucket count.
                'enemy' => [
                    'size_x' => 300,
                    'size_y' => 200,
                ],
            ],
        ],
        'api' => [
            /*
             * Exclude data points that fall below this factor of the max amount of points in the grid.
             * Say that the top hot spot was 10000 entries, then in order to be included in this heatmap, a data point
             * must have at least 10000 * factor entries in order to be returned. This cuts down on the amount of data
             * being sent by the server to KSG, and KSG to the browser.
             *
             * Set to null to disable.
             */
            'min_required_sample_factor_default' => 0.0005,

            /**
             * Toggles between sending the floors as a continuous array or as key value pairs
             * (["123.456,654.321" => 1234 (when false), ...] vs [123.456, 654.321, 1234, ...] (when true).
             *
             * Null or false disables this
             */
            'floors_as_array' => true,

            /** The Raider.IO endpoint that returns the heatmap grid for a dungeon */
            'grid_url' => env('RAIDERIO_HEATMAP_GRID_URL') ?: 'https://raider.io/api/v1/live-tracking/heatmaps/grid',

            'connect_timeout_seconds' => 3,

            /**
             * Raider.IO took 17 to 24 seconds for filters it had not cached yet, so a lower limit turns those heatmaps
             * into errors. It has to stay below Octane's max_execution_time, which ends the request without an answer.
             */
            'timeout_seconds' => 25,
        ],

    ],

    'api' => [
        'authentication' => [
            /**
             * Date (Y-m-d) announced as the end of Basic authentication on API v1, sent in the Sunset header of every
             * Basic-authenticated response. Announcement only: Basic auth keeps working until its code is removed.
             */
            'basic_auth_sunset' => env('API_BASIC_AUTH_SUNSET', '2027-06-01'),

            /** Lifetime of a personal access token, in days */
            'personal_access_token_lifetime_days' => 365,

            /** Lifetime of an access token issued through the authorization code flow, in minutes */
            'access_token_lifetime_minutes' => 60,

            /** Lifetime of a refresh token, in days */
            'refresh_token_lifetime_days' => 30,
        ],

        'mcp' => [
            /** Requests per minute a single user may send to the MCP endpoint, whatever the tool */
            'requests_per_minute' => 120,

            /** Dynamic client registrations (POST /oauth/register) per hour, per IP address */
            'client_registrations_per_hour' => 20,

            /** Routes a single user may create through the MCP server per hour */
            'create_route_per_hour' => 30,

            /** Routes a single user may delete through the MCP server per hour */
            'delete_route_per_hour' => 30,

            /** Pull edits (add, reorder, remove, ...) a single user may make through the MCP server per hour */
            'edit_pull_per_hour' => 600,

            /** How many of the nearest packs get_dungeon_packs lists as each pack's neighbours */
            'pack_neighbour_count' => 4,

            /** Routes per page of list_my_routes */
            'routes_per_page' => 25,

            /** NPCs per page of list_dungeon_npcs */
            'npcs_per_page' => 50,
        ],

        'dungeon_route' => [
            'thumbnail' => [
                /**
                 * Per-variant render settings. Each variant is a self-contained set of render
                 * dimensions, so adding a new variant is a matter of data instead of branching code.
                 */
                'variants' => [
                    /** The standard small thumbnail shown in route cards and lists. */
                    'standard' => [
                        'viewport_width'  => 768,
                        'viewport_height' => 512,
                        'image_width'     => 384,
                        'image_height'    => 256,
                        'zoom_level'      => 1,
                        'quality'         => 90,
                        /**
                         * The killzone-path (pull-connection) lines are multiplied by this when rendering
                         * the miniature, so it still reads as a route shape (they'd otherwise be too thin
                         * to see). Null means no thickening.
                         */
                        'kill_zone_path_weight_multiplier' => 3,
                    ],
                    /**
                     * Larger "hero" variant, generated for the top routes only (weekly + top community routes).
                     * Used for the wide, full-width hero band on the discovery page where the small 768x512
                     * render looks stretched. Rendered (and stored) at full size - no downscale. Uses a higher
                     * zoom so the route fills the wide frame instead of being letterboxed, and keeps the normal
                     * (thin) pull-line width since the render is large.
                     */
                    'hero' => [
                        'viewport_width'                   => 1600,
                        'viewport_height'                  => 640,
                        'image_width'                      => 1600,
                        'image_height'                     => 640,
                        'zoom_level'                       => 2.1,
                        'quality'                          => 90,
                        'kill_zone_path_weight_multiplier' => null,
                    ],
                    /**
                     * Custom API-requested renders (viewport/image dimensions come from the request instead
                     * of this config), so only the values still shared with the standard variant live here.
                     * Keep `kill_zone_path_weight_multiplier` in sync with the `standard` variant above -
                     * it is a separate value, not a live reference, so it does not update automatically.
                     */
                    'custom' => [
                        'kill_zone_path_weight_multiplier' => 3,
                    ],
                    /**
                     * Same render dimensions as `standard`, but used only on the front page's "popular this
                     * week" route cards. `standard`'s x3 line weight is tuned to still read as a route shape
                     * at the Find Routes page's small size, but on the front page it just looks thick - this
                     * multiplier sits between `hero` (unmultiplied, but rendered much larger) and `standard`.
                     * Generated alongside the hero variant (thumbnail:ensureheroes), since the front page's
                     * top route per dungeon is already a subset of the routes shown as heroes.
                     */
                    'front_page' => [
                        'viewport_width'                   => 768,
                        'viewport_height'                  => 512,
                        'image_width'                      => 384,
                        'image_height'                     => 256,
                        'zoom_level'                       => 1,
                        'quality'                          => 90,
                        'kill_zone_path_weight_multiplier' => 1.5,
                    ],
                ],
                /** I observed it to be about 8 but with settings it may be longer, so 10 to be safe. */
                'estimated_generation_time_seconds' => 10,
                'expiration_time_seconds'           => 86400,
            ],
        ],
    ],

    'raider_io' => [
        'team_id'            => 2136,
        'combat_log_polling' => [
            // Widened from 1 to 7 (#4035): between seasons there's typically a week with no M+ runs
            // completed at all, and a 1-day window then finds nothing to poll. 7 days still finds
            // last week's runs once M+ activity resumes, so this survives every future season gap
            // too, not just the current one.
            'completed_at_window_days' => (int)env('COMBAT_LOG_POLLING_COMPLETED_AT_WINDOW_DAYS', 7),
            // 100 is the ceiling the search API allows an ordinary caller; it answers 400 to
            // anything above it, which the retry then spends three attempts on before giving up.
            'limit'        => (int)env('COMBAT_LOG_POLLING_LIMIT', 100),
            'download_url' => env('COMBAT_LOG_POLLING_DOWNLOAD_URL'),

            // How long a run whose first attempt hit a Raider.IO 5xx/401/403 waits before the poll may
            // re-dispatch it, once. Short enough that the run still shows up in the next hourly poll's
            // completedAt-sorted search results, which is the only place the poll finds it again.
            'transient_failure_retry_delay_minutes' => (int)env('COMBAT_LOG_POLLING_TRANSIENT_FAILURE_RETRY_DELAY_MINUTES', 30),

            // When an hour of polling is bad enough to be worth waking someone for (#4173). A run
            // that yields no data costs nothing on its own - it is blacklisted and the budget it
            // consumed is given back - so both a meaningful volume and a meaningful share of the
            // hour's runs have to fail before combatlog:reportpollinghealth reports at error level.
            // The defaults sit well above the observed steady state: #3918 measured the two biggest
            // failure clusters on staging at roughly one an hour each, so 25 of them across the
            // window is an order of magnitude more than a normal day produces.
            'health' => [
                'window_hours'     => (int)env('COMBAT_LOG_POLLING_HEALTH_WINDOW_HOURS', 3),
                'min_failures'     => (int)env('COMBAT_LOG_POLLING_HEALTH_MIN_FAILURES', 25),
                'min_failure_rate' => (float)env('COMBAT_LOG_POLLING_HEALTH_MIN_FAILURE_RATE', 0.5),

                // How many consecutive polls the top band may find runs available and dispatch none
                // of them before that is reported. A handful is normal - the band legitimately has
                // nothing to do in an hour where no new top run appeared - but it is polled hourly
                // and exempt from every budget, so half a day of it means its runs are not reaching
                // us at all rather than that there were none worth taking.
                'top_band_idle_polls' => (int)env('COMBAT_LOG_POLLING_HEALTH_TOP_BAND_IDLE_POLLS', 12),
            ],

            // Runs are polled in key level bands so that what we parse covers the whole spectrum
            // instead of the (by far most populous) 10-16 range. One band is polled per hour.
            'bands' => [
                'level_min'         => (int)env('COMBAT_LOG_POLLING_BAND_LEVEL_MIN', 2),
                'width'             => (int)env('COMBAT_LOG_POLLING_BAND_WIDTH', 5),
                'default_threshold' => (int)env('COMBAT_LOG_POLLING_BAND_DEFAULT_THRESHOLD', 60),
            ],

            // The highest keys of a season are always parsed, bypassing the band budgets
            // entirely - those are the runs where players have it all figured out.
            'top_band' => [
                'levels_below_max'    => (int)env('COMBAT_LOG_POLLING_TOP_BAND_LEVELS_BELOW_MAX', 2),
                'min_runs_for_level'  => (int)env('COMBAT_LOG_POLLING_TOP_BAND_MIN_RUNS_FOR_LEVEL', 25),
                'probe_window_days'   => (int)env('COMBAT_LOG_POLLING_TOP_BAND_PROBE_WINDOW_DAYS', 7),
                'probe_level_ceiling' => (int)env('COMBAT_LOG_POLLING_TOP_BAND_PROBE_LEVEL_CEILING', 40),

                // Kept below the hourly schedule of combatlog:pollruns so the max key level is
                // re-probed on every run. At the start of a season everyone starts at the minimum
                // key level and climbs over the following days; a max cached for longer pins the
                // top band's floor near the bottom, and the top band is dispatched without
                // consulting any budget - so it would parse every run of the season.
                'max_key_level_cache_minutes' => (int)env('COMBAT_LOG_POLLING_TOP_BAND_MAX_KEY_LEVEL_CACHE_MINUTES', 50),

                // How many pages of the top band's result set one invocation may walk before giving
                // up for the hour. The top band queries every dungeon at once over the whole
                // completed_at window, so its result set runs to thousands of runs across dozens of
                // pages while page one holds only the newest `limit` of them - all long since
                // parsed once the band has been polled hourly for a day. Paging stops at the first
                // page that dispatches something, so the extra calls are only spent on an hour that
                // would otherwise have dispatched nothing at all. The cap is what keeps that
                // bounded: the top band consults no budget, so every run it finds is parsed.
                // `max_pages * limit` must stay under 10000 - the search API pages with a plain
                // offset into the search index, which refuses to reach past that.
                'max_pages' => (int)env('COMBAT_LOG_POLLING_TOP_BAND_MAX_PAGES', 5),
            ],
        ],
        'weekly_route' => [
            'url'  => 'https://raider.io/weekly-routes',
            'tags' => [
                'pug_friendly' => env('WEEKLY_ROUTE_TAG_PUG_FRIENDLY', 'pug-friendly-route'),
                'expert'       => env('WEEKLY_ROUTE_TAG_EXPERT', 'expert-route'),
                'title'        => env('WEEKLY_ROUTE_TAG_TITLE', 'title-route'),
            ],
        ],
    ],

    'npc' => [
        /**
         * NPCs whose seeded data is hand-curated and must never be replaced by an automated source. Honoured by two
         * paths, with different breadth: MDTMappingImportService skips the NPC's data entirely (health, display id,
         * encounter id, ...), while combatlog:extractnpchealth skips only its npc_healths row - even with --overwrite -
         * and reports it as "curated".
         *
         * @var array<int, int>
         */
        'curated_npc_data_npc_ids' => [
            // Priory of the Sacred Flame - 3 mini bosses where MDT has high health values - they mess up auto map sizing based on health
            211289,
            211290,
            211291,
            // Murder Row - Infernal, stored at 2.7M while it has ~205M in game: a 200M trash mob breaks the
            // health-based enemy sizing on the map (Wotuu, #4207)
            238414,
            // King's Rest - Minion of Zul, a gimmick mob that carries a shield and deliberately low health. Combat
            // logs show a flat 24 max HP that does not scale with the key level at all, so no base health can be
            // derived from them (Wotuu, #4208) - the seeded value stands.
            133943,
            138493,
        ],
    ],

    'mdt' => [
        'version' => 'v6.3.37',

        /**
         * How long the signed MDT export url minted at page render stays valid. Deliberately
         * generous: a user who leaves a route tab open all day and only then hits Copy MDT must
         * still get their string. The gate's value is that the url has to come from a page render
         * at all, not that the window is narrow.
         */
        'export_url_expiry_hours' => 24,
    ],

    'combat_log_route_regeneration' => [
        'user'     => env('COMBAT_LOG_ROUTE_REGENERATION_USER'),
        'password' => env('COMBAT_LOG_ROUTE_REGENERATION_PASSWORD'),
    ],

    'combat_log_staleness' => [
        /** The number of days without a new observation before an NPC characteristic or spell property is considered stale and removed. */
        'observation_window_days' => (int)env('COMBAT_LOG_STALENESS_OBSERVATION_WINDOW_DAYS', 3),

        /**
         * The number of distinct data-days of observation history that are retained before older
         * observation rows are pruned. This is deliberately far larger than the staleness window:
         * the retained history is what any future observation-density analysis has to work with,
         * while `observation_window_days` alone decides when a fact expires (#4356).
         *
         * Must be at least `observation_window_days + 2` - pruning observations that the staleness
         * sweep still needs would make every fact look stale. The sweep clamps it to that minimum
         * rather than trusting the configured value.
         */
        'observation_retention_days' => (int)env('COMBAT_LOG_STALENESS_OBSERVATION_RETENTION_DAYS', 30),

        /**
         * Whether compendium activity events (a property or characteristic gained or lost) are gated on the fact's
         * observation density. When off, every add and every expiry writes an event.
         */
        'event_density_gate_enabled' => (bool)env('COMBAT_LOG_STALENESS_EVENT_DENSITY_GATE_ENABLED', true),

        /**
         * The fewest distinct data-days a spell or NPC must have been observed on (with any fact) before the loss of
         * one of its facts, or the return of one, is reported. Below this there is too little history to tell a real
         * change from sampling.
         */
        'event_min_subject_days' => (int)env('COMBAT_LOG_STALENESS_EVENT_MIN_SUBJECT_DAYS', 7),

        /**
         * The fewest distinct data-days a spell or NPC must have been observed on before a fact that is new to it is
         * reported. One day is enough to tell a discovery from the bulk first sighting of the subject itself: a season
         * opening observes every NPC and spell for the first time at once, and reporting that is tens of thousands of
         * events nobody reads.
         */
        'event_min_new_fact_subject_days' => (int)env('COMBAT_LOG_STALENESS_EVENT_MIN_NEW_FACT_SUBJECT_DAYS', 1),

        /**
         * The share of its subject's observed days a fact must have been seen on for its loss, or its return, to be
         * reported. Measured on production as a U-shaped split: most facts sit near 1.0, the rest near 0.
         */
        'event_min_fact_ratio' => (float)env('COMBAT_LOG_STALENESS_EVENT_MIN_FACT_RATIO', 0.5),
    ],

    'combat_log_worth_observations' => [
        /**
         * The number of days the raw per-NPC and per-pull observations of combat_log_npc_worth_observations and
         * combat_log_pull_observations are kept. They are derived from combat logs only, so a pruned observation
         * cannot be recreated without re-ingesting the log.
         */
        'retention_days' => (int)env('COMBAT_LOG_WORTH_OBSERVATIONS_RETENTION_DAYS', 60),

        /**
         * How combatlog:buildnpcworthmetrics sums the observations into npc_worth_metrics rows.
         */
        'metrics' => [
            /**
             * The lowest key level of every key level bracket, ascending. A bracket ends where the next one starts;
             * the last one is open-ended. Runs below the first bracket, or without a key level, are left out.
             * 10-16, 17-20 and 21+ are the bands route makers plan their routes for.
             */
            'key_level_brackets' => [2, 10, 17, 21],

            /** The runs of the dungeon a bracket needs before the NPC Compendium shows its numbers. */
            'min_runs' => (int)env('COMBAT_LOG_WORTH_METRICS_MIN_RUNS', 5),

            'score' => [
                /** The runs of a bracket that must have killed the NPC before it gets a score there. */
                'min_runs_killed' => (int)env('COMBAT_LOG_WORTH_SCORE_MIN_RUNS_KILLED', 3),

                /**
                 * The runs of a bracket that must have met the NPC before its player deaths count towards its score.
                 * Deaths are sparse: 24 researched runs held at most 6 for any NPC, all from one run.
                 */
                'min_runs_seen_for_deaths' => (int)env('COMBAT_LOG_WORTH_SCORE_MIN_RUNS_SEEN_FOR_DEATHS', 20),
            ],
        ],
    ],

    /**
     * Take the facts of the extractors rust/ingest ports from the Rust `ingest facts` subprocess instead of from the PHP
     * extractors per line. The app-aws and app-worker-aws images build the binary at the default binary_path; locally
     * rust/build-musl.sh builds it there. A missing or failing binary falls back to PHP per file.
     */
    'combat_log_facts_subprocess' => [
        'enabled'         => (bool)env('COMBAT_LOG_FACTS_SUBPROCESS', false),
        'binary_path'     => env('COMBAT_LOG_INGEST_BINARY_PATH') ?: base_path('rust/target/x86_64-unknown-linux-musl/release/ingest'),
        'timeout_seconds' => (int)env('COMBAT_LOG_INGEST_TIMEOUT_SECONDS', 300),
        // The JSON Schemas the FactSet and the reference are validated against
        'schema_path' => base_path('rust/ingest/schema'),
    ],

    'combat_log_encounter_observations' => [
        /**
         * The number of days a raw per-encounter observation is kept. They are derived from combat logs only, so a
         * pruned observation cannot be recreated without re-ingesting the log.
         */
        'retention_days' => (int)env('COMBAT_LOG_ENCOUNTER_OBSERVATIONS_RETENTION_DAYS', 60),

        /**
         * How combatlog:buildencountermechanics turns the observations into npc_encounter_mechanics rows. Only kills
         * count, one observation per run (its latest).
         */
        'mechanics' => [
            /** How many of the most recent kills of an encounter are aggregated. */
            'run_window' => (int)env('NPC_ENCOUNTER_MECHANICS_RUN_WINDOW', 100),

            /** An encounter with fewer kills keeps the rows it has. */
            'min_runs' => (int)env('NPC_ENCOUNTER_MECHANICS_MIN_RUNS', 5),

            /** The share of the kills something must show up in to recur, and of its runs a timing must agree in. */
            'recurrence_ratio' => (float)env('NPC_ENCOUNTER_MECHANICS_RECURRENCE_RATIO', 0.6),

            /** A first time agrees with the median when it is within the larger of these two of it. */
            'first_time_tolerance_ms'    => (int)env('NPC_ENCOUNTER_MECHANICS_FIRST_TIME_TOLERANCE_MS', 5000),
            'first_time_tolerance_ratio' => (float)env('NPC_ENCOUNTER_MECHANICS_FIRST_TIME_TOLERANCE_RATIO', 0.2),

            /** When the times do not agree, a boss health % within this many points of the median does. */
            'first_health_tolerance_pct' => (float)env('NPC_ENCOUNTER_MECHANICS_FIRST_HEALTH_TOLERANCE_PCT', 7),

            /** Trash dragged into the pull is there from the start; adds first show up later than this. */
            'adds_min_first_ms' => (int)env('NPC_ENCOUNTER_MECHANICS_ADDS_MIN_FIRST_MS', 3000),

            /** A boss no-damage window starting below this health % is the kill, not an intermission. */
            'invulnerable_min_health_pct' => (float)env('NPC_ENCOUNTER_MECHANICS_INVULNERABLE_MIN_HEALTH_PCT', 2),

            /** Party movement starting earlier than this is the pull itself. */
            'movement_min_first_ms' => (int)env('NPC_ENCOUNTER_MECHANICS_MOVEMENT_MIN_FIRST_MS', 5000),

            /** A spell cast more than this many times per movement window in a typical run is a filler, not their cause. */
            'movement_max_casts_per_window' => (float)env('NPC_ENCOUNTER_MECHANICS_MOVEMENT_MAX_CASTS_PER_WINDOW', 3),

            /** An observed max HP within this share of the base health times the key level factor is affix exempt. */
            'affix_exempt_tolerance' => (float)env('NPC_ENCOUNTER_MECHANICS_AFFIX_EXEMPT_TOLERANCE', 0.02),
        ],
    ],

    /**
     * The walk graph: where players actually walked, per ui map, built from ingested combat logs. Gives walking
     * distances between enemy packs. The defaults are the values measured on 40 Blinding Vale runs.
     */
    'walk_graph' => [
        /** Grid cell size in yards. 2 and 4 yd cells gave visibly different detours; 3 yd matched real walks best. */
        'cell_size' => 3.0,

        /** A consecutive pair of position samples further apart in time than this is a gap, not a step. */
        'max_step_seconds' => 2.0,

        /** A step longer than this many yards is a teleport, blink or knockback. */
        'max_step_distance' => 15.0,

        /** A step faster than this many yards per second is a charge or another movement ability. */
        'max_speed' => 14.0,

        /** How many of the most recent runs make up a graph. Older runs' contributions are pruned. */
        'run_window' => (int)env('WALK_GRAPH_RUN_WINDOW', 50),

        /** Below this many runs the walked corridors are only partly connected and invent detours: no distances. */
        'min_runs' => (int)env('WALK_GRAPH_MIN_RUNS', 15),

        /** A pack centroid snaps to the nearest walked cell within this many yards, or has no walking distance. */
        'snap_radius' => 15.0,

        /** Pack pairs further apart than this in a straight line get no walking distance. */
        'max_pair_distance' => 150.0,

        /** Walking distances are searched up to this many yards; a longer detour gets no walking distance. */
        'max_walk_distance' => 600.0,

        /** The cost in yards of taking a floor switch between two linked markers, on top of the walk to it. */
        'floor_switch_cost' => 0.0,

        /** A walk more than this many times the straight line is distrusted, and the straight line is used instead. */
        'max_detour_ratio' => 2.0,

        /** A straight line on a floor with a walk graph costs its length times this, for ground nobody walked. */
        'straight_line_penalty' => 1.2,

        /** How the walked cells become the walkable area outline shown to users, in cells. */
        'area' => [
            /** How far the area reaches beyond the cells players walked through. */
            'grow_cells' => 2,

            /** Gaps between walked paths up to twice this wide are filled in. */
            'close_cells' => 2,

            /** Islands and holes smaller than this many cells are dropped and filled in. */
            'min_region_cells' => 30,

            /** Outline corners within this distance of a straight line are dropped. */
            'simplify_tolerance' => 0.75,

            /** Rounds the outline's corners off; each iteration doubles its points. */
            'smooth_iterations' => 2,
        ],

        /** Which packs can be walked to without pulling another enemy on the way. */
        'aggro' => [
            /** Yards around a standing enemy, and around every point of its patrol, that pull it when walked into. */
            'radius' => (float)env('WALK_GRAPH_AGGRO_RADIUS', 20.0),

            /** A walk around standing enemies that is more than this many times the direct walk does not count. */
            'max_detour_ratio' => 2.5,

            /** A walk around standing enemies at most this many yards longer than the direct walk is no detour. */
            'min_detour' => 10.0,
        ],

        /** The deployment `walkgraph:import` downloads the graphs from, through its `api/v1/walkgraphs` export. */
        'import_url' => env('WALK_GRAPH_IMPORT_URL') ?: (env('KSG_REMOTE_PRODUCTION_URL') ?: 'https://keystone.guru'),

        /**
         * The file holding the `Authorization` header value `walkgraph:import` sends, e.g. `Bearer <token>`. A bare
         * `user:password` line is sent as HTTP Basic auth. A leading `~/` is the home directory of the user running
         * the command, which inside the app container is not the host user's home: there, pipe the host file in with
         * `walkgraph:import --credentials-stdin` instead.
         */
        'import_credentials_path' => env('WALK_GRAPH_IMPORT_CREDENTIALS_PATH') ?: '~/.config/keystone-guru/combatlog-production-basic-auth',
    ],

    'trusted_proxies' => [
        /**
         * CIDRs of the hop directly in front of the application, trusted in addition to CloudFlare's
         * published ranges so the X-Forwarded-For chain is walked all the way back to the visitor.
         *
         * In production the connecting peer is the ALB, not CloudFlare, so without these the peer is
         * untrusted, the chain is never walked, and $request->ip() returns the load balancer ENI -
         * collapsing every anonymous visitor into one bucket for rate limiting and IP bans (#4536).
         *
         * This is the VPC CIDR block declared in keystoneguru-infra `cdk/bin/cdk.ts` (NetworkStack
         * `cidrBlock`), not an AWS-published range: the ALB's ENIs draw their addresses from our own
         * VPC subnets, which are carved out of it. Naming the whole VPC rather than the individual
         * public subnets means adding an availability zone or re-slicing the subnets cannot silently
         * revert IP resolution to the ENI address. It stays exact because the application's security
         * group only accepts ingress from the load balancer's security group, so the ALB is the only
         * peer that can ever connect.
         *
         * @var array<int, string>
         */
        'vpc_cidrs' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string)env('TRUSTED_PROXY_VPC_CIDRS', '172.41.0.0/16')),
        ))),

        /**
         * CloudFlare's ranges as published on https://www.cloudflare.com/ips/, used for as long as the live list
         * cannot be fetched. The load balancer in keystoneguru-infra only accepts traffic from the same list
         * (`cdk/lib/cloudflare-ips.ts`), so a range that is added there belongs here too.
         *
         * @var array{v4: array<int, string>, v6: array<int, string>}
         */
        'cloudflare_fallback_ranges' => [
            'v4' => [
                '173.245.48.0/20',
                '103.21.244.0/22',
                '103.22.200.0/22',
                '103.31.4.0/22',
                '141.101.64.0/18',
                '108.162.192.0/18',
                '190.93.240.0/20',
                '188.114.96.0/20',
                '197.234.240.0/22',
                '198.41.128.0/17',
                '162.158.0.0/15',
                '104.16.0.0/13',
                '104.24.0.0/14',
                '172.64.0.0/13',
                '131.0.72.0/22',
            ],
            'v6' => [
                '2400:cb00::/32',
                '2606:4700::/32',
                '2803:f800::/32',
                '2405:b500::/32',
                '2405:8100::/32',
                '2a06:98c0::/29',
                '2c0f:f248::/32',
            ],
        ],
    ],
];
