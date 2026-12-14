<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => 'Puxada %d',
                    'raid_markers' => 'Marcadores de banda',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'Não foi possível encontrar o equivalente MDT para o inimigo do Keystone.guru com NPC %s (enemy_id: %d, npc_id: %d).',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => 'Isso indica que sua rota mata um inimigo cujo NPC é conhecido pelo MDT, mas o Keystone.guru ainda não associou esse inimigo a um equivalente MDT (ou ele não existe no MDT).',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => 'Esta puxada foi removida, pois todos os inimigos selecionados não puderam ser encontrados no MDT, resultando em uma puxada vazia.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => 'Não foi possível encontrar o equivalente no MDT para o inimigo com o marcador de banda %s (npc_id: %s).',
                'unable_to_place_kill_zone_spells_note'             => 'Os feitiços atribuídos a este pull não foram exportados: eles são exportados como uma nota do MDT ao lado do pull, mas este pull não tem inimigos nem área de abate onde posicionar essa nota.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => 'Obeliscos Despertados',
                    'pulls'             => 'Puxadas',
                    'notes'             => 'Notas',
                    'arrows'            => 'Setas',
                    'lines'             => 'Linhas',
                    'brushlines'        => 'Linhas',
                    'paths'             => 'Caminhos',
                    'pull'              => 'Puxada %d',
                    'object'            => 'Objeto %d',
                    'raid_markers'      => 'Marcadores de banda',
                    'mdt_string'        => 'String MDT',
                ],
                'mdt_string_pasted_twice'                              => 'Parece que esta string MDT foi colada duas vezes. Apenas a primeira rota contida nela é importada.',
                'mdt_string_pasted_twice_details'                      => 'Se essa não é a rota que você queria, limpe o campo e cole a string do MDT apenas uma vez.',
                'object_out_of_bounds'                                 => 'Não foi possível colocar o comentário: não foi possível colocar o comentário ":comment" objeto está fora dos limites.',
                'line_out_of_bounds'                                   => 'Não foi possível colocar a linha: todos os seus pontos estão fora dos limites.',
                'arrow_out_of_bounds'                                  => 'Não foi possível colocar a seta: todos os seus pontos estão fora dos limites.',
                'line_too_long'                                        => 'Não foi possível importar uma linha: ela tem mais pontos do que o Keystone.guru consegue armazenar para uma linha.',
                'limit_reached_pulls'                                  => 'Não foi possível importar a rota: mais do que o máximo de :limit puxadas.',
                'limit_reached_brushlines'                             => 'Não foi possível importar a rota: mais do que o máximo de :limit linhas.',
                'limit_reached_paths'                                  => 'Não foi possível importar a rota: mais do que o máximo de :limit caminhos.',
                'limit_reached_arrows'                                 => 'Não foi possível importar a rota: mais do que o máximo de :limit setas.',
                'limit_reached_notes'                                  => 'Não foi possível importar a rota: mais do que o máximo de :limit notas.',
                'unable_to_find_floor_for_object'                      => 'Não foi possível encontrar um andar do Keystone.guru que corresponda ao ID do andar do MDT %d.',
                'unable_to_find_floor_for_object_details'              => 'Isso indica que o MDT tem um andar que o Keystone.guru não possui.',
                'unable_to_find_mdt_enemy_for_clone_index'             => 'Não foi possível encontrar o inimigo MDT para o índice de clone %s e índice de npc %s.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => 'Isso indica que o MDT mapeou um inimigo que ainda não é conhecido no Keystone.guru.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'Não foi possível encontrar o equivalente do Keystone.guru para o inimigo MDT %s com NPC %s (id: %s).',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => 'Isso indica que sua rota mata um inimigo cujo NPC é conhecido pelo Keystone.guru, mas o Keystone.guru ainda não mapeou esse inimigo.',
                'unable_to_find_awakened_enemy_for_final_boss'         => 'Não foi possível encontrar o Inimigo Despertado %s (%s) no chefe final em %s.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => 'Isso indica que o Keystone.guru tem um erro de mapeamento que precisará ser corrigido. Envie o aviso acima para mim e eu o corrigirei.',
                'unable_to_find_enemies_pull_skipped'                  => 'Falha ao encontrar inimigos resultou em uma puxada ignorada.',
                'unable_to_find_enemies_pull_skipped_details'          => 'Isso pode indicar que o MDT teve uma atualização recente que ainda não foi integrada no Keystone.guru.',
                'unable_to_find_awakened_obelisks'                     => 'Não foi possível encontrar Obeliscos Despertos para a combinação da sua masmorra/semana. Seus saltos de Obelisco Desperto não serão importados.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'Não foi possível importar o Obelisco Desperto :name, ele está em um andar diferente do próprio Obelisco. O Keystone.guru não suporta isso no momento.',
                'unable_to_find_awakened_obelisk_enemy'                => 'Não foi possível importar o Obelisco Despertado :name; o inimigo dele não pôde ser identificado para essa combinação de masmorra/semana.',
                'unable_to_decode_mdt_import_string'                   => 'Não foi possível decodificar a string de importação MDT',
                'unable_to_validate_mdt_import_string'                 => 'Não foi possível validar a string de importação do MDT',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => 'Todas as masmorras',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => 'Uma string MDT não pode ser importada em um rascunho. Importe-a na rota à qual este rascunho pertence.',
            'mdt_import_route_is_sandbox'   => 'Uma string MDT não pode ser importada em uma rota temporária. Salve a rota primeiro ou importe a string como uma nova rota.',
            'mdt_import_pending_draft'      => 'Esta rota já tem um rascunho. Descarte-o para importar a string MDT, ou aplique ou descarte o rascunho primeiro.',
            'mdt_import_draft_changed'      => 'O rascunho desta rota foi substituído depois que você escolheu descartá-lo, então nada foi alterado. Recarregue a página para revisar o rascunho atual antes de importar novamente.',
            'mdt_import_other_dungeon'      => 'Esta string MDT é para :stringDungeon, mas esta rota é para :routeDungeon. Importe uma string para :routeDungeon.',
            'mdt_import_string_has_errors'  => 'Esta string MDT não pode ser importada: :errors Nada foi alterado.',
            'mdt_import_other_game_version' => 'Não foi possível associar esta string MDT à versão do jogo desta rota, então nada foi alterado.',
            'mdt_import_outdated_mapping'   => 'Esta string MDT foi criada com uma versão desatualizada do Mythic Dungeon Tools. Importe-a em um Mythic Dungeon Tools atualizado, corrija a rota lá e exporte-a novamente.',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => 'Não foi possível verificar o registro de combate: :error',
            'processing_error' => 'Não foi possível processar o registro de combate: :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'NPC não mapeado',
                'no_enemy_in_range'    => 'Nenhum inimigo ao alcance',
                'enemies_exhausted'    => 'Mais no jogo do que no mapeamento',
                'wrong_floor_artifact' => 'Provavelmente um artefato causado por um andar incorreto',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc não aparece em nenhum ponto desta versão de mapeamento, mas, ainda assim, foi engajado neste local. Número de engajamentos: :count; rotas analisadas: :routes. Adicione-o (ou o pacote dele) aqui.',
                'no_enemy_in_range'    => 'O :npc mapeado mais próximo (inimigo :enemy_id) está a :distance jardas, além do alcance de engajamento de :range jardas. Provavelmente falta um pacote de :npc aqui, ou ele está mapeado no lugar errado.',
                'enemies_exhausted'    => 'O mapeamento contém :npc dentro do alcance (total: :enemies), mas as rotas ainda apresentam falhas neste local (média por rota: :avg). O jogo provavelmente tem mais :npc neste pacote do que o mapeamento.',
                'wrong_floor_artifact' => 'Nenhum :npc está ao alcance neste andar, mas há um em outro andar a no máximo :distance jardas. O andar registrado é inferido com base no NPC anterior do registro, então isso muito provavelmente se deve a essa inferência; verifique antes de alterar o mapeamento.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => 'Mapeado no lugar errado',
                'converged' => 'Corre até o grupo antes de ser registrado',
                'scatter'   => 'Disperso',
            ],
            'subject' => [
                'pack'  => 'pacote :group (id :pack_id)',
                'enemy' => 'inimigo :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => 'Engajado a :distance jardas de onde :subject está mapeado (rotas: :routes, ou :share% do total), sempre na mesma direção e mantendo sua forma. Mova :subject para onde ele é engajado.',
                'displaced_shape_unknown' => 'Engajado a :distance jardas de onde :subject está mapeado (rotas: :routes, ou :share% do total), sempre na mesma direção. Poucos dos seus inimigos tiveram correspondência para dizer se ele manteve a forma ou se agrupou, então verifique qual é o caso antes de mover :subject para onde ele é engajado.',
                'converged'               => 'Engajado a :distance jardas de onde :subject está mapeado (rotas: :routes, ou :share% do total), mas agrupado (proporção de forma :ratio): ele corre até o grupo antes do seu primeiro evento registrado, então é ali que o grupo luta. Deixe o mapeamento como está.',
                'scatter'                 => 'Engajado em média a :distance jardas de onde :subject está mapeado (rotas: :routes), mas em todas as direções (consistência :consistency). Body pulls ou patrulhas - nada a mover.',
            ],
        ],
    ],

];
