<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => 'Jalar %d',
                    'raid_markers' => 'Marcadores de banda',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'No se puede encontrar un equivalente de MDT para el enemigo de Keystone.guru con NPC %s (enemy_id: %d, npc_id: %d).',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => 'Esto indica que tu ruta mata a un enemigo cuyo NPC es conocido por MDT, pero Keystone.guru aún no ha acoplado a ese enemigo con un equivalente de MDT (o no existe en MDT).',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => 'Este jalón ha sido eliminado ya que no se pudieron encontrar todos los enemigos seleccionados en MDT, resultando en un jalón vacío.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => 'No se pudo encontrar el equivalente de MDT para el enemigo con el marcador de banda %s (npc_id: %s).',
                'unable_to_place_kill_zone_spells_note'             => 'Los hechizos asignados a este pull no se han exportado: se exportan como una nota de MDT junto al pull, pero este pull no tiene enemigos ni un área donde colocar esa nota.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => 'Obeliscos Despertados',
                    'pulls'             => 'Jalones',
                    'notes'             => 'Notas',
                    'arrows'            => 'Flechas',
                    'lines'             => 'Líneas',
                    'brushlines'        => 'Líneas',
                    'paths'             => 'Caminos',
                    'pull'              => 'Jalar %d',
                    'object'            => 'Objeto %d',
                    'raid_markers'      => 'Marcadores de banda',
                    'mdt_string'        => 'Cadena MDT',
                ],
                'mdt_string_pasted_twice'                              => 'Parece que esta cadena MDT se pegó dos veces. Solo se importa la primera ruta que contiene.',
                'mdt_string_pasted_twice_details'                      => 'Si esa no es la ruta que querías, borra el campo y pega la cadena de MDT una sola vez.',
                'object_out_of_bounds'                                 => 'No se puede colocar el comentario: no se pudo colocar el comentario ":comment" el objeto está fuera de límites.',
                'line_out_of_bounds'                                   => 'No se puede colocar la línea: todos sus puntos están fuera de los límites.',
                'arrow_out_of_bounds'                                  => 'No se puede colocar la flecha: todos sus puntos están fuera de los límites.',
                'line_too_long'                                        => 'No se puede importar una línea: tiene más puntos de los que Keystone.guru puede guardar para una sola línea.',
                'limit_reached_pulls'                                  => 'No se puede importar la ruta: más del máximo de :limit jalones.',
                'limit_reached_brushlines'                             => 'No se puede importar la ruta: más del máximo de :limit líneas.',
                'limit_reached_paths'                                  => 'No se puede importar la ruta: más del máximo de :limit caminos.',
                'limit_reached_arrows'                                 => 'No se pudo importar la ruta: más del máximo de :limit flechas.',
                'limit_reached_notes'                                  => 'No se puede importar la ruta: más del máximo de :limit notas.',
                'unable_to_find_floor_for_object'                      => 'No se puede encontrar un piso de Keystone.guru que coincida con el ID de piso de MDT %d.',
                'unable_to_find_floor_for_object_details'              => 'Esto indica que MDT tiene un piso que Keystone.guru no tiene.',
                'unable_to_find_mdt_enemy_for_clone_index'             => 'No se puede encontrar un enemigo MDT para el índice de clon %s y el índice de npc %s.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => 'Esto indica que MDT ha mapeado a un enemigo que aún no es conocido en Keystone.guru.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'No se puede encontrar un equivalente de Keystone.guru para el enemigo MDT %s con NPC %s (id: %s).',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => 'Esto indica que tu ruta mata a un enemigo cuyo NPC es conocido por Keystone.guru, pero Keystone.guru aún no ha mapeado a ese enemigo.',
                'unable_to_find_awakened_enemy_for_final_boss'         => 'No se puede encontrar el Enemigo Despertado %s (%s) en el jefe final en %s.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => 'Esto indica que Keystone.guru tiene un error de mapeo que necesitará ser corregido. Envía la advertencia anterior y la corregiré.',
                'unable_to_find_enemies_pull_skipped'                  => 'La imposibilidad de encontrar enemigos resultó en un jalón omitido.',
                'unable_to_find_enemies_pull_skipped_details'          => 'Esto puede indicar que MDT tuvo una actualización reciente que aún no está integrada en Keystone.guru.',
                'unable_to_find_awakened_obelisks'                     => 'No se pueden encontrar Obeliscos Despertados para tu combinación de calabozo/semana. Tus saltos de Obelisco Despertado no se importarán.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'No se puede importar el Obelisco Despertado :name, está en un piso diferente al del Obelisco mismo. Keystone.guru no admite esto en este momento.',
                'unable_to_find_awakened_obelisk_enemy'                => 'No se pudo importar el Obelisco Despertado :name; no se pudo resolver su enemigo con tu combinación de mazmorra/semana.',
                'unable_to_decode_mdt_import_string'                   => 'No se puede decodificar la cadena de importación MDT',
                'unable_to_validate_mdt_import_string'                 => 'No se puede validar la cadena de importación MDT',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => 'Todas las mazmorras',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => 'No se puede importar una cadena MDT en un borrador. Mejor impórtala en la ruta a la que pertenece este borrador.',
            'mdt_import_route_is_sandbox'   => 'No se puede importar una cadena MDT en una ruta temporal. Primero guarda la ruta, o importa la cadena como una ruta nueva.',
            'mdt_import_pending_draft'      => 'Esta ruta ya tiene un borrador. Descártalo para importar la cadena MDT, o primero aplica o descarta el borrador.',
            'mdt_import_draft_changed'      => 'El borrador de esta ruta fue reemplazado después de que elegiste descartarlo, así que no se cambió nada. Recarga la página para revisar el borrador actual antes de volver a importar.',
            'mdt_import_other_dungeon'      => 'Esta cadena MDT es para :stringDungeon, pero esta ruta es para :routeDungeon. Mejor importa una cadena para :routeDungeon.',
            'mdt_import_string_has_errors'  => 'No se puede importar esta cadena MDT: :errors No se cambió nada.',
            'mdt_import_other_game_version' => 'No se pudo asociar esta cadena MDT a la versión del juego de esta ruta, así que no se cambió nada.',
            'mdt_import_outdated_mapping'   => 'Esta cadena MDT se creó con una versión desactualizada de Mythic Dungeon Tools. Impórtala en un Mythic Dungeon Tools actualizado, corrige la ruta ahí y vuelve a exportarla.',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => 'No se puede verificar el registro de combate: :error',
            'processing_error' => 'No se puede procesar el registro de combate: :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'NPC no mapeado',
                'no_enemy_in_range'    => 'Ningún enemigo dentro del alcance',
                'enemies_exhausted'    => 'Más en el juego que en el mapeo',
                'wrong_floor_artifact' => 'Probable artefacto de asignación al piso equivocado',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc no aparece en absoluto en esta versión de mapeo, pero aun así entró en combate :count veces en esta ubicación a lo largo de :routes rutas. Agrégalo (o agrega su pack) aquí.',
                'no_enemy_in_range'    => 'El :npc mapeado más cercano (enemigo :enemy_id) está a :distance yardas, más allá del alcance de combate de :range yardas. Probablemente falte aquí un pack de :npc, o está mapeado en el lugar equivocado.',
                'enemies_exhausted'    => 'Hay :enemies :npc mapeados dentro del alcance, pero las rutas siguen fallando aquí aproximadamente :avg veces cada una: probablemente haya más :npc en este pack dentro del juego que en el mapeo.',
                'wrong_floor_artifact' => 'No hay ningún :npc dentro del alcance en este piso, pero hay uno a menos de :distance yardas en otro piso. El piso registrado se infiere a partir del NPC anterior en el registro, así que lo más probable es que se deba a esa inferencia; verifícalo antes de cambiar el mapeo.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => 'Mapeado en el lugar equivocado',
                'converged' => 'Corre hacia el grupo antes de quedar registrado',
                'scatter'   => 'Disperso',
            ],
            'subject' => [
                'pack'  => 'el pack :group (id :pack_id)',
                'enemy' => 'el enemigo :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => 'El combate empezó a :distance yardas de donde está mapeado :subject (rutas: :routes, el :share% del total), siempre en la misma dirección y manteniendo su forma. Mueve :subject a donde empieza el combate.',
                'displaced_shape_unknown' => 'El combate empezó a :distance yardas de donde está mapeado :subject (rutas: :routes, el :share% del total), siempre en la misma dirección. Se asignaron muy pocos de sus enemigos para saber si mantuvo su forma o se agrupó, así que revísalo antes de mover :subject a donde empieza el combate.',
                'converged'               => 'El combate empezó a :distance yardas de donde está mapeado :subject (rutas: :routes, el :share% del total), pero agrupado (proporción de forma :ratio): corre hacia el grupo antes de su primer evento registrado, así que es aquí donde lucha el grupo. No toques el mapeo.',
                'scatter'                 => 'El combate empezó en promedio a :distance yardas de donde está mapeado :subject (rutas: :routes), pero en todas las direcciones (consistencia :consistency). Body pulls o patrullas: no hay nada que mover.',
            ],
        ],
    ],

];
