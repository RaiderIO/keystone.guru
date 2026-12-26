<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'Falló el análisis de la cadena MDT. ¿Realmente pegaste una cadena MDT?',
            'mdt_string_format_not_recognized' => 'El formato de la cadena MDT no fue reconocido.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser no está instalado.',
            'invalid_mdt_string'               => 'Cadena MDT no válida',
            'invalid_mdt_string_exception'     => 'Cadena MDT no válida: %s',
            'mdt_importer_not_configured'      => 'El importador MDT no está configurado correctamente. Por favor, contacte al administrador sobre este problema.',
        ],
        'flash' => [
            'notification_sent'                      => 'Notificación enviada correctamente',
            'notification_retracted'                 => 'Notificación retirada correctamente',
            'banned_ip_address_added'                => 'Dirección IP bloqueada correctamente',
            'banned_ip_address_removed'              => 'Bloqueo eliminado correctamente',
            'patreon_manual_grant_revoked'           => 'Se han revocado los beneficios de Patreon concedidos manualmente a :user',
            'patreon_manual_grant_nothing_to_revoke' => ':user no tiene beneficios de Patreon concedidos manualmente que revocar',
            'message_banner_set_successfully'        => 'Banner de mensaje configurado con éxito',
            'thumbnail_regenerate_result'            => 'Se enviaron :success trabajos para :total rutas. :failed falló.',
            'combatlog_route_regenerate_result'      => ':count tareas enviadas',
            'combatlog_criteria_reset'               => 'Se han restablecido todos los contadores de criterios de análisis de hoy.',
            'combatlog_criteria_thresholds_updated'  => 'Se han actualizado los umbrales de los criterios de análisis.',
            'caches_dropped_successfully'            => 'Cachés eliminados con éxito',
            'caches_drop_queued'                     => 'La eliminación de la caché se ha puesto en cola y se ejecutará en segundo plano',
            'exception'                              => 'Excepción lanzada en el panel de administración',
            'feature_toggle_activated'               => 'Función :feature ahora está activada',
            'feature_toggle_deactivated'             => 'Función :feature ahora está desactivada',
            'feature_forgotten'                      => 'Función :feature olvidada con éxito',
            'mapping_version_upgrade_queued'         => 'Se han puesto en cola :count rutas para actualizar de :version a la más reciente.',
            'mapping_version_upgrade_already_latest' => 'Esta versión de mapeo ya es la más reciente para su mazmorra — no se puso en cola ninguna ruta.',
            'read_only_mode_disabled'                => 'Modo de solo lectura desactivado',
            'read_only_mode_enabled'                 => 'Modo de solo lectura activado',
            'thumbnail_generation_paused'            => 'Generación de vistas previas en pausa: no se pondrán en cola ni se renderizarán vistas previas nuevas',
            'thumbnail_generation_resumed'           => 'Generación de vistas previas reanudada',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Afijo creado',
            'affix_updated' => 'Afijo actualizado',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Grupo de afijos creado',
            'affixgroup_updated' => 'Grupo de afijos actualizado',
            'affixgroup_deleted' => 'Grupo de afijos eliminado',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'Esta ruta no tiene guardado el cuerpo de la petición de la ruta del combat log.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'No hay segmentos de registro de combate disponibles para esta partida.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'Ocurrió un error al generar tu cadena MDT: %s',
        'mdt_generate_failed' => 'Ocurrió un error al generar tu cadena MDT. Inténtalo de nuevo más tarde.',
        'mdt_generate_no_lua' => 'El importador MDT no está configurado correctamente. Por favor, contacte al administrador sobre este problema',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'No se puede actualizar el informe del usuario',
            'unable_to_save_report'        => 'No se puede guardar el informe',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'No se puede guardar la línea',
            'unable_to_delete_brushline' => 'No se puede eliminar la línea',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'No se pudo guardar la flecha',
            'unable_to_delete_arrow' => 'No se pudo eliminar la flecha',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'El Compendio aún no está disponible para esta versión del juego.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Mazmorra creada',
            'dungeon_updated' => 'Mazmorra actualizada',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'No se puede guardar la ruta',
        'flash'          => [
            'route_cloned_successfully' => 'Ruta clonada con éxito',
            'route_updated'             => 'Ruta actualizada',
            'route_created'             => 'Ruta creada',
            'upgrade_draft_created'     => 'Se ha creado un borrador de actualización. Repáralo aquí: la ruta original sigue mostrando su contenido anterior hasta que apliques tus cambios.',
            'draft_applied'             => 'Se ha aplicado el borrador a tu ruta.',
            'draft_discarded'           => 'Se ha descartado el borrador. Tu ruta no se ha modificado.',
            'mdt_import_draft_created'  => 'Tu cadena MDT se ha importado como borrador de tu ruta. Revísalo aquí: la ruta sigue mostrando su contenido actual hasta que apliques el borrador.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'Has alcanzado el número máximo de rutas que puedes crear.',
            'no_newer_season' => 'Esta ruta no se puede continuar en una temporada más reciente: su mazmorra no forma parte de ninguna, o ya la has continuado allí.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Rutas populares',
        'new'     => 'Nuevo',
        'season'  => [
            'popular' => '%s rutas populares',
            'new'     => '%s nuevas rutas',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'No hay NPC vinculado',
        'flash'         => [
            'npc_added_successfully'   => 'NPC añadido con éxito',
            'npc_deleted_successfully' => 'NPC eliminado con éxito',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => '¡Gracias! Tu sugerencia se ha guardado y se revisará.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'No se pudo guardar la expansión',
            'expansion_updated'        => 'Expansión actualizada',
            'expansion_created'        => 'Expansión creada',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'El piso no es parte de la mazmorra',
            'not_found'                  => 'No encontrado',
            'unexpected'                 => 'Se ha producido un error inesperado. Inténtalo de nuevo más tarde.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'No se puede colocar el pull aquí - esta ubicación no pertenece a ninguna planta de esta mazmorra',
            'location_outside_map'            => 'No se puede colocar el pull aquí - esta ubicación está fuera del mapa',
            'unable_to_delete_pull'           => 'No se ha podido eliminar el pull',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Registrado con éxito. ¡Disfruta del sitio web!',
            'user_exists'             => 'Ya existe un usuario con el nombre de usuario %s. ¿Ya se registró antes?',
            'email_exists'            => 'Ya existe un usuario con la dirección de correo electrónico %s. ¿Ya se registró antes?',
            'email_not_verified'      => 'Tu dirección de correo electrónico aún no se ha verificado. Verifícala en el servicio con el que has iniciado sesión (p. ej., Discord) y vuelve a intentarlo.',
            'permission_denied'       => 'No se pudo registrar - la solicitud fue denegada. Por favor intente de nuevo.',
            'read_only_mode_enabled'  => 'El modo de solo lectura está habilitado. No puede registrarse en este momento.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'La sesión en vivo se está actualizando en este momento. Inténtalo de nuevo.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Registrado con éxito. ¡Disfruta del sitio web!',
        ],
        'legal_agreed_required' => 'Tiene que aceptar nuestros términos legales para registrarse.',
        'legal_agreed_accepted' => 'Tiene que aceptar nuestros términos legales para registrarse.',
    ],
    'mappingversion' => [
        'created_successfully'      => '¡Añadida nueva versión de mapeo!',
        'created_bare_successfully' => '¡Añadida nueva versión de mapeo básica!',
        'deleted_successfully'      => 'Versión de mapeo eliminada con éxito',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Mazmorra desconocida',
        'error'           => [
            'mdt_string_parsing_failed'            => 'El análisis de la cadena MDT falló. ¿Realmente pegaste una cadena MDT?',
            'mdt_string_format_not_recognized'     => 'El formato de la cadena MDT no fue reconocido.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser no está instalado.',
            'invalid_mdt_string_exception'         => 'Cadena MDT no válida: %s',
            'invalid_mdt_string'                   => 'Cadena MDT no válida',
            'mdt_importer_not_configured_properly' => 'El importador MDT no está configurado correctamente. Por favor contacte al administrador sobre este problema.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'No se pudo guardar el camino',
            'unable_to_delete_path' => 'No se pudo eliminar el camino',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Tu cuenta de Patreon ha sido desvinculada con éxito.',
            'link_successful'         => 'Tu Patreon ha sido vinculado con éxito. ¡Gracias!',
            'patreon_session_expired' => 'Tu sesión de Patreon ha expirado. Por favor intente de nuevo.',
            'session_expired'         => 'Tu sesión ha expirado. Por favor intente de nuevo.',
            'patreon_error_occurred'  => 'Ocurrió un error en el lado de Patreon. Por favor intente de nuevo más tarde.',
            'internal_error_occurred' => 'Ocurrió un error al procesar la respuesta de Patreon - parece estar mal formada. El error fue registrado y será atendido. Por favor intente de nuevo más tarde.',
            'link_cancelled'          => 'La vinculación de tu cuenta de Patreon fue cancelada.',
            'email_not_verified'      => 'Tu cuenta de Patreon no se ha vinculado porque su dirección de correo electrónico aún no está verificada. Verifica tu dirección de correo electrónico en Patreon y vuelve a intentarlo.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Tu cuenta de Battle.net se ha vinculado, pero no tiene personajes de World of Warcraft.|{1} Tu cuenta de Battle.net se ha vinculado y se ha leído :count personaje.|[2,*] Tu cuenta de Battle.net se ha vinculado y se han leído :count personajes.',
            'unlink_successful'        => 'Tu cuenta de Battle.net se ha desvinculado y tus personajes se han eliminado.',
            'link_cancelled'           => 'Tu cuenta de Battle.net no se ha vinculado porque no diste permiso en Battle.net. No ha cambiado nada.',
            'session_expired'          => 'Esta vinculación de Battle.net ha caducado o ya se ha utilizado. No ha cambiado nada. Inténtalo de nuevo.',
            'read_only_mode_enabled'   => 'El sitio está en modo de solo lectura, así que tu cuenta de Battle.net no se ha vinculado. Inténtalo de nuevo más tarde.',
            'scope_missing'            => 'Battle.net no ha dado permiso para leer tus personajes de World of Warcraft. No ha cambiado nada. Inténtalo de nuevo y deja marcado el permiso del perfil de World of Warcraft.',
            'needs_relog'              => 'Battle.net se ha negado a mostrar la lista de tus personajes. No ha cambiado nada. Cierra sesión en el sitio web de Battle.net, vuelve a iniciarla e inténtalo de nuevo.',
            'region_failed'            => 'Battle.net no ha podido obtener la lista de tus personajes en: :regions. No ha cambiado nada. Inténtalo de nuevo más tarde.',
            'characters_skipped'       => 'Algunos de tus personajes no se han podido leer, así que no se han añadido ni actualizado.',
            'characters_unreadable'    => 'Battle.net ha devuelto tus personajes, pero no se ha podido leer ninguno. No ha cambiado nada. Inténtalo de nuevo más tarde.',
            'battlenet_error_occurred' => 'Se ha producido un error en el lado de Battle.net. No ha cambiado nada. Inténtalo de nuevo más tarde.',
            'public_character_saved'   => ':character es ahora tu personaje público.',
            'public_character_cleared' => 'Ninguno de tus personajes se muestra públicamente.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (copia)',
        'flash'          => [
            'collection_created'             => 'Colección creada',
            'collection_updated'             => 'Colección actualizada',
            'collection_deleted'             => 'Colección eliminada',
            'max_collections_reached'        => 'Puedes tener como máximo :max colecciones.',
            'collection_duplicated'          => 'Colección duplicada. Solo tú puedes ver la copia hasta que cambies para quién es visible.',
            'collection_duplicated_left_out' => '{1} :count ruta se ha dejado fuera porque no coincide con la temporada elegida.|[2,*] :count rutas se han dejado fuera porque no coinciden con la temporada elegida.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'Ese nombre de usuario ya está en uso.',
            'username_already_in_use'          => 'Ese nombre de usuario ya está en uso.',
            'profile_updated'                  => 'Perfil actualizado',
            'unexpected_error_when_saving'     => 'Ocurrió un error inesperado al intentar guardar tu perfil',
            'privacy_settings_updated'         => 'Configuraciones de privacidad actualizadas',
            'notification_preferences_updated' => 'Preferencias de notificación actualizadas',
            'creator_profile_updated'          => 'Perfil de creador actualizado',
            'password_changed'                 => 'Contraseña cambiada',
            'new_password_equals_old_password' => 'La nueva contraseña es igual a la antigua',
            'new_passwords_do_not_match'       => 'Las nuevas contraseñas no coinciden',
            'current_password_is_incorrect'    => 'La contraseña actual es incorrecta',
            'tag_created_successfully'         => 'Etiqueta creada con éxito',
            'tag_already_exists'               => 'Esta etiqueta ya existe',
            'admins_cannot_delete_themselves'  => '¡Los administradores no pueden eliminarse a sí mismos!',
            'account_deleted_successfully'     => 'Cuenta eliminada con éxito.',
            'error_deleting_account'           => 'Ocurrió un error. Por favor intente de nuevo.',
            'api_token_created'                => 'Token de API creado. Cópialo ahora: no se volverá a mostrar.',
            'api_token_revoked'                => 'Token de API revocado',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'No se pueden añadir más regalos sin publicidad. Límite alcanzado.',
            'add_ad_free_giveaway_already_ad_free'      => 'No se pueden añadir regalos sin publicidad, el usuario ya tiene la publicidad desactivada mediante su propia suscripción de Patreon.',
            'add_ad_free_giveaway_already_has_giveaway' => 'No se pueden añadir regalos sin publicidad, el usuario ya tiene la publicidad desactivada mediante un regalo existente.',
            'remove_ad_free_giveaway_not_found'         => 'No se puede eliminar el regalo sin publicidad - el usuario no tiene ninguno en este momento.',
            'remove_ad_free_giveaway_not_yours'         => 'No se pueden eliminar regalos sin publicidad que no fueron otorgados originalmente por ti.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Temporada creada',
            'season_updated' => 'Temporada actualizada',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'No se pudo guardar el hechizo',
        ],
        'flash' => [
            'spell_updated' => 'Hechizo actualizado',
            'spell_created' => 'Hechizo creado',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Equipo actualizado',
            'team_created'                        => 'Equipo creado',
            'unable_to_find_team_for_invite_code' => 'No se pudo encontrar un equipo asociado con este código de invitación',
            'invite_accept_success'               => '¡Éxito! Ahora eres miembro del equipo %s.',
            'tag_created_successfully'            => 'Etiqueta creada con éxito',
            'tag_already_exists'                  => 'Esta etiqueta ya existe',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Cuenta eliminada con éxito.',
            'account_deletion_error'            => 'Ocurrió un error. Por favor intente de nuevo.',
            'user_is_not_a_patron'              => 'Este usuario no es un Patron.',
            'all_benefits_granted_successfully' => 'Todos los beneficios otorgados con éxito.',
            'error_granting_all_benefits'       => 'Ocurrió un error al intentar otorgar todos los beneficios.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Ruta de mazmorra actualizada correctamente.',
                'deleted' => 'Ruta de mazmorra eliminada correctamente.',
                'claimed' => 'Ruta de mazmorra reclamada correctamente. Ahora eres el propietario.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'Todas las notificaciones se han marcado como leídas',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Líneas del registro de combate guardadas correctamente.',
            'duplicate_batch' => 'Número de secuencia de lote duplicado; se ha omitido.',
        ],
    ],

];
