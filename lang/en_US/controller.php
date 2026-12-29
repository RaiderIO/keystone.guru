<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'MDT string parsing failed. Did you really paste an MDT string?',
            'mdt_string_format_not_recognized' => 'The MDT string format was not recognized.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser not installed.',
            'invalid_mdt_string'               => 'Invalid MDT string',
            'invalid_mdt_string_exception'     => 'Invalid MDT string: %s',
            'mdt_importer_not_configured'      => 'MDT importer is not configured properly. Please contact the admin about this issue.',
        ],
        'flash' => [
            'notification_sent'                      => 'Notification sent successfully',
            'notification_retracted'                 => 'Notification retracted successfully',
            'banned_ip_address_added'                => 'IP address banned successfully',
            'banned_ip_address_removed'              => 'Ban removed successfully',
            'patreon_manual_grant_revoked'           => 'Revoked the manual Patreon grant of :user',
            'patreon_manual_grant_nothing_to_revoke' => ':user has no manually granted Patreon benefits to revoke',
            'message_banner_set_successfully'        => 'Message banner set successfully',
            'thumbnail_regenerate_result'            => 'Dispatched :success jobs for :total routes. :failed failed.',
            'combatlog_route_regenerate_result'      => 'Dispatched :count jobs',
            'combatlog_criteria_reset'               => 'All parsing criteria counts for today have been reset.',
            'combatlog_criteria_thresholds_updated'  => 'Parsing criteria thresholds have been updated.',
            'caches_dropped_successfully'            => 'Caches dropped successfully',
            'caches_drop_queued'                     => 'Cache drop has been queued and will run in the background',
            'exception'                              => 'Exception thrown in admin panel',
            'feature_audience_updated'               => 'Feature :feature is now set to: :audience',
            'feature_forgotten'                      => 'Feature :feature successfully forgotten',
            'mapping_version_upgrade_queued'         => 'Queued :count routes for upgrade from :version to the latest.',
            'mapping_version_upgrade_already_latest' => 'This mapping version is already the latest for its dungeon — no routes were queued.',
            'read_only_mode_disabled'                => 'Read-only mode disabled',
            'read_only_mode_enabled'                 => 'Read-only mode enabled',
            'thumbnail_generation_paused'            => 'Thumbnail generation paused - no new thumbnails will be queued or rendered',
            'thumbnail_generation_resumed'           => 'Thumbnail generation resumed',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Affix created',
            'affix_updated' => 'Affix updated',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Affix group created',
            'affixgroup_updated' => 'Affix group updated',
            'affixgroup_deleted' => 'Affix group deleted',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'This route has no stored combat log route request body.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'No combat log segments are available for this run.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'An error occurred generating your MDT string: %s',
        'mdt_generate_failed' => 'An error occurred generating your MDT string. Please try again later.',
        'mdt_generate_no_lua' => 'MDT importer is not configured properly. Please contact the admin about this issue',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'Unable to update user report',
            'unable_to_save_report'        => 'Unable to save report',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'Unable to save line',
            'unable_to_delete_brushline' => 'Unable to delete line',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'Unable to save arrow',
            'unable_to_delete_arrow' => 'Unable to delete arrow',
        ],
    ],
    'polygon' => [
        'error' => [
            'unable_to_delete_polygon' => 'Unable to delete polygon',
        ],
    ],
    'map_text' => [
        'error' => [
            'unable_to_delete_map_text' => 'Unable to delete text',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'The Compendium is not available for this game version yet.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Dungeon created',
            'dungeon_updated' => 'Dungeon updated',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'Unable to save route',
        'flash'          => [
            'route_cloned_successfully' => 'Route cloned successfully',
            'route_updated'             => 'Route updated',
            'route_created'             => 'Route created',
            'upgrade_draft_created'     => 'An upgrade draft was created. Repair it here - the original route keeps serving its old content until you apply your changes.',
            'draft_applied'             => 'The draft was applied to your route.',
            'draft_discarded'           => 'The draft was discarded. Your route was left untouched.',
            'mdt_import_draft_created'  => 'Your MDT string was imported as a draft of your route. Review it here - the route keeps serving its current content until you apply the draft.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'You have reached the maximum amount of routes you can create.',
            'no_newer_season' => 'This route cannot be continued in a newer season: its dungeon is not part of one, or you already continued it there.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Popular routes',
        'new'     => 'New',
        'season'  => [
            'popular' => '%s popular routes',
            'new'     => '%s new routes',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'No linked NPC',
        'flash'         => [
            'npc_added_successfully'   => 'Successfully added required speedrun NPC',
            'npc_deleted_successfully' => 'Successfully removed required speedrun NPC',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => 'Thank you! Your suggestion is saved and will be reviewed.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'Unable to save expansion',
            'expansion_updated'        => 'Expansion updated',
            'expansion_created'        => 'Expansion created',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'Floor not part of dungeon',
            'not_found'                  => 'Not found',
            'unexpected'                 => 'An unexpected error occurred. Please try again later.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'Unable to place the pull here - this location does not belong to any floor of this dungeon',
            'location_outside_map'            => 'Unable to place the pull here - this location is outside the map',
            'pull_no_longer_exists'           => 'This pull has been deleted in the meantime',
            'unable_to_delete_pull'           => 'Unable to delete pull',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Registered successfully. Enjoy the website!',
            'user_exists'             => 'There is already a user with username %s. Did you already register before?',
            'email_exists'            => 'There is already a user with e-mail address %s. Did you already register before?',
            'email_not_verified'      => 'Your e-mail address has not been verified yet. Please verify it with the service you signed in with (e.g. Discord) and try again.',
            'permission_denied'       => 'Unable to register - the request was denied. Please try again.',
            'read_only_mode_enabled'  => 'Read-only mode is enabled. You cannot register at this time.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'The live session is being updated right now. Please try again.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Registered successfully. Enjoy the website!',
        ],
        'legal_agreed_required' => 'You have to agree to our legal terms to register.',
        'legal_agreed_accepted' => 'You have to agree to our legal terms to register.',
    ],
    'mappingversion' => [
        'created_successfully'      => 'Added new mapping version!',
        'created_bare_successfully' => 'Added new bare mapping version!',
        'deleted_successfully'      => 'Deleted mapping version successfully',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Unknown dungeon',
        'error'           => [
            'mdt_string_parsing_failed'            => 'MDT string parsing failed. Did you really paste an MDT string?',
            'mdt_string_format_not_recognized'     => 'The MDT string format was not recognized.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser not installed.',
            'invalid_mdt_string_exception'         => 'Invalid MDT string: %s',
            'invalid_mdt_string'                   => 'Invalid MDT string',
            'mdt_importer_not_configured_properly' => 'MDT importer is not configured properly. Please contact the admin about this issue.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'Unable to save path',
            'unable_to_delete_path' => 'Unable to delete path',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Your Patreon account has successfully been unlinked.',
            'link_successful'         => 'Your Patreon has been linked successfully. Thank you!',
            'patreon_session_expired' => 'Your Patreon session has expired. Please try again.',
            'session_expired'         => 'Your session has expired. Please try again.',
            'patreon_error_occurred'  => 'An error occurred on Patreon\'s side. Please try again later.',
            'internal_error_occurred' => 'An error occurred while processing Patreon\'s response - it appears to be malformed. The error was logged and will be dealt with. Please try again later.',
            'link_cancelled'          => 'Linking your Patreon account was cancelled.',
            'email_not_verified'      => 'Your Patreon account was not linked because its e-mail address is not verified yet. Please verify your e-mail address on Patreon and try again.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Your Battle.net account has been linked, but it has no World of Warcraft characters.|{1} Your Battle.net account has been linked and :count character was read.|[2,*] Your Battle.net account has been linked and :count characters were read.',
            'unlink_successful'        => 'Your Battle.net account has been unlinked and your characters have been deleted.',
            'link_cancelled'           => 'Your Battle.net account was not linked, because you did not give permission on Battle.net. Nothing has changed.',
            'session_expired'          => 'This Battle.net link has expired or was already used. Nothing has changed. Please try again.',
            'read_only_mode_enabled'   => 'The site is in read-only mode, so your Battle.net account was not linked. Please try again later.',
            'scope_missing'            => 'Battle.net did not give permission to read your World of Warcraft characters. Nothing has changed. Please try again and leave the World of Warcraft profile permission checked.',
            'needs_relog'              => 'Battle.net refused to list your characters. Nothing has changed. Log out of Battle.net on its website, log back in and try again.',
            'region_failed'            => 'Battle.net could not list your characters in: :regions. Nothing has changed. Please try again later.',
            'characters_skipped'       => 'Some of your characters could not be read, so they were not added or updated.',
            'characters_unreadable'    => 'Battle.net returned your characters, but none of them could be read. Nothing has changed. Please try again later.',
            'battlenet_error_occurred' => 'An error occurred on Battle.net\'s side. Nothing has changed. Please try again later.',
            'public_character_saved'   => ':character is now your public character.',
            'public_character_cleared' => 'None of your characters are shown publicly.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (copy)',
        'flash'          => [
            'collection_created'             => 'Collection created',
            'collection_updated'             => 'Collection updated',
            'collection_deleted'             => 'Collection deleted',
            'max_collections_reached'        => 'You may have at most :max collections.',
            'collection_duplicated'          => 'Collection duplicated. Only you can see the copy until you change who it is visible to.',
            'collection_duplicated_left_out' => '{1} :count route was left out because it does not match the chosen season or does not fit the route limits.|[2,*] :count routes were left out because they do not match the chosen season or do not fit the route limits.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'That username is already in use.',
            'username_already_in_use'          => 'That username is already in use.',
            'profile_updated'                  => 'Profile updated',
            'unexpected_error_when_saving'     => 'An unexpected error occurred trying to save your profile',
            'privacy_settings_updated'         => 'Privacy settings updated',
            'notification_preferences_updated' => 'Notification preferences updated',
            'creator_profile_updated'          => 'Creator profile updated',
            'password_changed'                 => 'Password changed',
            'new_password_equals_old_password' => 'New password equals the old password',
            'new_passwords_do_not_match'       => 'New passwords do not match',
            'current_password_is_incorrect'    => 'Current password is incorrect',
            'tag_created_successfully'         => 'Tag created successfully',
            'tag_already_exists'               => 'This tag already exists',
            'admins_cannot_delete_themselves'  => 'Admins cannot delete themselves!',
            'account_deleted_successfully'     => 'Account deleted successfully.',
            'error_deleting_account'           => 'An error occurred. Please try again.',
            'api_token_created'                => 'API token created. Copy it now - it will not be shown again.',
            'api_token_revoked'                => 'API token revoked',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'Unable to add more ad-free giveaways. Limit reached.',
            'add_ad_free_giveaway_already_ad_free'      => 'Unable to add ad-free giveaways, user is already ad-free through their own Patreon subscription.',
            'add_ad_free_giveaway_already_has_giveaway' => 'Unable to add ad-free giveaways, user is already ad-free through an existing giveaway.',
            'remove_ad_free_giveaway_not_found'         => 'Unable to remove ad-free giveaway - user does not have any at the moment.',
            'remove_ad_free_giveaway_not_yours'         => 'Unable to remove ad-free giveaways that was not originally given by you.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Season created',
            'season_updated' => 'Season updated',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'Unable to save spell',
        ],
        'flash' => [
            'spell_updated' => 'Spell updated',
            'spell_created' => 'Spell created',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Team updated',
            'team_created'                        => 'Team created',
            'unable_to_find_team_for_invite_code' => 'Unable to find a team associated with this invite code',
            'invite_accept_success'               => 'Success! You are now a member of team %s.',
            'tag_created_successfully'            => 'Tag created successfully',
            'tag_already_exists'                  => 'This tag already exists',
            'left_team'                           => 'You left team :team.',
            'left_and_disbanded_team'             => 'You left team :team. Nobody was left in it, so it was disbanded.',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Account deleted successfully.',
            'account_deletion_error'            => 'An error occurred. Please try again.',
            'user_is_not_a_patron'              => 'This user is not a Patron.',
            'all_benefits_granted_successfully' => 'All benefits granted successfully.',
            'error_granting_all_benefits'       => 'An error occurred while trying to grant all benefits.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Dungeon route updated successfully.',
                'deleted' => 'Dungeon route deleted successfully.',
                'claimed' => 'Dungeon route claimed successfully. You are now the owner.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'All notifications marked as read',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Combat log lines stored successfully.',
            'duplicate_batch' => 'Duplicate batch sequence number, skipped.',
        ],
    ],

];
