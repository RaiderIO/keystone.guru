<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => 'Pull %d',
                    'raid_markers' => 'Raid markers',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'Unable to find MDT equivalent for Keystone.guru enemy with NPC %s (enemy_id: %d, npc_id: %d).',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => 'This indicates that your route kills an enemy of which its NPC is known to MDT, but Keystone.guru hasn\'t coupled that enemy to an MDT equivalent yet (or it does not exist in MDT).',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => 'This pull has been removed since all selected enemies could not be found in MDT, resulting in an otherwise empty pull.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => 'Unable to find MDT equivalent for the enemy with a %s raid marker (npc_id: %s).',
                'unable_to_place_kill_zone_spells_note'             => 'The spells assigned to this pull were not exported: they are exported as an MDT note next to the pull, but this pull has no enemies or kill area to place that note at.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => 'Awakened Obelisks',
                    'pulls'             => 'Pulls',
                    'notes'             => 'Notes',
                    'arrows'            => 'Arrows',
                    'lines'             => 'Lines',
                    'brushlines'        => 'Lines',
                    'paths'             => 'Paths',
                    'pull'              => 'Pull %d',
                    'object'            => 'Object %d',
                    'raid_markers'      => 'Raid markers',
                    'map_texts'         => 'Texts on the map',
                    'mdt_string'        => 'MDT string',
                ],
                'mdt_string_pasted_twice'                              => 'This MDT string looks like it was pasted twice. Only the first route in it is imported.',
                'mdt_string_pasted_twice_details'                      => 'If that is not the route you meant, clear the box and paste the string from MDT once.',
                'object_out_of_bounds'                                 => 'Unable to place comment: could not place comment ":comment" object is out of bounds.',
                'line_out_of_bounds'                                   => 'Unable to place line: every point of it is out of bounds.',
                'arrow_out_of_bounds'                                  => 'Unable to place arrow: every point of it is out of bounds.',
                'line_too_long'                                        => 'Unable to import a line: it has more points than Keystone.guru can store for one line.',
                'map_texts_left_out'                                   => '{1} Left out :count text on the map: it has no readable text, or no place on this map.|[2,*] Left out :count texts on the map: they have no readable text, or no place on this map.',
                'map_texts_shortened'                                  => '{1} Shortened :count text on the map to the maximum of :max characters.|[2,*] Shortened :count texts on the map to the maximum of :max characters.',
                'map_texts_over_limit'                                 => '{1} Left out :count text on the map: a route can hold :limit of them.|[2,*] Left out :count texts on the map: a route can hold :limit of them.',
                'limit_reached_pulls'                                  => 'Unable to import route: more than the max of :limit pulls.',
                'limit_reached_brushlines'                             => 'Unable to import route: more than the max of :limit lines.',
                'limit_reached_paths'                                  => 'Unable to import route: more than the max of :limit paths.',
                'limit_reached_arrows'                                 => 'Unable to import route: more than the max of :limit arrows.',
                'limit_reached_notes'                                  => 'Unable to import route: more than the max of :limit notes.',
                'unable_to_find_floor_for_object'                      => 'Unable to find Keystone.guru floor that matches MDT floor ID %d.',
                'unable_to_find_floor_for_object_details'              => 'This indicates that MDT has a floor that Keystone.guru does not have.',
                'unable_to_find_mdt_enemy_for_clone_index'             => 'Unable to find MDT enemy for clone index %s and npc index %s.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => 'This indicates MDT has mapped an enemy that is not known in Keystone.guru yet.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'Unable to find Keystone.guru equivalent for MDT enemy %s with NPC %s (id: %s).',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => 'This indicates that your route kills an enemy of which its NPC is known to Keystone.guru, but Keystone.guru doesn\'t have that enemy mapped yet.',
                'unable_to_find_awakened_enemy_for_final_boss'         => 'Unable to find Awakened Enemy %s (%s) at the final boss in %s.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => 'This indicates Keystone.guru has a mapping error that will need to be corrected. Send the above warning to me and I\'ll correct it.',
                'unable_to_find_enemies_pull_skipped'                  => 'Failure to find enemies resulted in a pull being skipped.',
                'unable_to_find_enemies_pull_skipped_details'          => 'This may indicate MDT recently had an update that is not integrated in Keystone.guru yet.',
                'unable_to_find_awakened_obelisks'                     => 'Cannot find Awakened Obelisks for your dungeon/week combination. Your Awakened Obelisk skips will not be imported.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'Unable to import Awakened Obelisk :name, it is on a different floor than the Obelisk itself. Keystone.guru does not support this at this time.',
                'unable_to_find_awakened_obelisk_enemy'                => 'Unable to import Awakened Obelisk :name, its enemy could not be resolved on your dungeon/week combination.',
                'unable_to_decode_mdt_import_string'                   => 'Unable to decode MDT import string',
                'unable_to_validate_mdt_import_string'                 => 'Unable to validate MDT import string',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => 'All dungeons',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => 'An MDT string cannot be imported into a draft. Import it into the route this draft belongs to instead.',
            'mdt_import_route_is_sandbox'   => 'An MDT string cannot be imported into a temporary route. Save the route first, or import the string as a new route.',
            'mdt_import_pending_draft'      => 'This route already has a draft. Discard it to import the MDT string, or apply or discard the draft first.',
            'mdt_import_draft_changed'      => 'This route\'s draft was replaced after you chose to discard it, so nothing was changed. Reload the page to review the current draft before importing again.',
            'mdt_import_other_dungeon'      => 'This MDT string is for :stringDungeon, but this route is for :routeDungeon. Import a string for :routeDungeon instead.',
            'mdt_import_string_has_errors'  => 'This MDT string cannot be imported: :errors Nothing was changed.',
            'mdt_import_other_game_version' => 'This MDT string could not be matched to the game version of this route, so nothing was changed.',
            'mdt_import_outdated_mapping'   => 'This MDT string was made with an outdated version of Mythic Dungeon Tools. Import it into an up-to-date Mythic Dungeon Tools, fix the route there and export it again.',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => 'Unable to verify combat log: :error',
            'processing_error' => 'Unable to process combat log: :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'NPC not mapped',
                'no_enemy_in_range'    => 'No enemy in range',
                'enemies_exhausted'    => 'More in game than mapped',
                'wrong_floor_artifact' => 'Probably a wrong-floor artifact',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc is not in this mapping version at all, yet it was engaged :count times across :routes routes here. Add it (or its pack) at this location.',
                'no_enemy_in_range'    => 'The nearest mapped :npc (enemy :enemy_id) is :distance yd away, beyond the :range yd engagement range. A pack of :npc is probably missing here, or mapped in the wrong place.',
                'enemies_exhausted'    => ':enemies mapped :npc within range, but routes still fail here about :avg times each - the game probably has more :npc in this pack than the mapping does.',
                'wrong_floor_artifact' => 'No :npc in range on this floor, but there is one within :distance yd on another floor. The recorded floor is inferred from the previous npc in the log, so this is most likely that inference - verify before changing the mapping.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => 'Mapped in the wrong place',
                'converged' => 'Runs to the group before logged',
                'scatter'   => 'Scattered',
            ],
            'subject' => [
                'pack'  => 'pack :group (id :pack_id)',
                'enemy' => 'enemy :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => 'Engaged :distance yd from where :subject is mapped, in :routes routes (:share% of all), always in the same direction and keeping its shape. Move :subject to where it is engaged.',
                'displaced_shape_unknown' => 'Engaged :distance yd from where :subject is mapped, in :routes routes (:share% of all), always in the same direction. Too few of its enemies were matched to tell whether it kept its shape or bunched up, so check which it is before moving :subject to where it is engaged.',
                'converged'               => 'Engaged :distance yd from where :subject is mapped, in :routes routes (:share% of all), but bunched up (shape ratio :ratio): it runs to the group before its first logged event, so this is where the group fights. Leave the mapping alone.',
                'scatter'                 => 'Engaged :distance yd from where :subject is mapped on average, in :routes routes, but in every direction (consistency :consistency). Body pulls or patrols - nothing to move.',
            ],
        ],
    ],
    'team' => [
        'assigned_route' => [
            'gone'                    => 'Somebody else changed or removed this assigned route in the meantime. Reload the page to see the routes of your team.',
            'continuation_incomplete' => 'Your copy for this season is made, but it cannot be published yet: it misses enemies that have to be killed. Complete the copy, then use it here.',
        ],
        'lineup' => [
            'outdated'       => 'Somebody else changed this lineup in the meantime. Close this and edit it again to start from what they saved.',
            'limit_reached'  => 'A team can have up to :max lineups. Delete one you no longer use to make room.',
            'order_outdated' => 'Somebody else added or deleted a lineup in the meantime. The list is up to date now, so you can order it again.',
        ],
    ],

];
