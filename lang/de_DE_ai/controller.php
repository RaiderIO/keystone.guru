<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'MDT-String-Parsing fehlgeschlagen. Hast du wirklich einen MDT-String eingefügt?',
            'mdt_string_format_not_recognized' => 'Das MDT-String-Format wurde nicht erkannt.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser nicht installiert.',
            'invalid_mdt_string'               => 'Ungültiger MDT-String',
            'invalid_mdt_string_exception'     => 'Ungültiger MDT-String: %s',
            'mdt_importer_not_configured'      => 'MDT-Importer ist nicht richtig konfiguriert. Bitte kontaktiere den Administrator über dieses Problem.',
        ],
        'flash' => [
            'notification_sent'                      => 'Benachrichtigung erfolgreich gesendet',
            'notification_retracted'                 => 'Benachrichtigung erfolgreich zurückgezogen',
            'banned_ip_address_added'                => 'IP-Adresse erfolgreich gesperrt',
            'banned_ip_address_removed'              => 'Sperre erfolgreich aufgehoben',
            'patreon_manual_grant_revoked'           => 'Manuell gewährte Patreon-Vorteile von :user widerrufen',
            'patreon_manual_grant_nothing_to_revoke' => ':user hat keine manuell gewährten Patreon-Vorteile, die widerrufen werden können',
            'message_banner_set_successfully'        => 'Nachrichtenbanner erfolgreich gesetzt',
            'thumbnail_regenerate_result'            => ':success Jobs für :total Routen versendet. :failed fehlgeschlagen.',
            'combatlog_route_regenerate_result'      => ':count Jobs in die Warteschlange gestellt',
            'combatlog_criteria_reset'               => 'Alle Zähler der Parsing-Kriterien für heute wurden zurückgesetzt.',
            'combatlog_criteria_thresholds_updated'  => 'Die Schwellenwerte der Parsing-Kriterien wurden aktualisiert.',
            'caches_dropped_successfully'            => 'Caches erfolgreich gelöscht',
            'caches_drop_queued'                     => 'Das Löschen der Caches wurde eingereiht und läuft im Hintergrund',
            'exception'                              => 'Ausnahme im Admin-Panel ausgelöst',
            'feature_toggle_activated'               => 'Feature :feature ist jetzt aktiviert',
            'feature_toggle_deactivated'             => 'Feature :feature ist jetzt deaktiviert',
            'feature_forgotten'                      => 'Feature :feature erfolgreich vergessen',
            'mapping_version_upgrade_queued'         => ':count Routen für das Upgrade von :version auf die neueste Version eingereiht.',
            'mapping_version_upgrade_already_latest' => 'Diese Mapping-Version ist bereits die neueste für ihren Dungeon — es wurden keine Routen eingereiht.',
            'read_only_mode_disabled'                => 'Schreibgeschützter Modus deaktiviert',
            'read_only_mode_enabled'                 => 'Schreibgeschützter Modus aktiviert',
            'thumbnail_generation_paused'            => 'Vorschaubild-Erzeugung pausiert - es werden keine neuen Vorschaubilder eingereiht oder gerendert',
            'thumbnail_generation_resumed'           => 'Vorschaubild-Erzeugung fortgesetzt',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Affix erstellt',
            'affix_updated' => 'Affix aktualisiert',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Affix-Gruppe erstellt',
            'affixgroup_updated' => 'Affix-Gruppe aktualisiert',
            'affixgroup_deleted' => 'Affix-Gruppe gelöscht',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'Für diese Route ist kein Anfragetext der Combat-Log-Route gespeichert.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'Für diesen Run sind keine Combat-Log-Segmente verfügbar.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'Ein Fehler ist beim Generieren deines MDT-Strings aufgetreten: %s',
        'mdt_generate_failed' => 'Beim Generieren deines MDT-Strings ist ein Fehler aufgetreten. Bitte versuche es später erneut.',
        'mdt_generate_no_lua' => 'MDT-Importer ist nicht richtig konfiguriert. Bitte kontaktiere den Administrator über dieses Problem',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'Benutzerbericht konnte nicht aktualisiert werden',
            'unable_to_save_report'        => 'Bericht konnte nicht gespeichert werden',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'Linie konnte nicht gespeichert werden',
            'unable_to_delete_brushline' => 'Linie konnte nicht gelöscht werden',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'Pfeil konnte nicht gespeichert werden',
            'unable_to_delete_arrow' => 'Pfeil konnte nicht gelöscht werden',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'Das Kompendium ist für diese Spielversion noch nicht verfügbar.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Dungeon erstellt',
            'dungeon_updated' => 'Dungeon aktualisiert',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'Route konnte nicht gespeichert werden',
        'flash'          => [
            'route_cloned_successfully' => 'Route erfolgreich geklont',
            'route_updated'             => 'Route aktualisiert',
            'route_created'             => 'Route erstellt',
            'upgrade_draft_created'     => 'Ein Upgrade-Entwurf wurde erstellt. Repariere ihn hier – die ursprüngliche Route zeigt weiterhin ihren alten Inhalt, bis du deine Änderungen anwendest.',
            'draft_applied'             => 'Der Entwurf wurde auf deine Route angewendet.',
            'draft_discarded'           => 'Der Entwurf wurde verworfen. Deine Route bleibt unverändert.',
            'mdt_import_draft_created'  => 'Dein MDT-String wurde als Entwurf deiner Route importiert. Prüfe ihn hier – die Route zeigt weiterhin ihren aktuellen Inhalt, bis du den Entwurf anwendest.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'Du hast die maximale Anzahl an Routen erreicht, die du erstellen kannst.',
            'no_newer_season' => 'Diese Route kann nicht in einer neueren Saison fortgesetzt werden: Der Dungeon der Route gehört zu keiner, oder du hast sie dort bereits fortgesetzt.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Beliebte Routen',
        'new'     => 'Neu',
        'season'  => [
            'popular' => '%s beliebte Routen',
            'new'     => '%s neue Routen',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'Kein verknüpfter NPC',
        'flash'         => [
            'npc_added_successfully'   => 'NPC erfolgreich hinzugefügt',
            'npc_deleted_successfully' => 'NPC erfolgreich entfernt',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => 'Danke! Dein Vorschlag wurde gespeichert und wird geprüft.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'Erweiterung konnte nicht gespeichert werden',
            'expansion_updated'        => 'Erweiterung aktualisiert',
            'expansion_created'        => 'Erweiterung erstellt',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'Etage nicht Teil des Dungeons',
            'not_found'                  => 'Nicht gefunden',
            'unexpected'                 => 'Ein unerwarteter Fehler ist aufgetreten. Bitte versuche es später erneut.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'Der Pull kann hier nicht platziert werden - diese Position gehört zu keiner Etage dieses Dungeons',
            'location_outside_map'            => 'Der Pull kann hier nicht platziert werden - diese Position liegt außerhalb der Karte',
            'unable_to_delete_pull'           => 'Pull kann nicht gelöscht werden',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Erfolgreich registriert. Viel Spaß auf der Website!',
            'user_exists'             => 'Es gibt bereits einen Benutzer mit dem Benutzernamen %s. Hast du dich schon vorher registriert?',
            'email_exists'            => 'Es gibt bereits einen Benutzer mit der E-Mail-Adresse %s. Hast du dich schon vorher registriert?',
            'email_not_verified'      => 'Deine E-Mail-Adresse wurde noch nicht bestätigt. Bitte bestätige sie bei dem Dienst, mit dem du dich angemeldet hast (z. B. Discord), und versuche es erneut.',
            'permission_denied'       => 'Registrierung nicht möglich - die Anfrage wurde abgelehnt. Bitte versuche es erneut.',
            'read_only_mode_enabled'  => 'Schreibgeschützter Modus ist aktiviert. Du kannst dich derzeit nicht registrieren.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'Die Live-Sitzung wird gerade aktualisiert. Bitte versuche es erneut.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Erfolgreich registriert. Viel Spaß auf der Website!',
        ],
        'legal_agreed_required' => 'Du musst unseren rechtlichen Bedingungen zustimmen, um dich zu registrieren.',
        'legal_agreed_accepted' => 'Du musst unseren rechtlichen Bedingungen zustimmen, um dich zu registrieren.',
    ],
    'mappingversion' => [
        'created_successfully'      => 'Neue Mapping-Version hinzugefügt!',
        'created_bare_successfully' => 'Neue einfache Mapping-Version hinzugefügt!',
        'deleted_successfully'      => 'Mapping-Version erfolgreich gelöscht',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Unbekannter Dungeon',
        'error'           => [
            'mdt_string_parsing_failed'            => 'MDT-String-Parsing fehlgeschlagen. Hast du wirklich einen MDT-String eingefügt?',
            'mdt_string_format_not_recognized'     => 'Das MDT-String-Format wurde nicht erkannt.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser nicht installiert.',
            'invalid_mdt_string_exception'         => 'Ungültiger MDT-String: %s',
            'invalid_mdt_string'                   => 'Ungültiger MDT-String',
            'mdt_importer_not_configured_properly' => 'MDT-Importer ist nicht richtig konfiguriert. Bitte kontaktiere den Administrator zu diesem Problem.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'Pfad konnte nicht gespeichert werden',
            'unable_to_delete_path' => 'Pfad konnte nicht gelöscht werden',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Dein Patreon-Konto wurde erfolgreich entkoppelt.',
            'link_successful'         => 'Dein Patreon wurde erfolgreich verknüpft. Danke!',
            'patreon_session_expired' => 'Deine Patreon-Sitzung ist abgelaufen. Bitte versuche es erneut.',
            'session_expired'         => 'Deine Sitzung ist abgelaufen. Bitte versuche es erneut.',
            'patreon_error_occurred'  => 'Auf der Patreon-Seite ist ein Fehler aufgetreten. Bitte versuche es später erneut.',
            'internal_error_occurred' => 'Bei der Verarbeitung der Antwort von Patreon ist ein Fehler aufgetreten - sie scheint fehlerhaft zu sein. Der Fehler wurde protokolliert und wird bearbeitet. Bitte versuche es später erneut.',
            'link_cancelled'          => 'Das Verknüpfen deines Patreon-Kontos wurde abgebrochen.',
            'email_not_verified'      => 'Dein Patreon-Konto wurde nicht verknüpft, weil seine E-Mail-Adresse noch nicht bestätigt ist. Bitte bestätige deine E-Mail-Adresse bei Patreon und versuche es erneut.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Dein Battle.net-Konto wurde verknüpft, hat aber keine World of Warcraft-Charaktere.|{1} Dein Battle.net-Konto wurde verknüpft und :count Charakter wurde ausgelesen.|[2,*] Dein Battle.net-Konto wurde verknüpft und :count Charaktere wurden ausgelesen.',
            'unlink_successful'        => 'Dein Battle.net-Konto wurde entkoppelt und deine Charaktere wurden gelöscht.',
            'link_cancelled'           => 'Dein Battle.net-Konto wurde nicht verknüpft, weil du auf Battle.net keine Berechtigung erteilt hast. Es wurde nichts geändert.',
            'session_expired'          => 'Diese Battle.net-Verknüpfung ist abgelaufen oder wurde bereits verwendet. Es wurde nichts geändert. Bitte versuche es erneut.',
            'read_only_mode_enabled'   => 'Die Website ist im Nur-Lese-Modus, daher wurde dein Battle.net-Konto nicht verknüpft. Bitte versuche es später erneut.',
            'scope_missing'            => 'Battle.net hat keine Berechtigung erteilt, deine World of Warcraft-Charaktere auszulesen. Es wurde nichts geändert. Bitte versuche es erneut und lass die Berechtigung für das World of Warcraft-Profil angehakt.',
            'needs_relog'              => 'Battle.net hat die Liste deiner Charaktere verweigert. Es wurde nichts geändert. Melde dich auf der Battle.net-Website ab, melde dich wieder an und versuche es erneut.',
            'region_failed'            => 'Battle.net konnte deine Charaktere in folgenden Regionen nicht auflisten: :regions. Es wurde nichts geändert. Bitte versuche es später erneut.',
            'characters_skipped'       => 'Einige deiner Charaktere konnten nicht ausgelesen werden und wurden daher weder hinzugefügt noch aktualisiert.',
            'characters_unreadable'    => 'Battle.net hat deine Charaktere übermittelt, aber keiner davon konnte ausgelesen werden. Es wurde nichts geändert. Bitte versuche es später erneut.',
            'battlenet_error_occurred' => 'Auf der Battle.net-Seite ist ein Fehler aufgetreten. Es wurde nichts geändert. Bitte versuche es später erneut.',
            'public_character_saved'   => ':character ist jetzt dein öffentlicher Charakter.',
            'public_character_cleared' => 'Keiner deiner Charaktere wird öffentlich angezeigt.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (Kopie)',
        'flash'          => [
            'collection_created'             => 'Sammlung erstellt',
            'collection_updated'             => 'Sammlung aktualisiert',
            'collection_deleted'             => 'Sammlung gelöscht',
            'max_collections_reached'        => 'Du darfst höchstens :max Sammlungen haben.',
            'collection_duplicated'          => 'Sammlung dupliziert. Nur du kannst die Kopie sehen, bis du änderst, für wen sie sichtbar ist.',
            'collection_duplicated_left_out' => '{1} :count Route wurde ausgelassen, weil sie nicht zur gewählten Saison passt.|[2,*] :count Routen wurden ausgelassen, weil sie nicht zur gewählten Saison passen.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'Dieser Benutzername wird bereits verwendet.',
            'username_already_in_use'          => 'Dieser Benutzername wird bereits verwendet.',
            'profile_updated'                  => 'Profil aktualisiert',
            'unexpected_error_when_saving'     => 'Ein unerwarteter Fehler ist aufgetreten, als versucht wurde, dein Profil zu speichern',
            'privacy_settings_updated'         => 'Datenschutzeinstellungen aktualisiert',
            'notification_preferences_updated' => 'Benachrichtigungseinstellungen aktualisiert',
            'creator_profile_updated'          => 'Creator-Profil aktualisiert',
            'password_changed'                 => 'Passwort geändert',
            'new_password_equals_old_password' => 'Neues Passwort entspricht dem alten Passwort',
            'new_passwords_do_not_match'       => 'Neue Passwörter stimmen nicht überein',
            'current_password_is_incorrect'    => 'Aktuelles Passwort ist falsch',
            'tag_created_successfully'         => 'Tag erfolgreich erstellt',
            'tag_already_exists'               => 'Dieses Tag existiert bereits',
            'admins_cannot_delete_themselves'  => 'Administratoren können sich nicht selbst löschen!',
            'account_deleted_successfully'     => 'Konto erfolgreich gelöscht.',
            'error_deleting_account'           => 'Ein Fehler ist aufgetreten. Bitte versuche es erneut.',
            'api_token_created'                => 'API-Token erstellt. Kopiere ihn jetzt – er wird nicht erneut angezeigt.',
            'api_token_revoked'                => 'API-Token widerrufen',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'Es können keine weiteren werbefreien Giveaways hinzugefügt werden. Limit erreicht.',
            'add_ad_free_giveaway_already_ad_free'      => 'Werbefreie Giveaways können nicht hinzugefügt werden, der Benutzer ist bereits über sein eigenes Patreon-Abonnement werbefrei.',
            'add_ad_free_giveaway_already_has_giveaway' => 'Werbefreie Giveaways können nicht hinzugefügt werden, der Benutzer ist bereits über ein bestehendes Giveaway werbefrei.',
            'remove_ad_free_giveaway_not_found'         => 'Werbefreies Giveaway kann nicht entfernt werden - der Benutzer hat derzeit keines.',
            'remove_ad_free_giveaway_not_yours'         => 'Werbefreie Giveaways, die nicht ursprünglich von dir vergeben wurden, können nicht entfernt werden.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Saison erstellt',
            'season_updated' => 'Saison aktualisiert',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'Zauber konnte nicht gespeichert werden',
        ],
        'flash' => [
            'spell_updated' => 'Zauber aktualisiert',
            'spell_created' => 'Zauber erstellt',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Team aktualisiert',
            'team_created'                        => 'Team erstellt',
            'unable_to_find_team_for_invite_code' => 'Team für diesen Einladungscode konnte nicht gefunden werden',
            'invite_accept_success'               => 'Erfolg! Du bist jetzt Mitglied des Teams %s.',
            'tag_created_successfully'            => 'Tag erfolgreich erstellt',
            'tag_already_exists'                  => 'Dieses Tag existiert bereits',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Konto erfolgreich gelöscht.',
            'account_deletion_error'            => 'Ein Fehler ist aufgetreten. Bitte versuche es erneut.',
            'user_is_not_a_patron'              => 'Dieser Benutzer ist kein Patron.',
            'all_benefits_granted_successfully' => 'Alle Vorteile erfolgreich gewährt.',
            'error_granting_all_benefits'       => 'Beim Versuch, alle Vorteile zu gewähren, ist ein Fehler aufgetreten.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Dungeon-Route erfolgreich aktualisiert.',
                'deleted' => 'Dungeon-Route erfolgreich gelöscht.',
                'claimed' => 'Dungeon-Route erfolgreich beansprucht. Du bist jetzt der Besitzer.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'Alle Benachrichtigungen als gelesen markiert',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Combat-Log-Zeilen erfolgreich gespeichert.',
            'duplicate_batch' => 'Doppelte Batch-Sequenznummer, übersprungen.',
        ],
    ],

];
