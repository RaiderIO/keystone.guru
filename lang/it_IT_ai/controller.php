<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'Analisi della stringa MDT fallita. Hai davvero incollato una stringa MDT?',
            'mdt_string_format_not_recognized' => 'Il formato della stringa MDT non è stato riconosciuto.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser non installato.',
            'invalid_mdt_string'               => 'Stringa MDT non valida',
            'invalid_mdt_string_exception'     => 'Stringa MDT non valida: %s',
            'mdt_importer_not_configured'      => 'L\'importatore MDT non è configurato correttamente. Si prega di contattare l\'amministratore per questo problema.',
        ],
        'flash' => [
            'notification_sent'                      => 'Notifica inviata con successo',
            'notification_retracted'                 => 'Notifica ritirata con successo',
            'banned_ip_address_added'                => 'Indirizzo IP bannato con successo',
            'banned_ip_address_removed'              => 'Ban rimosso con successo',
            'patreon_manual_grant_revoked'           => 'I vantaggi Patreon concessi manualmente a :user sono stati revocati',
            'patreon_manual_grant_nothing_to_revoke' => ':user non ha vantaggi Patreon concessi manualmente da revocare',
            'message_banner_set_successfully'        => 'Banner del messaggio impostato con successo',
            'thumbnail_regenerate_result'            => 'Inviati :success lavori per :total percorsi. :failed falliti.',
            'combatlog_route_regenerate_result'      => 'Inviati :count lavori',
            'combatlog_criteria_reset'               => 'Tutti i conteggi dei criteri di analisi per oggi sono stati reimpostati.',
            'combatlog_criteria_thresholds_updated'  => 'Le soglie dei criteri di analisi sono state aggiornate.',
            'caches_dropped_successfully'            => 'Cache eliminate con successo',
            'caches_drop_queued'                     => 'L\'eliminazione della cache è stata accodata e verrà eseguita in background',
            'exception'                              => 'Eccezione lanciata nel pannello di amministrazione',
            'feature_toggle_activated'               => 'Funzione :feature ora attivata',
            'feature_toggle_deactivated'             => 'Funzione :feature ora disattivata',
            'feature_forgotten'                      => 'Funzione :feature dimenticata con successo',
            'mapping_version_upgrade_queued'         => 'Accodati :count percorsi per l\'aggiornamento dalla versione :version all\'ultima.',
            'mapping_version_upgrade_already_latest' => 'Questa versione di mappatura è già l\'ultima per il suo dungeon — nessun percorso è stato accodato.',
            'read_only_mode_disabled'                => 'Modalità sola lettura disattivata',
            'read_only_mode_enabled'                 => 'Modalità sola lettura attivata',
            'thumbnail_generation_paused'            => 'Generazione delle miniature in pausa - nessuna nuova miniatura verrà messa in coda o generata',
            'thumbnail_generation_resumed'           => 'Generazione delle miniature ripresa',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Affisso creato',
            'affix_updated' => 'Affisso aggiornato',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Gruppo di affissi creato',
            'affixgroup_updated' => 'Gruppo di affissi aggiornato',
            'affixgroup_deleted' => 'Gruppo di affissi eliminato',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'Per questo percorso non è memorizzato alcun corpo della richiesta del percorso da combat log.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'Nessun segmento di log di combattimento disponibile per questa run.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'Si è verificato un errore durante la generazione della tua stringa MDT: %s',
        'mdt_generate_failed' => 'Si è verificato un errore durante la generazione della tua stringa MDT. Riprova più tardi.',
        'mdt_generate_no_lua' => 'L\'importatore MDT non è configurato correttamente. Si prega di contattare l\'amministratore per questo problema',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'Impossibile aggiornare il report utente',
            'unable_to_save_report'        => 'Impossibile salvare il report',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'Impossibile salvare la linea',
            'unable_to_delete_brushline' => 'Impossibile eliminare la linea',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'Impossibile salvare la freccia',
            'unable_to_delete_arrow' => 'Impossibile eliminare la freccia',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'Il Compendio non è ancora disponibile per questa versione del gioco.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Dungeon creato',
            'dungeon_updated' => 'Dungeon aggiornato',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'Impossibile salvare il percorso',
        'flash'          => [
            'route_cloned_successfully' => 'Percorso clonato con successo',
            'route_updated'             => 'Percorso aggiornato',
            'route_created'             => 'Percorso creato',
            'upgrade_draft_created'     => 'È stata creata una bozza di aggiornamento. Sistemala qui: il percorso originale continua a mostrare il suo contenuto precedente finché non applichi le tue modifiche.',
            'draft_applied'             => 'La bozza è stata applicata al tuo percorso.',
            'draft_discarded'           => 'La bozza è stata scartata. Il tuo percorso non è stato modificato.',
            'mdt_import_draft_created'  => 'La tua stringa MDT è stata importata come bozza del tuo percorso. Controllala qui: il percorso continua a mostrare il contenuto attuale finché non applichi la bozza.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'Hai raggiunto il numero massimo di percorsi che puoi creare.',
            'no_newer_season' => 'Questo percorso non può essere proseguito in una stagione più recente: il suo dungeon non fa parte di nessuna, oppure l\'hai già proseguito lì.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Percorsi popolari',
        'new'     => 'Nuovo',
        'season'  => [
            'popular' => '%s percorsi popolari',
            'new'     => '%s nuovi percorsi',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'Nessun NPC collegato',
        'flash'         => [
            'npc_added_successfully'   => 'NPC aggiunto con successo',
            'npc_deleted_successfully' => 'NPC rimosso con successo',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => 'Grazie! Il tuo suggerimento è stato salvato e verrà esaminato.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'Impossibile salvare l\'espansione',
            'expansion_updated'        => 'Espansione aggiornata',
            'expansion_created'        => 'Espansione creata',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'Piano non parte del dungeon',
            'not_found'                  => 'Non trovato',
            'unexpected'                 => 'Si è verificato un errore imprevisto. Riprova più tardi.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'Impossibile posizionare il pull qui - questa posizione non appartiene a nessun piano di questo dungeon',
            'location_outside_map'            => 'Impossibile posizionare il pull qui - questa posizione è fuori dalla mappa',
            'unable_to_delete_pull'           => 'Impossibile eliminare il pull',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Registrazione avvenuta con successo. Goditi il sito!',
            'user_exists'             => 'Esiste già un utente con il nome utente %s. Ti sei già registrato in precedenza?',
            'email_exists'            => 'Esiste già un utente con l\'indirizzo e-mail %s. Ti sei già registrato in precedenza?',
            'email_not_verified'      => 'Il tuo indirizzo e-mail non è ancora stato verificato. Verificalo con il servizio con cui hai effettuato l\'accesso (ad es. Discord) e riprova.',
            'permission_denied'       => 'Impossibile registrarsi - la richiesta è stata negata. Per favore riprova.',
            'read_only_mode_enabled'  => 'La modalità di sola lettura è abilitata. Non puoi registrarti in questo momento.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'La sessione live è in fase di aggiornamento in questo momento. Riprova.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Registrazione avvenuta con successo. Goditi il sito!',
        ],
        'legal_agreed_required' => 'Devi accettare i nostri termini legali per registrarti.',
        'legal_agreed_accepted' => 'Devi accettare i nostri termini legali per registrarti.',
    ],
    'mappingversion' => [
        'created_successfully'      => 'Aggiunta nuova versione di mappatura!',
        'created_bare_successfully' => 'Aggiunta nuova versione di mappatura base!',
        'deleted_successfully'      => 'Versione di mappatura eliminata con successo',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Dungeon sconosciuto',
        'error'           => [
            'mdt_string_parsing_failed'            => 'Parsing della stringa MDT fallito. Hai davvero incollato una stringa MDT?',
            'mdt_string_format_not_recognized'     => 'Il formato della stringa MDT non è stato riconosciuto.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser non installato.',
            'invalid_mdt_string_exception'         => 'Stringa MDT non valida: %s',
            'invalid_mdt_string'                   => 'Stringa MDT non valida',
            'mdt_importer_not_configured_properly' => 'L\'importatore MDT non è configurato correttamente. Si prega di contattare l\'amministratore per questo problema.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'Impossibile salvare il percorso',
            'unable_to_delete_path' => 'Impossibile eliminare il percorso',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Il tuo account Patreon è stato scollegato con successo.',
            'link_successful'         => 'Il tuo Patreon è stato collegato con successo. Grazie!',
            'patreon_session_expired' => 'La tua sessione Patreon è scaduta. Si prega di riprovare.',
            'session_expired'         => 'La tua sessione è scaduta. Si prega di riprovare.',
            'patreon_error_occurred'  => 'Si è verificato un errore da parte di Patreon. Si prega di riprovare più tardi.',
            'internal_error_occurred' => 'Si è verificato un errore durante l\'elaborazione della risposta di Patreon - sembra essere malformata. L\'errore è stato registrato e verrà gestito. Si prega di riprovare più tardi.',
            'link_cancelled'          => 'Il collegamento del tuo account Patreon è stato annullato.',
            'email_not_verified'      => 'Il tuo account Patreon non è stato collegato perché il suo indirizzo e-mail non è ancora verificato. Verifica il tuo indirizzo e-mail su Patreon e riprova.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Il tuo account Battle.net è stato collegato, ma non ha personaggi di World of Warcraft.|{1} Il tuo account Battle.net è stato collegato ed è stato letto :count personaggio.|[2,*] Il tuo account Battle.net è stato collegato e sono stati letti :count personaggi.',
            'unlink_successful'        => 'Il tuo account Battle.net è stato scollegato e i tuoi personaggi sono stati eliminati.',
            'link_cancelled'           => 'Il tuo account Battle.net non è stato collegato perché non hai dato l\'autorizzazione su Battle.net. Non è cambiato nulla.',
            'session_expired'          => 'Questo collegamento a Battle.net è scaduto o è già stato usato. Non è cambiato nulla. Riprova.',
            'read_only_mode_enabled'   => 'Il sito è in modalità di sola lettura, quindi il tuo account Battle.net non è stato collegato. Riprova più tardi.',
            'scope_missing'            => 'Battle.net non ha dato l\'autorizzazione a leggere i tuoi personaggi di World of Warcraft. Non è cambiato nulla. Riprova e lascia selezionata l\'autorizzazione per il profilo di World of Warcraft.',
            'needs_relog'              => 'Battle.net ha rifiutato di fornire l\'elenco dei tuoi personaggi. Non è cambiato nulla. Esci da Battle.net sul suo sito web, accedi di nuovo e riprova.',
            'region_failed'            => 'Battle.net non è riuscito a fornire l\'elenco dei tuoi personaggi in: :regions. Non è cambiato nulla. Riprova più tardi.',
            'characters_skipped'       => 'Non è stato possibile leggere alcuni dei tuoi personaggi, quindi non sono stati aggiunti né aggiornati.',
            'characters_unreadable'    => 'Battle.net ha restituito i tuoi personaggi, ma non è stato possibile leggerne nessuno. Non è cambiato nulla. Riprova più tardi.',
            'battlenet_error_occurred' => 'Si è verificato un errore da parte di Battle.net. Non è cambiato nulla. Riprova più tardi.',
            'public_character_saved'   => ':character è ora il tuo personaggio pubblico.',
            'public_character_cleared' => 'Nessuno dei tuoi personaggi è mostrato pubblicamente.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (copia)',
        'flash'          => [
            'collection_created'             => 'Raccolta creata',
            'collection_updated'             => 'Raccolta aggiornata',
            'collection_deleted'             => 'Raccolta eliminata',
            'max_collections_reached'        => 'Puoi avere al massimo :max raccolte.',
            'collection_duplicated'          => 'Raccolta duplicata. Solo tu puoi vedere la copia finché non cambi chi può vederla.',
            'collection_duplicated_left_out' => '{1} :count percorso è stato escluso perché non corrisponde alla stagione scelta.|[2,*] :count percorsi sono stati esclusi perché non corrispondono alla stagione scelta.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'Quel nome utente è già in uso.',
            'username_already_in_use'          => 'Quel nome utente è già in uso.',
            'profile_updated'                  => 'Profilo aggiornato',
            'unexpected_error_when_saving'     => 'Si è verificato un errore inaspettato provando a salvare il tuo profilo',
            'privacy_settings_updated'         => 'Impostazioni sulla privacy aggiornate',
            'notification_preferences_updated' => 'Preferenze di notifica aggiornate',
            'creator_profile_updated'          => 'Profilo creatore aggiornato',
            'password_changed'                 => 'Password cambiata',
            'new_password_equals_old_password' => 'La nuova password è uguale a quella vecchia',
            'new_passwords_do_not_match'       => 'Le nuove password non corrispondono',
            'current_password_is_incorrect'    => 'La password attuale è errata',
            'tag_created_successfully'         => 'Tag creato con successo',
            'tag_already_exists'               => 'Questo tag esiste già',
            'admins_cannot_delete_themselves'  => 'Gli amministratori non possono eliminare se stessi!',
            'account_deleted_successfully'     => 'Account eliminato con successo.',
            'error_deleting_account'           => 'Si è verificato un errore. Si prega di riprovare.',
            'api_token_created'                => 'Token API creato. Copialo ora: non verrà più mostrato.',
            'api_token_revoked'                => 'Token API revocato',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'Impossibile aggiungere altri giveaway senza pubblicità. Limite raggiunto.',
            'add_ad_free_giveaway_already_ad_free'      => 'Impossibile aggiungere giveaway senza pubblicità, l\'utente è già senza pubblicità tramite il proprio abbonamento Patreon.',
            'add_ad_free_giveaway_already_has_giveaway' => 'Impossibile aggiungere giveaway senza pubblicità, l\'utente è già senza pubblicità tramite un giveaway esistente.',
            'remove_ad_free_giveaway_not_found'         => 'Impossibile rimuovere il giveaway senza pubblicità - l\'utente al momento non ne ha nessuno.',
            'remove_ad_free_giveaway_not_yours'         => 'Impossibile rimuovere giveaway senza pubblicità che non sono stati originariamente assegnati da te.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Stagione creata',
            'season_updated' => 'Stagione aggiornata',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'Impossibile salvare l\'incantesimo',
        ],
        'flash' => [
            'spell_updated' => 'Incantesimo aggiornato',
            'spell_created' => 'Incantesimo creato',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Team aggiornato',
            'team_created'                        => 'Team creato',
            'unable_to_find_team_for_invite_code' => 'Impossibile trovare un team associato a questo codice di invito',
            'invite_accept_success'               => 'Successo! Ora sei un membro del team %s.',
            'tag_created_successfully'            => 'Tag creato con successo',
            'tag_already_exists'                  => 'Questo tag esiste già',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Account eliminato con successo.',
            'account_deletion_error'            => 'Si è verificato un errore. Si prega di riprovare.',
            'user_is_not_a_patron'              => 'Questo utente non è un Patron.',
            'all_benefits_granted_successfully' => 'Tutti i benefici concessi con successo.',
            'error_granting_all_benefits'       => 'Si è verificato un errore durante il tentativo di concedere tutti i benefici.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Percorso del dungeon aggiornato con successo.',
                'deleted' => 'Percorso del dungeon eliminato con successo.',
                'claimed' => 'Percorso del dungeon rivendicato con successo. Ora ne sei il proprietario.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'Tutte le notifiche sono state segnate come lette',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Righe del log di combattimento salvate con successo.',
            'duplicate_batch' => 'Numero di sequenza del batch duplicato, ignorato.',
        ],
    ],

];
