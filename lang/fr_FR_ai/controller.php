<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'Échec de l\'analyse de la chaîne MDT. Avez-vous vraiment collé une chaîne MDT?',
            'mdt_string_format_not_recognized' => 'Le format de la chaîne MDT n\'a pas été reconnu.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser non installé.',
            'invalid_mdt_string'               => 'Chaîne MDT invalide',
            'invalid_mdt_string_exception'     => 'Chaîne MDT invalide: %s',
            'mdt_importer_not_configured'      => 'L\'importateur MDT n\'est pas configuré correctement. Veuillez contacter l\'administrateur à propos de ce problème.',
        ],
        'flash' => [
            'notification_sent'                      => 'Notification envoyée avec succès',
            'notification_retracted'                 => 'Notification retirée avec succès',
            'banned_ip_address_added'                => 'Adresse IP bannie avec succès',
            'banned_ip_address_removed'              => 'Bannissement supprimé avec succès',
            'patreon_manual_grant_revoked'           => 'Les avantages Patreon accordés manuellement à :user ont été révoqués',
            'patreon_manual_grant_nothing_to_revoke' => ':user n\'a aucun avantage Patreon accordé manuellement à révoquer',
            'message_banner_set_successfully'        => 'Bannière de message définie avec succès',
            'thumbnail_regenerate_result'            => ':success tâches envoyées pour :total itinéraires. :failed a échoué.',
            'combatlog_route_regenerate_result'      => ':count tâches lancées',
            'combatlog_criteria_reset'               => 'Tous les compteurs de critères d\'analyse pour aujourd\'hui ont été réinitialisés.',
            'combatlog_criteria_thresholds_updated'  => 'Les seuils des critères d\'analyse ont été mis à jour.',
            'caches_dropped_successfully'            => 'Caches supprimées avec succès',
            'caches_drop_queued'                     => 'La suppression du cache a été mise en file d\'attente et s\'exécutera en arrière-plan',
            'exception'                              => 'Exception lancée dans le panneau d\'administration',
            'feature_toggle_activated'               => 'La fonctionnalité :feature est maintenant activée',
            'feature_toggle_deactivated'             => 'La fonctionnalité :feature est maintenant désactivée',
            'feature_forgotten'                      => 'Fonctionnalité :feature oubliée avec succès',
            'mapping_version_upgrade_queued'         => ':count routes mises en file d\'attente pour la mise à niveau de :version vers la dernière version.',
            'mapping_version_upgrade_already_latest' => 'Cette version de mapping est déjà la plus récente pour son donjon — aucune route n\'a été mise en file d\'attente.',
            'read_only_mode_disabled'                => 'Mode lecture seule désactivé',
            'read_only_mode_enabled'                 => 'Mode lecture seule activé',
            'thumbnail_generation_paused'            => 'Génération des vignettes en pause - aucune nouvelle vignette ne sera mise en file d\'attente ni générée',
            'thumbnail_generation_resumed'           => 'Génération des vignettes reprise',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Affixe créé',
            'affix_updated' => 'Affixe mis à jour',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Groupe d\'affixes créé',
            'affixgroup_updated' => 'Groupe d\'affixes mis à jour',
            'affixgroup_deleted' => 'Groupe d\'affixes supprimé',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'Cette route ne possède aucun corps de requête de journal de combat enregistré.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'Aucun segment de journal de combat n\'est disponible pour ce run.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'Une erreur s\'est produite lors de la génération de votre chaîne MDT: %s',
        'mdt_generate_failed' => 'Une erreur s\'est produite lors de la génération de votre chaîne MDT. Veuillez réessayer plus tard.',
        'mdt_generate_no_lua' => 'L\'importateur MDT n\'est pas configuré correctement. Veuillez contacter l\'administrateur à propos de ce problème',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'Impossible de mettre à jour le rapport utilisateur',
            'unable_to_save_report'        => 'Impossible de sauvegarder le rapport',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'Impossible de sauvegarder la ligne',
            'unable_to_delete_brushline' => 'Impossible de supprimer la ligne',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'Impossible d\'enregistrer la flèche',
            'unable_to_delete_arrow' => 'Impossible de supprimer la flèche',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'Le Compendium n\'est pas encore disponible pour cette version du jeu.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Donjon créé',
            'dungeon_updated' => 'Donjon mis à jour',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'Impossible de sauvegarder l\'itinéraire',
        'flash'          => [
            'route_cloned_successfully' => 'Itinéraire cloné avec succès',
            'route_updated'             => 'Itinéraire mis à jour',
            'route_created'             => 'Itinéraire créé',
            'upgrade_draft_created'     => 'Un brouillon de mise à niveau a été créé. Réparez-le ici : la route d\'origine continue d\'afficher son ancien contenu jusqu\'à ce que vous appliquiez vos modifications.',
            'draft_applied'             => 'Le brouillon a été appliqué à votre route.',
            'draft_discarded'           => 'Le brouillon a été abandonné. Votre route n\'a pas été modifiée.',
            'mdt_import_draft_created'  => 'Votre chaîne MDT a été importée comme brouillon de votre route. Examinez-le ici : la route continue d\'afficher son contenu actuel jusqu\'à ce que vous appliquiez le brouillon.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'Vous avez atteint le nombre maximal d\'itinéraires que vous pouvez créer.',
            'no_newer_season' => 'Cet itinéraire ne peut pas être poursuivi dans une saison plus récente : son donjon ne fait partie d\'aucune, ou vous l\'y avez déjà poursuivi.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Itinéraires populaires',
        'new'     => 'Nouveau',
        'season'  => [
            'popular' => '%s itinéraires populaires',
            'new'     => '%s nouveaux itinéraires',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'Aucun PNJ lié',
        'flash'         => [
            'npc_added_successfully'   => 'PNJ ajouté avec succès',
            'npc_deleted_successfully' => 'PNJ supprimé avec succès',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => 'Merci ! Votre suggestion a été enregistrée et sera examinée.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'Impossible de sauvegarder l\'extension',
            'expansion_updated'        => 'Extension mise à jour',
            'expansion_created'        => 'Extension créée',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'Étage non inclus dans le donjon',
            'not_found'                  => 'Non trouvé',
            'unexpected'                 => 'Une erreur inattendue s\'est produite. Veuillez réessayer plus tard.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'Impossible de placer le pull ici - cet emplacement n\'appartient à aucun étage de ce donjon',
            'location_outside_map'            => 'Impossible de placer le pull ici - cet emplacement est en dehors de la carte',
            'unable_to_delete_pull'           => 'Impossible de supprimer le pull',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Inscription réussie. Profitez du site!',
            'user_exists'             => 'Il y a déjà un utilisateur avec le nom d\'utilisateur %s. Vous êtes-vous déjà inscrit auparavant?',
            'email_exists'            => 'Il y a déjà un utilisateur avec l\'adresse e-mail %s. Vous êtes-vous déjà inscrit auparavant?',
            'email_not_verified'      => 'Votre adresse e-mail n\'a pas encore été vérifiée. Veuillez la vérifier auprès du service avec lequel vous vous êtes connecté (par ex. Discord), puis réessayez.',
            'permission_denied'       => 'Impossible de s\'inscrire - la demande a été refusée. Veuillez réessayer.',
            'read_only_mode_enabled'  => 'Le mode lecture seule est activé. Vous ne pouvez pas vous inscrire pour le moment.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'La session en direct est en cours de mise à jour. Veuillez réessayer.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Inscription réussie. Profitez du site!',
        ],
        'legal_agreed_required' => 'Vous devez accepter nos conditions légales pour vous inscrire.',
        'legal_agreed_accepted' => 'Vous devez accepter nos conditions légales pour vous inscrire.',
    ],
    'mappingversion' => [
        'created_successfully'      => 'Nouvelle version de cartographie ajoutée!',
        'created_bare_successfully' => 'Nouvelle version de cartographie ajoutée!',
        'deleted_successfully'      => 'Version de cartographie supprimée avec succès',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Donjon inconnu',
        'error'           => [
            'mdt_string_parsing_failed'            => 'L\'analyse de la chaîne MDT a échoué. Avez-vous vraiment collé une chaîne MDT?',
            'mdt_string_format_not_recognized'     => 'Le format de la chaîne MDT n\'a pas été reconnu.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser non installé.',
            'invalid_mdt_string_exception'         => 'Chaîne MDT invalide : %s',
            'invalid_mdt_string'                   => 'Chaîne MDT invalide',
            'mdt_importer_not_configured_properly' => 'L\'importateur MDT n\'est pas configuré correctement. Veuillez contacter l\'administrateur à propos de ce problème.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'Impossible de sauvegarder le chemin',
            'unable_to_delete_path' => 'Impossible de supprimer le chemin',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Votre compte Patreon a été dissocié avec succès.',
            'link_successful'         => 'Votre compte Patreon a été lié avec succès. Merci!',
            'patreon_session_expired' => 'Votre session Patreon a expiré. Veuillez réessayer.',
            'session_expired'         => 'Votre session a expiré. Veuillez réessayer.',
            'patreon_error_occurred'  => 'Une erreur s\'est produite du côté de Patreon. Veuillez réessayer plus tard.',
            'internal_error_occurred' => 'Une erreur s\'est produite lors du traitement de la réponse de Patreon - elle semble être mal formée. L\'erreur a été enregistrée et sera traitée. Veuillez réessayer plus tard.',
            'link_cancelled'          => 'La liaison de votre compte Patreon a été annulée.',
            'email_not_verified'      => 'Votre compte Patreon n\'a pas été lié, car son adresse e-mail n\'est pas encore vérifiée. Veuillez vérifier votre adresse e-mail sur Patreon, puis réessayez.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Votre compte Battle.net a été lié, mais il ne contient aucun personnage World of Warcraft.|{1} Votre compte Battle.net a été lié et :count personnage a été lu.|[2,*] Votre compte Battle.net a été lié et :count personnages ont été lus.',
            'unlink_successful'        => 'Votre compte Battle.net a été dissocié et vos personnages ont été supprimés.',
            'link_cancelled'           => 'Votre compte Battle.net n\'a pas été lié, car vous n\'avez pas donné votre autorisation sur Battle.net. Rien n\'a changé.',
            'session_expired'          => 'Cette liaison Battle.net a expiré ou a déjà été utilisée. Rien n\'a changé. Veuillez réessayer.',
            'read_only_mode_enabled'   => 'Le site est en mode lecture seule, votre compte Battle.net n\'a donc pas été lié. Veuillez réessayer plus tard.',
            'scope_missing'            => 'Battle.net n\'a pas donné l\'autorisation de lire vos personnages World of Warcraft. Rien n\'a changé. Veuillez réessayer en laissant cochée l\'autorisation concernant le profil World of Warcraft.',
            'needs_relog'              => 'Battle.net a refusé de fournir la liste de vos personnages. Rien n\'a changé. Déconnectez-vous du site de Battle.net, reconnectez-vous, puis réessayez.',
            'region_failed'            => 'Battle.net n\'a pas pu fournir la liste de vos personnages dans les régions suivantes : :regions. Rien n\'a changé. Veuillez réessayer plus tard.',
            'characters_skipped'       => 'Certains de vos personnages n\'ont pas pu être lus et n\'ont donc été ni ajoutés ni mis à jour.',
            'characters_unreadable'    => 'Battle.net a renvoyé vos personnages, mais aucun n\'a pu être lu. Rien n\'a changé. Veuillez réessayer plus tard.',
            'battlenet_error_occurred' => 'Une erreur s\'est produite du côté de Battle.net. Rien n\'a changé. Veuillez réessayer plus tard.',
            'public_character_saved'   => ':character est désormais votre personnage public.',
            'public_character_cleared' => 'Aucun de vos personnages n\'est affiché publiquement.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (copie)',
        'flash'          => [
            'collection_created'             => 'Collection créée',
            'collection_updated'             => 'Collection mise à jour',
            'collection_deleted'             => 'Collection supprimée',
            'max_collections_reached'        => 'Vous pouvez avoir au maximum :max collections.',
            'collection_duplicated'          => 'Collection dupliquée. Vous seul pouvez voir la copie tant que vous ne modifiez pas qui peut la voir.',
            'collection_duplicated_left_out' => '{1} :count itinéraire a été exclu, car il ne correspond pas à la saison choisie.|[2,*] :count itinéraires ont été exclus, car ils ne correspondent pas à la saison choisie.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'Ce nom d\'utilisateur est déjà utilisé.',
            'username_already_in_use'          => 'Ce nom d\'utilisateur est déjà utilisé.',
            'profile_updated'                  => 'Profil mis à jour',
            'unexpected_error_when_saving'     => 'Une erreur inattendue s\'est produite lors de la tentative de sauvegarde de votre profil',
            'privacy_settings_updated'         => 'Paramètres de confidentialité mis à jour',
            'notification_preferences_updated' => 'Préférences de notification mises à jour',
            'creator_profile_updated'          => 'Profil de créateur mis à jour',
            'password_changed'                 => 'Mot de passe modifié',
            'new_password_equals_old_password' => 'Le nouveau mot de passe est identique à l\'ancien mot de passe',
            'new_passwords_do_not_match'       => 'Les nouveaux mots de passe ne correspondent pas',
            'current_password_is_incorrect'    => 'Le mot de passe actuel est incorrect',
            'tag_created_successfully'         => 'Tag créé avec succès',
            'tag_already_exists'               => 'Ce tag existe déjà',
            'admins_cannot_delete_themselves'  => 'Les administrateurs ne peuvent pas se supprimer!',
            'account_deleted_successfully'     => 'Compte supprimé avec succès.',
            'error_deleting_account'           => 'Une erreur s\'est produite. Veuillez réessayer.',
            'api_token_created'                => 'Jeton d\'API créé. Copiez-le maintenant : il ne sera plus affiché.',
            'api_token_revoked'                => 'Jeton d\'API révoqué',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'Impossible d\'ajouter plus d\'accès sans publicité offerts. Limite atteinte.',
            'add_ad_free_giveaway_already_ad_free'      => 'Impossible d\'ajouter des accès sans publicité offerts, l\'utilisateur est déjà sans publicité via son propre abonnement Patreon.',
            'add_ad_free_giveaway_already_has_giveaway' => 'Impossible d\'ajouter des accès sans publicité offerts, l\'utilisateur est déjà sans publicité via un accès offert existant.',
            'remove_ad_free_giveaway_not_found'         => 'Impossible de retirer l\'accès sans publicité offert - l\'utilisateur n\'en a aucun pour le moment.',
            'remove_ad_free_giveaway_not_yours'         => 'Impossible de retirer un accès sans publicité offert qui n\'a pas été accordé par vous à l\'origine.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Saison créée',
            'season_updated' => 'Saison mise à jour',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'Impossible de sauvegarder le sort',
        ],
        'flash' => [
            'spell_updated' => 'Sort mis à jour',
            'spell_created' => 'Sort créé',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Équipe mise à jour',
            'team_created'                        => 'Équipe créée',
            'unable_to_find_team_for_invite_code' => 'Impossible de trouver une équipe associée à ce code d\'invitation',
            'invite_accept_success'               => 'Succès! Vous êtes maintenant membre de l\'équipe %s.',
            'tag_created_successfully'            => 'Tag créé avec succès',
            'tag_already_exists'                  => 'Ce tag existe déjà',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Compte supprimé avec succès.',
            'account_deletion_error'            => 'Une erreur s\'est produite. Veuillez réessayer.',
            'user_is_not_a_patron'              => 'Cet utilisateur n\'est pas un Patron.',
            'all_benefits_granted_successfully' => 'Tous les avantages ont été accordés avec succès.',
            'error_granting_all_benefits'       => 'Une erreur s\'est produite lors de la tentative d\'attribution de tous les avantages.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Route de donjon mise à jour avec succès.',
                'deleted' => 'Route de donjon supprimée avec succès.',
                'claimed' => 'Route de donjon revendiquée avec succès. Vous en êtes désormais le propriétaire.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'Toutes les notifications ont été marquées comme lues',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Lignes du journal de combat enregistrées avec succès.',
            'duplicate_batch' => 'Numéro de séquence de lot en double, ignoré.',
        ],
    ],

];
