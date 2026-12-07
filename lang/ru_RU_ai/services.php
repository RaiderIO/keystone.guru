<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => 'Захват %d',
                    'raid_markers' => 'Рейдовые метки',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'Невозможно найти эквивалент MDT для врага Keystone.guru с NPC %s (enemy_id: %d, npc_id: %d).',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => 'Это указывает на то, что ваш маршрут убивает врага, NPC которого известен MDT, но Keystone.guru еще не связал этого врага с эквивалентом MDT (или он не существует в MDT).',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => 'Этот захват был удален, так как все выбранные враги не были найдены в MDT, что привело к пустому захвату.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => 'Не удалось найти эквивалент MDT для врага с рейдовой меткой %s (npc_id: %s).',
                'unable_to_place_kill_zone_spells_note'             => 'Заклинания, назначенные этому пулу, не были экспортированы: они экспортируются как заметка MDT рядом с пулом, но у этого пула нет ни врагов, ни области зачистки, где можно было бы разместить эту заметку.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => 'Пробужденные обелиски',
                    'pulls'             => 'Захваты',
                    'notes'             => 'Заметки',
                    'arrows'            => 'Стрелки',
                    'lines'             => 'Линии',
                    'pull'              => 'Захват %d',
                    'object'            => 'Объект %d',
                    'raid_markers'      => 'Рейдовые метки',
                ],
                'object_out_of_bounds'                                 => 'Невозможно разместить комментарий: невозможно разместить комментарий ":comment", объект вне границ.',
                'line_out_of_bounds'                                   => 'Невозможно разместить линию: все ее точки находятся вне границ.',
                'arrow_out_of_bounds'                                  => 'Невозможно разместить стрелку: все ее точки находятся вне границ.',
                'line_too_long'                                        => 'Невозможно импортировать линию: в ней больше точек, чем Keystone.guru может сохранить для одной линии.',
                'limit_reached_pulls'                                  => 'Невозможно импортировать маршрут: превышено максимальное количество :limit подтягиваний.',
                'limit_reached_brushlines'                             => 'Невозможно импортировать маршрут: превышено максимальное количество :limit линий.',
                'limit_reached_paths'                                  => 'Невозможно импортировать маршрут: превышено максимальное количество :limit путей.',
                'limit_reached_arrows'                                 => 'Не удалось импортировать маршрут: больше максимально допустимых :limit стрелок.',
                'limit_reached_notes'                                  => 'Невозможно импортировать маршрут: превышено максимальное количество :limit заметок.',
                'unable_to_find_floor_for_object'                      => 'Не удалось найти этаж Keystone.guru, соответствующий идентификатору этажа MDT %d.',
                'unable_to_find_floor_for_object_details'              => 'Это указывает на то, что MDT имеет этаж, которого нет в Keystone.guru.',
                'unable_to_find_mdt_enemy_for_clone_index'             => 'Не удалось найти врага MDT для индекса клона %s и индекса npc %s.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => 'Это указывает на то, что MDT отобразил врага, который еще не известен в Keystone.guru.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'Невозможно найти эквивалент Keystone.guru для врага MDT %s с NPC %s (id: %s).',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => 'Это указывает на то, что ваш маршрут убивает врага, NPC которого известен Keystone.guru, но этот враг еще не отображен в Keystone.guru.',
                'unable_to_find_awakened_enemy_for_final_boss'         => 'Невозможно найти Пробужденного врага %s (%s) у финального босса в %s.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => 'Это указывает на ошибку в карте Keystone.guru, которую нужно исправить. Отправьте вышеуказанное предупреждение мне, и я его исправлю.',
                'unable_to_find_enemies_pull_skipped'                  => 'Невозможность найти врагов привела к пропуску подтягивания.',
                'unable_to_find_enemies_pull_skipped_details'          => 'Это может указывать на то, что MDT недавно обновился, но еще не интегрирован в Keystone.guru.',
                'unable_to_find_awakened_obelisks'                     => 'Невозможно найти Пробужденные Обелиски для вашей комбинации подземелья/недели. Ваши пропуски Пробужденных Обелисков не будут импортированы.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'Невозможно импортировать Пробужденный Обелиск :name, он находится на другом этаже, чем сам Обелиск. Keystone.guru в настоящее время это не поддерживает.',
                'unable_to_find_awakened_obelisk_enemy'                => 'Не удалось импортировать Пробужденный обелиск :name, его врага не удалось определить для вашей комбинации подземелья и недели.',
                'unable_to_decode_mdt_import_string'                   => 'Невозможно декодировать строку импорта MDT',
                'unable_to_validate_mdt_import_string'                 => 'Невозможно подтвердить строку импорта MDT',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => 'Все подземелья',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => '',
            'mdt_import_route_is_sandbox'   => '',
            'mdt_import_pending_draft'      => '',
            'mdt_import_draft_changed'      => '',
            'mdt_import_other_dungeon'      => '',
            'mdt_import_string_has_errors'  => '',
            'mdt_import_other_game_version' => '',
            'mdt_import_outdated_mapping'   => '',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => 'Невозможно проверить журнал боя: :error',
            'processing_error' => 'Невозможно обработать журнал боя: :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'НПЦ не размечен',
                'no_enemy_in_range'    => 'Нет врагов в радиусе',
                'enemies_exhausted'    => 'В игре больше, чем в разметке',
                'wrong_floor_artifact' => 'Вероятно, артефакт неверного уровня',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc вообще отсутствует в этой версии карты, но здесь с ним вступали в бой :count раз в :routes маршрутах. Добавьте его (или его пак) в этой точке.',
                'no_enemy_in_range'    => 'Ближайший размеченный :npc (враг :enemy_id) находится в :distance ярд. отсюда, за пределами радиуса вступления в бой :range ярд. Скорее всего, здесь не хватает пака :npc или он размечен не в том месте.',
                'enemies_exhausted'    => 'Размеченных :npc в радиусе: :enemies, но на каждом маршруте здесь всё равно происходит в среднем около :avg сбоев — вероятно, в этом паке в игре больше :npc, чем в разметке.',
                'wrong_floor_artifact' => 'На этом уровне :npc в радиусе нет, но есть один в пределах :distance ярд. на другом уровне. Записанный уровень определяется по предыдущему НПЦ в логе, поэтому это, скорее всего, результат такого определения — проверьте это, прежде чем менять разметку.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => 'Размечен не в том месте',
                'converged' => 'Подбегает к группе до записи в лог',
                'scatter'   => 'Разброс',
            ],
            'subject' => [
                'pack'  => 'Пак :group (id :pack_id)',
                'enemy' => 'Враг :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => ':subject вступал в бой в :distance ярд. от места разметки (маршрутов: :routes, :share% от всех), всегда в одном и том же направлении и сохраняя форму. Объект «:subject» следует переместить туда, где начинается бой.',
                'displaced_shape_unknown' => ':subject вступал в бой в :distance ярд. от места разметки (маршрутов: :routes, :share% от всех), всегда в одном и том же направлении. Сопоставлено слишком мало его врагов, чтобы понять, сохранил ли он форму или сбился в кучу, поэтому проверьте это, прежде чем :subject будет перемещен туда, где начинается бой.',
                'converged'               => ':subject вступал в бой в :distance ярд. от места разметки (маршрутов: :routes, :share% от всех), но сбившись в кучу (коэффициент формы :ratio): он подбегает к группе до своего первого события в логе, так что именно здесь группа и сражается. Разметку оставьте без изменений.',
                'scatter'                 => ':subject в среднем вступал в бой в :distance ярд. от места разметки (маршрутов: :routes), но во всех направлениях (согласованность :consistency). Это пулы телом или патрули - перемещать нечего.',
            ],
        ],
    ],

];
