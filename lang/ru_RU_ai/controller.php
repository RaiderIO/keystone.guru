<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'Ошибка разбора строки MDT. Вы действительно вставили строку MDT?',
            'mdt_string_format_not_recognized' => 'Формат строки MDT не распознан.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser не установлен.',
            'invalid_mdt_string'               => 'Неверная строка MDT',
            'invalid_mdt_string_exception'     => 'Неверная строка MDT: %s',
            'mdt_importer_not_configured'      => 'Импорт MDT настроен неправильно. Пожалуйста, свяжитесь с администратором по поводу этой проблемы.',
        ],
        'flash' => [
            'notification_sent'                      => 'Уведомление успешно отправлено',
            'notification_retracted'                 => 'Уведомление успешно отозвано',
            'banned_ip_address_added'                => 'IP-адрес успешно заблокирован',
            'banned_ip_address_removed'              => 'Блокировка успешно снята',
            'patreon_manual_grant_revoked'           => 'Преимущества Patreon, предоставленные вручную пользователю :user, отозваны',
            'patreon_manual_grant_nothing_to_revoke' => 'У пользователя :user нет предоставленных вручную преимуществ Patreon для отзыва',
            'message_banner_set_successfully'        => 'Сообщение-баннер успешно установлено',
            'thumbnail_regenerate_result'            => 'Запущено :success задач для маршрутов :total. :failed не удалось.',
            'combatlog_route_regenerate_result'      => 'Запущено задач: :count',
            'combatlog_criteria_reset'               => 'Все счетчики критериев парсинга на сегодня сброшены.',
            'combatlog_criteria_thresholds_updated'  => 'Пороговые значения критериев парсинга обновлены.',
            'caches_dropped_successfully'            => 'Кеш сброшен успешно',
            'caches_drop_queued'                     => 'Очистка кэша поставлена в очередь и будет выполнена в фоновом режиме',
            'exception'                              => 'Исключение вызвано в панели администратора',
            'feature_toggle_activated'               => 'Функция :feature теперь активирована',
            'feature_toggle_deactivated'             => 'Функция :feature теперь деактивирована',
            'feature_forgotten'                      => 'Функция :feature успешно забыта',
            'mapping_version_upgrade_queued'         => 'В очередь на обновление с версии :version до последней поставлено маршрутов: :count.',
            'mapping_version_upgrade_already_latest' => 'Эта версия карты уже является последней для данного подземелья - маршруты не были поставлены в очередь.',
            'read_only_mode_disabled'                => 'Режим только для чтения отключен',
            'read_only_mode_enabled'                 => 'Режим только для чтения включен',
            'thumbnail_generation_paused'            => 'Создание эскизов приостановлено - новые эскизы не будут ставиться в очередь или отрисовываться',
            'thumbnail_generation_resumed'           => 'Создание эскизов возобновлено',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Аффикс создан',
            'affix_updated' => 'Аффикс обновлен',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Группа аффиксов создана',
            'affixgroup_updated' => 'Группа аффиксов обновлена',
            'affixgroup_deleted' => 'Группа аффиксов удалена',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'Для этого маршрута не сохранено тело запроса маршрута из combat log.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'Для этого прохождения нет доступных сегментов боевого журнала.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'Произошла ошибка при создании строки MDT: %s',
        'mdt_generate_failed' => 'Произошла ошибка при создании строки MDT. Пожалуйста, попробуйте позже.',
        'mdt_generate_no_lua' => 'Импорт MDT настроен неправильно. Пожалуйста, свяжитесь с администратором по поводу этой проблемы',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'Невозможно обновить отчет пользователя',
            'unable_to_save_report'        => 'Невозможно сохранить отчет',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'Невозможно сохранить линию',
            'unable_to_delete_brushline' => 'Невозможно удалить линию',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'Не удалось сохранить стрелку',
            'unable_to_delete_arrow' => 'Не удалось удалить стрелку',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'Компендиум пока недоступен для этой версии игры.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Подземелье создано',
            'dungeon_updated' => 'Подземелье обновлено',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'Невозможно сохранить маршрут',
        'flash'          => [
            'route_cloned_successfully' => 'Маршрут успешно клонирован',
            'route_updated'             => 'Маршрут обновлен',
            'route_created'             => 'Маршрут создан',
            'upgrade_draft_created'     => 'Черновик обновления создан. Исправьте его здесь — исходный маршрут продолжает показывать прежнее содержимое, пока Вы не примените свои изменения.',
            'draft_applied'             => 'Черновик применен к Вашему маршруту.',
            'draft_discarded'           => 'Черновик удален. Ваш маршрут остался без изменений.',
            'mdt_import_draft_created'  => 'Ваша строка MDT импортирована как черновик Вашего маршрута. Проверьте его здесь — маршрут продолжает показывать текущее содержимое, пока Вы не примените черновик.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'Вы достигли максимального количества маршрутов, которое можете создать.',
            'no_newer_season' => 'Этот маршрут нельзя продолжить в более новом сезоне: его подземелье не входит ни в один более новый сезон, или Вы уже продолжили его там.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Популярные маршруты',
        'new'     => 'Новые',
        'season'  => [
            'popular' => '%s популярных маршрутов',
            'new'     => '%s новых маршрутов',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'Нет связанных NPC',
        'flash'         => [
            'npc_added_successfully'   => 'NPC успешно добавлен',
            'npc_deleted_successfully' => 'NPC успешно удален',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => 'Спасибо! Ваше предложение сохранено и будет рассмотрено.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'Не удалось сохранить дополнение',
            'expansion_updated'        => 'Дополнение обновлено',
            'expansion_created'        => 'Дополнение создано',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'Этаж не является частью подземелья',
            'not_found'                  => 'Не найдено',
            'unexpected'                 => 'Произошла непредвиденная ошибка. Пожалуйста, повторите попытку позже.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'Не удалось разместить пул здесь - это местоположение не принадлежит ни одному этажу этого подземелья',
            'location_outside_map'            => 'Не удалось разместить пул здесь — это место находится за пределами карты',
            'unable_to_delete_pull'           => 'Не удалось удалить пул',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Регистрация прошла успешно.',
            'user_exists'             => 'Пользователь с таким именем уже существует %s. Может быть вы уже зарегистрированы?',
            'email_exists'            => 'Пользователь с таким электронным адресом уже существует %s. Может быть вы уже зарегистрированы?',
            'email_not_verified'      => 'Ваш электронный адрес ещё не подтверждён. Пожалуйста, подтвердите его в сервисе, через который Вы вошли (например, Discord), и повторите попытку.',
            'permission_denied'       => 'Невозможно зарегистрироваться - запрос отклонен. Пожалуйста, попробуйте снова.',
            'read_only_mode_enabled'  => 'Режим только для чтения включен. Вы не можете зарегистрироваться в настоящее время.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'Живая сессия сейчас обновляется. Пожалуйста, попробуйте еще раз.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Регистрация прошла успешно.',
        ],
        'legal_agreed_required' => 'Вы должны согласиться с пользовательским соглашением и политикой конфиденциальности для регистрации',
        'legal_agreed_accepted' => 'Вы должны согласиться с пользовательским соглашением и политикой конфиденциальности для регистрации',
    ],
    'mappingversion' => [
        'created_successfully'      => 'Добавлена новая версия карты!',
        'created_bare_successfully' => 'Добавлена новая версия карты в черновом виде!',
        'deleted_successfully'      => 'Версия карты успешно удалена',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Неизвестное подземелье',
        'error'           => [
            'mdt_string_parsing_failed'            => 'Ошибка при разборе строки MDT. Вы действительно вставили строку MDT?',
            'mdt_string_format_not_recognized'     => 'Формат строки MDT не распознан.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser не установлен.',
            'invalid_mdt_string_exception'         => 'Недействительная строка MDT: %s',
            'invalid_mdt_string'                   => 'Недействительная строка MDT',
            'mdt_importer_not_configured_properly' => 'Импорт MDT настроен неправильно. Пожалуйста, свяжитесь с администратором по поводу этой проблемы.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'Невозможно сохранить путь',
            'unable_to_delete_path' => 'Невозможно удалить путь',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Ваш аккаунт Patreon успешно отвязан.',
            'link_successful'         => 'Ваш Patreon успешно связан. Спасибо!',
            'patreon_session_expired' => 'Ваша сессия Patreon истекла. Пожалуйста, попробуйте снова.',
            'session_expired'         => 'Ваша сессия истекла. Пожалуйста, попробуйте снова.',
            'patreon_error_occurred'  => 'Произошла ошибка на стороне Patreon. Пожалуйста, попробуйте позже.',
            'internal_error_occurred' => 'Произошла ошибка при обработке ответа Patreon - он, похоже, поврежден. Ошибка была зарегистрирована и будет устранена. Пожалуйста, попробуйте позже.',
            'link_cancelled'          => 'Привязка Вашего аккаунта Patreon была отменена.',
            'email_not_verified'      => 'Ваш аккаунт Patreon не был привязан, так как его электронный адрес ещё не подтверждён. Пожалуйста, подтвердите свой электронный адрес на Patreon и повторите попытку.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Ваш аккаунт Battle.net привязан, но на нем нет персонажей World of Warcraft.|{1} Ваш аккаунт Battle.net привязан, прочитан :count персонаж.|[2,*] Ваш аккаунт Battle.net привязан. Прочитано персонажей: :count.',
            'unlink_successful'        => 'Ваш аккаунт Battle.net отвязан, а Ваши персонажи удалены.',
            'link_cancelled'           => 'Ваш аккаунт Battle.net не был привязан, так как Вы не дали разрешение на Battle.net. Ничего не изменилось.',
            'session_expired'          => 'Эта привязка Battle.net истекла или уже была использована. Ничего не изменилось. Пожалуйста, попробуйте еще раз.',
            'read_only_mode_enabled'   => 'Сайт работает в режиме только для чтения, поэтому Ваш аккаунт Battle.net не был привязан. Пожалуйста, попробуйте позже.',
            'scope_missing'            => 'Battle.net не дал разрешения на чтение Ваших персонажей World of Warcraft. Ничего не изменилось. Пожалуйста, попробуйте еще раз и оставьте отмеченным разрешение на доступ к профилю World of Warcraft.',
            'needs_relog'              => 'Battle.net отказался предоставить список Ваших персонажей. Ничего не изменилось. Выйдите из аккаунта на сайте Battle.net, войдите снова и повторите попытку.',
            'region_failed'            => 'Battle.net не смог предоставить список Ваших персонажей в регионах: :regions. Ничего не изменилось. Пожалуйста, попробуйте позже.',
            'characters_skipped'       => 'Некоторых из Ваших персонажей не удалось прочитать, поэтому они не были добавлены или обновлены.',
            'characters_unreadable'    => 'Battle.net вернул Ваших персонажей, но ни одного из них не удалось прочитать. Ничего не изменилось. Пожалуйста, попробуйте позже.',
            'battlenet_error_occurred' => 'Произошла ошибка на стороне Battle.net. Ничего не изменилось. Пожалуйста, попробуйте позже.',
            'public_character_saved'   => 'Ваш публичный персонаж теперь: :character.',
            'public_character_cleared' => 'Ни один из Ваших персонажей не показывается публично.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (копия)',
        'flash'          => [
            'collection_created'             => 'Коллекция создана',
            'collection_updated'             => 'Коллекция обновлена',
            'collection_deleted'             => 'Коллекция удалена',
            'max_collections_reached'        => 'У Вас может быть не более :max коллекций.',
            'collection_duplicated'          => 'Коллекция скопирована. Пока Вы не измените, кому она видна, копию видите только Вы.',
            'collection_duplicated_left_out' => '{1} :count маршрут не был добавлен, так как не соответствует выбранному сезону.|[2,*] Маршрутов не добавлено, так как они не соответствуют выбранному сезону: :count.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'Пользователь с таким электронным адресом уже существует',
            'username_already_in_use'          => 'Пользователь с таким именем уже существует',
            'profile_updated'                  => 'Профиль обновлен',
            'unexpected_error_when_saving'     => 'Произошла непредвиденная ошибка при попытке сохранить ваш профиль.',
            'privacy_settings_updated'         => 'Настройки конфиденциальности обновлены',
            'notification_preferences_updated' => 'Настройки уведомлений обновлены',
            'creator_profile_updated'          => 'Профиль создателя обновлен',
            'password_changed'                 => 'Пароль изменен',
            'new_password_equals_old_password' => 'Новый пароль совпадает со старым паролем',
            'new_passwords_do_not_match'       => 'Новый пароль не совпадает',
            'current_password_is_incorrect'    => 'Текущий пароль неверен',
            'tag_created_successfully'         => 'Тег создан успешно',
            'tag_already_exists'               => 'Этот тег уже существует',
            'admins_cannot_delete_themselves'  => 'Админ не может удалить сам себя!',
            'account_deleted_successfully'     => 'Аккаунт успешно удален.',
            'error_deleting_account'           => 'Произошла ошибка. Пожалуйста, попробуйте еще раз.',
            'api_token_created'                => 'API-токен создан. Скопируйте его сейчас — он больше не будет показан.',
            'api_token_revoked'                => 'API-токен отозван',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'Не удалось добавить больше подарков без рекламы. Достигнут лимит.',
            'add_ad_free_giveaway_already_ad_free'      => 'Не удалось добавить подарки без рекламы, пользователь уже не видит рекламу благодаря собственной подписке Patreon.',
            'add_ad_free_giveaway_already_has_giveaway' => 'Не удалось добавить подарки без рекламы, пользователь уже не видит рекламу благодаря другому подарку.',
            'remove_ad_free_giveaway_not_found'         => 'Не удалось удалить подарок без рекламы - у пользователя в данный момент его нет.',
            'remove_ad_free_giveaway_not_yours'         => 'Не удалось удалить подарок без рекламы, который был предоставлен не вами.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Сезон создан',
            'season_updated' => 'Сезон обновлен',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'Невозможно сохранить способность',
        ],
        'flash' => [
            'spell_updated' => 'Способность обновлена',
            'spell_created' => 'Способность создана',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Команда обновлена',
            'team_created'                        => 'Команда создана',
            'unable_to_find_team_for_invite_code' => 'Невозможно найти команду, связанную с этим кодом приглашения',
            'invite_accept_success'               => 'Теперь ты член команды %s.',
            'tag_created_successfully'            => 'Тег успешно создан',
            'tag_already_exists'                  => 'Этот тег уже существует',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Аккаунт успешно удален.',
            'account_deletion_error'            => 'Произошла ошибка. Пожалуйста, попробуйте еще раз.',
            'user_is_not_a_patron'              => 'Этот пользователь не подписчик Patron',
            'all_benefits_granted_successfully' => 'Все преимущества успешно предоставлены.',
            'error_granting_all_benefits'       => 'Произошла ошибка при попытке предоставить все преимущества.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Маршрут подземелья успешно обновлен.',
                'deleted' => 'Маршрут подземелья успешно удален.',
                'claimed' => 'Маршрут подземелья успешно закреплен за вами. Теперь вы его владелец.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'Все уведомления отмечены как прочитанные',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Строки боевого журнала успешно сохранены.',
            'duplicate_batch' => 'Повторный порядковый номер пакета данных, пропущено.',
        ],
    ],

];
