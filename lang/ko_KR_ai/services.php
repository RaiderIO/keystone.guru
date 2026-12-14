<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => '풀 %d',
                    'raid_markers' => '공격대 마커',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => 'NPC %s (enemy_id: %d, npc_id: %d)와 일치하는 Keystone.guru 적에 대한 MDT 등가물을 찾을 수 없습니다.',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => '이것은 귀하의 경로가 MDT에 알려진 NPC의 적을 처치하지만 Keystone.guru가 아직 그 적을 MDT 등가물과 연결하지 않았거나 MDT에 존재하지 않음을 나타냅니다.',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => '선택한 모든 적을 MDT에서 찾을 수 없어 비어 있는 풀로 인해 이 풀은 삭제되었습니다.',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => '%s 공격대 마커가 있는 적에 대한 MDT 등가물을 찾을 수 없습니다 (npc_id: %s).',
                'unable_to_place_kill_zone_spells_note'             => '이 풀에 지정된 주문은 내보내지지 않았습니다. 해당 주문은 풀 옆의 MDT 메모로 내보내지지만, 이 풀에는 그 메모를 배치할 적이나 처치 구역이 없습니다.',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => '각성된 오벨리스크',
                    'pulls'             => '풀',
                    'notes'             => '노트',
                    'arrows'            => '화살표',
                    'lines'             => '선',
                    'brushlines'        => '선',
                    'paths'             => '경로선',
                    'pull'              => '풀 %d',
                    'object'            => '객체 %d',
                    'raid_markers'      => '공격대 마커',
                    'mdt_string'        => 'MDT 문자열',
                ],
                'mdt_string_pasted_twice'                              => '이 MDT 문자열은 두 번 붙여넣은 것으로 보입니다. 그 안의 첫 번째 경로만 가져옵니다.',
                'mdt_string_pasted_twice_details'                      => '원하신 경로가 아니라면 입력란을 비우고 MDT의 문자열을 한 번만 붙여넣으세요.',
                'object_out_of_bounds'                                 => '주석을 추가할 수 없음: ":comment" 객체가 범위를 벗어났습니다.',
                'line_out_of_bounds'                                   => '선을 배치할 수 없음: 모든 점이 범위를 벗어났습니다.',
                'arrow_out_of_bounds'                                  => '화살표를 배치할 수 없음: 모든 점이 범위를 벗어났습니다.',
                'line_too_long'                                        => '선을 가져올 수 없음: Keystone.guru가 선 하나에 저장할 수 있는 것보다 점이 많습니다.',
                'limit_reached_pulls'                                  => '경로를 가져올 수 없음: :limit 풀을 초과함.',
                'limit_reached_brushlines'                             => '경로를 가져올 수 없음: :limit 라인을 초과함.',
                'limit_reached_paths'                                  => '경로를 가져올 수 없음: :limit 경로를 초과함.',
                'limit_reached_arrows'                                 => '경로를 가져올 수 없습니다: 최대 :limit개의 화살표를 초과했습니다.',
                'limit_reached_notes'                                  => '경로를 가져올 수 없음: :limit 노트를 초과함.',
                'unable_to_find_floor_for_object'                      => 'MDT 층 ID %d와 일치하는 Keystone.guru 층을 찾을 수 없습니다.',
                'unable_to_find_floor_for_object_details'              => '이것은 MDT에 Keystone.guru가 가지고 있지 않은 층이 있음을 나타냅니다.',
                'unable_to_find_mdt_enemy_for_clone_index'             => '클론 인덱스 %s 및 npc 인덱스 %s에 대한 MDT 적을 찾을 수 없습니다.',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => '이것은 MDT가 아직 Keystone.guru에 알려지지 않은 적을 매핑했음을 나타냅니다.',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => 'NPC %s (id: %s)를 가진 MDT 적 %s에 대한 Keystone.guru 등가물을 찾을 수 없습니다.',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => '이것은 귀하의 경로가 Keystone.guru에 알려진 NPC가 있는 적을 처치하지만, Keystone.guru에는 아직 해당 적이 매핑되지 않았음을 나타냅니다.',
                'unable_to_find_awakened_enemy_for_final_boss'         => '최종 보스에서 %s (%s)에 대한 각성된 적을 찾을 수 없습니다.',
                'unable_to_find_awakened_enemy_for_final_boss_details' => '이것은 Keystone.guru에 수정이 필요한 매핑 오류가 있음을 나타냅니다. 위의 경고를 저에게 보내주시면 수정하겠습니다.',
                'unable_to_find_enemies_pull_skipped'                  => '적을 찾지 못해 풀링이 건너뛰어졌습니다.',
                'unable_to_find_enemies_pull_skipped_details'          => '이것은 MDT가 최근 업데이트되었지만 아직 Keystone.guru에 통합되지 않았음을 나타낼 수 있습니다.',
                'unable_to_find_awakened_obelisks'                     => '던전/주 조합에 대한 Awakened Obelisks를 찾을 수 없습니다. Awakened Obelisk 건너뛰기가 가져오지 않습니다.',
                'unable_to_find_awakened_obelisk_different_floor'      => 'Awakened Obelisk :name을 가져올 수 없습니다. 이는 Obelisk 자체와 다른 층에 있습니다. 현재 Keystone.guru는 이를 지원하지 않습니다.',
                'unable_to_find_awakened_obelisk_enemy'                => '각성된 오벨리스크 :name을(를) 가져올 수 없습니다. 던전/주 조합에서 해당 적을 확인할 수 없습니다.',
                'unable_to_decode_mdt_import_string'                   => 'MDT 가져오기 문자열을 디코딩할 수 없음',
                'unable_to_validate_mdt_import_string'                 => 'MDT 가져오기 문자열을 검증할 수 없습니다',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => '모든 던전',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => '초안에는 MDT 문자열을 가져올 수 없습니다. 대신 이 초안이 속한 경로로 가져오세요.',
            'mdt_import_route_is_sandbox'   => '임시 경로에는 MDT 문자열을 가져올 수 없습니다. 먼저 경로를 저장하거나, 문자열을 새 경로로 가져오세요.',
            'mdt_import_pending_draft'      => '이 경로에는 이미 초안이 있습니다. MDT 문자열을 가져오려면 초안을 폐기하거나, 먼저 초안을 적용 또는 폐기하세요.',
            'mdt_import_draft_changed'      => '폐기를 선택한 후 이 경로의 초안이 교체되었으므로 아무것도 변경되지 않았습니다. 다시 가져오기 전에 페이지를 새로 고쳐 현재 초안을 검토하세요.',
            'mdt_import_other_dungeon'      => '이 MDT 문자열은 :stringDungeon용이지만 이 경로는 :routeDungeon용입니다. 대신 :routeDungeon용 문자열을 가져오세요.',
            'mdt_import_string_has_errors'  => '이 MDT 문자열을 가져올 수 없습니다: :errors 아무것도 변경되지 않았습니다.',
            'mdt_import_other_game_version' => '이 MDT 문자열을 이 경로의 게임 버전과 일치시킬 수 없어 아무것도 변경되지 않았습니다.',
            'mdt_import_outdated_mapping'   => '이 MDT 문자열은 오래된 버전의 Mythic Dungeon Tools로 만들어졌습니다. 최신 Mythic Dungeon Tools로 가져와서 경로를 수정한 다음 다시 내보내세요.',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => '전투 로그를 확인할 수 없음: :error',
            'processing_error' => '전투 로그를 처리할 수 없음: :error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'NPC가 매핑되지 않음',
                'no_enemy_in_range'    => '범위 내에 적 없음',
                'enemies_exhausted'    => '게임 내 수가 매핑된 수보다 많음',
                'wrong_floor_artifact' => '잘못된 층으로 인한 오류일 가능성이 높음',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc이(가) 이 매핑 버전에 전혀 없는데도, 여기서 :routes개 경로에 걸쳐 :count회 교전했습니다. 이 위치에 해당 NPC(또는 그 묶음)를 추가하세요.',
                'no_enemy_in_range'    => '가장 가까운 매핑된 :npc(적 :enemy_id)은(는) :distance야드 떨어져 있어 :range야드의 교전 범위를 벗어납니다. 이 위치에서 :npc 묶음이 누락되었거나 잘못된 위치에 매핑되었을 가능성이 높습니다.',
                'enemies_exhausted'    => '범위 내에 매핑된 :npc이(가) :enemies마리 있지만, 경로마다 평균 약 :avg회 실패합니다. 게임 내 이 묶음에는 매핑된 수보다 더 많은 :npc이(가) 있을 가능성이 높습니다.',
                'wrong_floor_artifact' => '이 층의 범위 내에는 :npc이(가) 없지만, 다른 층의 :distance야드 이내에는 하나 있습니다. 기록된 층은 로그의 이전 NPC를 바탕으로 추론되므로, 층이 잘못 기록된 것은 이 추론 때문일 가능성이 높습니다. 매핑을 변경하기 전에 확인하세요.',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => '잘못된 위치에 매핑됨',
                'converged' => '기록 전에 그룹 쪽으로 달려옴',
                'scatter'   => '흩어짐',
            ],
            'subject' => [
                'pack'  => '묶음 :group (id :pack_id)',
                'enemy' => '적 :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => '경로 :routes개(전체의 :share%)에서 :subject은(는) 매핑된 위치로부터 :distance야드 떨어진 곳에서 교전했으며, 항상 같은 방향이었고 형태도 유지했습니다. :subject을(를) 교전 위치로 옮기세요.',
                'displaced_shape_unknown' => '경로 :routes개(전체의 :share%)에서 :subject은(는) 매핑된 위치로부터 :distance야드 떨어진 곳에서 교전했으며, 항상 같은 방향이었습니다. 매칭된 적이 너무 적어 형태를 유지했는지 한데 뭉쳤는지 판단할 수 없으므로, :subject을(를) 교전 위치로 옮기기 전에 어느 쪽인지 확인하세요.',
                'converged'               => '경로 :routes개(전체의 :share%)에서 :subject은(는) 매핑된 위치로부터 :distance야드 떨어진 곳에서 교전했지만, 한데 뭉쳐 있었습니다(형태 비율 :ratio). 첫 기록 이벤트 전에 그룹 쪽으로 달려오므로, 이곳은 그룹이 전투하는 위치입니다. 매핑은 그대로 두세요.',
                'scatter'                 => '경로 :routes개에서 :subject은(는) 매핑된 위치로부터 평균 :distance야드 떨어진 곳에서 교전했지만, 방향이 제각각이었습니다(일관성 :consistency). 몸으로 끈 풀이거나 순찰이므로 옮길 것이 없습니다.',
            ],
        ],
    ],

];
