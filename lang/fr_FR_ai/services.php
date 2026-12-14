<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => 'Tirage %d',
                    'raid_markers' => 'Marqueurs de raid',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'Impossible de trouver l\'équivalent MDT pour l\'ennemi Keystone.guru avec le PNJ %s (enemy_id: %d, npc_id: %d).',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => 'Cela indique que votre route tue un ennemi dont le PNJ est connu de MDT, mais Keystone.guru n\'a pas encore couplé cet ennemi à un équivalent MDT (ou il n\'existe pas dans MDT).',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => 'Ce tirage a été supprimé car tous les ennemis sélectionnés n\'ont pas pu être trouvés dans MDT, entraînant un tirage vide.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => 'Impossible de trouver l\'équivalent MDT pour l\'ennemi portant le marqueur de raid %s (npc_id : %s).',
                'unable_to_place_kill_zone_spells_note'             => 'Les sorts assignés à ce pull n\'ont pas été exportés : ils sont exportés sous forme de note MDT à côté du pull, mais ce pull n\'a ni ennemis ni zone de combat où placer cette note.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => 'Obélisques éveillés',
                    'pulls'             => 'Tirages',
                    'notes'             => 'Notes',
                    'arrows'            => 'Flèches',
                    'lines'             => 'Lignes',
                    'brushlines'        => 'Lignes',
                    'paths'             => 'Chemins',
                    'pull'              => 'Tirage %d',
                    'object'            => 'Objet %d',
                    'raid_markers'      => 'Marqueurs de raid',
                    'mdt_string'        => 'Chaîne MDT',
                ],
                'mdt_string_pasted_twice'                              => 'Cette chaîne MDT semble avoir été collée deux fois. Seule la première route qu\'elle contient est importée.',
                'mdt_string_pasted_twice_details'                      => 'Si ce n\'est pas la route que vous vouliez, videz le champ et collez la chaîne de MDT une seule fois.',
                'object_out_of_bounds'                                 => 'Impossible de placer le commentaire : impossible de placer le commentaire ":comment" l\'objet est hors limites.',
                'line_out_of_bounds'                                   => 'Impossible de placer la ligne : tous ses points sont hors limites.',
                'arrow_out_of_bounds'                                  => 'Impossible de placer la flèche : tous ses points sont hors limites.',
                'line_too_long'                                        => 'Impossible d\'importer une ligne : elle comporte plus de points que Keystone.guru ne peut en enregistrer pour une seule ligne.',
                'limit_reached_pulls'                                  => 'Impossible d\'importer la route : plus que le maximum de :limit tirages.',
                'limit_reached_brushlines'                             => 'Impossible d\'importer la route : plus que le maximum de :limit lignes.',
                'limit_reached_paths'                                  => 'Impossible d\'importer la route : plus que le maximum de :limit chemins.',
                'limit_reached_arrows'                                 => 'Impossible d\'importer la route : le nombre maximal de :limit flèches est dépassé.',
                'limit_reached_notes'                                  => 'Impossible d\'importer la route : plus que le maximum de :limit notes.',
                'unable_to_find_floor_for_object'                      => 'Impossible de trouver l\'étage de Keystone.guru qui correspond à l\'ID d\'étage MDT %d.',
                'unable_to_find_floor_for_object_details'              => 'Cela indique que MDT a un étage que Keystone.guru n\'a pas.',
                'unable_to_find_mdt_enemy_for_clone_index'             => 'Impossible de trouver l\'ennemi MDT pour l\'index de clone %s et l\'index de PNJ %s.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => 'Cela indique que MDT a cartographié un ennemi qui n\'est pas encore connu dans Keystone.guru.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'Impossible de trouver l\'équivalent Keystone.guru pour l\'ennemi MDT %s avec le PNJ %s (id: %s).',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => 'Cela indique que votre itinéraire tue un ennemi dont le PNJ est connu de Keystone.guru, mais Keystone.guru n\'a pas encore cartographié cet ennemi.',
                'unable_to_find_awakened_enemy_for_final_boss'         => 'Impossible de trouver l\'ennemi éveillé %s (%s) chez le boss final dans %s.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => 'Cela indique que Keystone.guru a une erreur de cartographie qui devra être corrigée. Envoyez-moi l\'avertissement ci-dessus et je le corrigerai.',
                'unable_to_find_enemies_pull_skipped'                  => 'Échec à trouver des ennemis a entraîné un pull sauté.',
                'unable_to_find_enemies_pull_skipped_details'          => 'Cela peut indiquer que MDT a récemment eu une mise à jour qui n\'est pas encore intégrée dans Keystone.guru.',
                'unable_to_find_awakened_obelisks'                     => 'Impossible de trouver des Obélisques éveillés pour votre combinaison donjon/semaine. Vos sauts d\'Obélisque éveillé ne seront pas importés.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'Impossible d\'importer l\'Obélisque éveillé :name, il est sur un étage différent de l\'Obélisque lui-même. Keystone.guru ne le prend pas en charge pour le moment.',
                'unable_to_find_awakened_obelisk_enemy'                => 'Impossible d\'importer l\'Obélisque éveillé :name, son ennemi n\'a pas pu être résolu pour votre combinaison donjon/semaine.',
                'unable_to_decode_mdt_import_string'                   => 'Impossible de décoder la chaîne d\'importation MDT',
                'unable_to_validate_mdt_import_string'                 => 'Impossible de valider la chaîne d\'importation MDT',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => 'Tous les donjons',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => 'Une chaîne MDT ne peut pas être importée dans un brouillon. Importez-la plutôt dans la route à laquelle appartient ce brouillon.',
            'mdt_import_route_is_sandbox'   => 'Une chaîne MDT ne peut pas être importée dans une route temporaire. Enregistrez d\'abord la route, ou importez la chaîne comme nouvelle route.',
            'mdt_import_pending_draft'      => 'Cette route a déjà un brouillon. Abandonnez-le pour importer la chaîne MDT, ou appliquez ou abandonnez d\'abord le brouillon.',
            'mdt_import_draft_changed'      => 'Le brouillon de cette route a été remplacé après que vous avez choisi de l\'abandonner, donc rien n\'a été modifié. Rechargez la page pour examiner le brouillon actuel avant d\'importer à nouveau.',
            'mdt_import_other_dungeon'      => 'Cette chaîne MDT concerne :stringDungeon, mais cette route concerne :routeDungeon. Importez plutôt une chaîne pour :routeDungeon.',
            'mdt_import_string_has_errors'  => 'Cette chaîne MDT ne peut pas être importée : :errors Rien n\'a été modifié.',
            'mdt_import_other_game_version' => 'Cette chaîne MDT n\'a pas pu être associée à la version du jeu de cette route, donc rien n\'a été modifié.',
            'mdt_import_outdated_mapping'   => 'Cette chaîne MDT a été créée avec une version obsolète de Mythic Dungeon Tools. Importez-la dans une version à jour de Mythic Dungeon Tools, corrigez-y la route et exportez-la à nouveau.',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => 'Impossible de vérifier le journal de combat : :error',
            'processing_error' => 'Impossible de traiter le journal de combat : :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'PNJ non mappé',
                'no_enemy_in_range'    => 'Aucun ennemi à portée',
                'enemies_exhausted'    => 'Davantage d\'ennemis en jeu que dans le mapping',
                'wrong_floor_artifact' => 'Probablement un artefact dû à un étage incorrect',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc est totalement absent de cette version de mapping, alors qu\'il a été engagé :count fois sur :routes routes à cet endroit. Ajoutez-le (ou son pack) ici.',
                'no_enemy_in_range'    => 'Le :npc mappé le plus proche (ennemi :enemy_id) se trouve à :distance yards, au-delà de la portée d\'engagement de :range yards. Il manque probablement un pack de :npc ici, ou il est mappé au mauvais endroit.',
                'enemies_exhausted'    => ':enemies :npc sont mappés à portée, mais les routes échouent tout de même ici environ :avg fois chacune : le jeu contient probablement plus de :npc dans ce pack que le mapping.',
                'wrong_floor_artifact' => 'Aucun :npc n\'est à portée à cet étage, mais il y en a un à moins de :distance yards à un autre étage. L\'étage enregistré est déduit du PNJ précédent dans le journal de combat ; cette déduction est donc très probablement à l\'origine du problème. Vérifiez ce point avant de modifier le mapping.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => 'Mappé au mauvais endroit',
                'converged' => 'Rejoint le groupe avant d\'être journalisé',
                'scatter'   => 'Dispersé',
            ],
            'subject' => [
                'pack'  => 'le pack :group (id :pack_id)',
                'enemy' => 'l\'ennemi :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => 'Engagé à :distance yards de l\'endroit où :subject est mappé (itinéraires : :routes, soit :share% du total), toujours dans la même direction et en conservant sa forme. Déplacez :subject là où il est engagé.',
                'displaced_shape_unknown' => 'Engagé à :distance yards de l\'endroit où :subject est mappé (itinéraires : :routes, soit :share% du total), toujours dans la même direction. Trop peu de ses ennemis ont été associés pour savoir s\'il a conservé sa forme ou s\'est regroupé : vérifiez-le avant de déplacer :subject là où il est engagé.',
                'converged'               => 'Engagé à :distance yards de l\'endroit où :subject est mappé (itinéraires : :routes, soit :share% du total), mais regroupé (rapport de forme :ratio) : il court vers le groupe avant son premier événement journalisé, c\'est donc là que le groupe combat. Ne modifiez pas le mapping.',
                'scatter'                 => 'Engagé en moyenne à :distance yards de l\'endroit où :subject est mappé (itinéraires : :routes), mais dans toutes les directions (cohérence :consistency). Body pulls ou patrouilles - rien à déplacer.',
            ],
        ],
    ],

];
