<?php

return [

    'mdt' => [
        'io' => [
            'export_string' => [
                'category' => [
                    'pull'         => '拉取 %d',
                    'raid_markers' => '团队标记',
                ],
                'unable_to_find_mdt_enemy_for_kg_enemy'             => '无法找到 Keystone.guru 敌人对应的 MDT 敌人，NPC %s（enemy_id: %d, npc_id: %d）。',
                'unable_to_find_mdt_enemy_for_kg_enemy_details'     => '这表明您的路线中击杀了一个 MDT 已知的敌人 NPC，但 Keystone.guru 尚未将该敌人与 MDT 对应起来（或在 MDT 中不存在）。',
                'unable_to_find_mdt_enemy_for_kg_caused_empty_pull' => '此拉取已被移除，因为在 MDT 中找不到所有选择的敌人，导致拉取为空。',
                'unable_to_find_mdt_enemy_for_kg_raid_marker'       => '无法为带有 %s 团队标记的敌人找到对应的 MDT 数据（npc_id: %s）。',
                'unable_to_place_kill_zone_spells_note'             => '分配给此次拉怪的法术未被导出：它们会作为 MDT 备注导出在该次拉怪旁边，但此次拉怪没有敌人也没有击杀区域来放置该备注。',
            ],
            'import_string' => [
                'category' => [
                    'awakened_obelisks' => '觉醒方尖碑',
                    'pulls'             => '拉',
                    'notes'             => '笔记',
                    'arrows'            => '箭头',
                    'lines'             => '线条',
                    'brushlines'        => '线条',
                    'paths'             => '路径',
                    'pull'              => '拉 %d',
                    'object'            => '对象 %d',
                    'raid_markers'      => '团队标记',
                    'mdt_string'        => 'MDT 字符串',
                ],
                'mdt_string_pasted_twice'                              => '此 MDT 字符串似乎被粘贴了两次。只会导入其中的第一条路线。',
                'mdt_string_pasted_twice_details'                      => '如果这不是您想要的路线，请清空输入框，然后从 MDT 中只粘贴一次字符串。',
                'object_out_of_bounds'                                 => '无法放置评论：无法放置评论 ":comment" 对象超出范围。',
                'line_out_of_bounds'                                   => '无法放置线条：其所有点均超出范围。',
                'arrow_out_of_bounds'                                  => '无法放置箭头：其所有点均超出范围。',
                'line_too_long'                                        => '无法导入线条：其点数超过了 Keystone.guru 单条线条可存储的上限。',
                'limit_reached_pulls'                                  => '无法导入路线：超过最大 :limit 个拉。',
                'limit_reached_brushlines'                             => '无法导入路线：超过最大 :limit 行。',
                'limit_reached_paths'                                  => '无法导入路线：超过最大 :limit 条路径。',
                'limit_reached_arrows'                                 => '无法导入路线：箭头数量超过了最大值 :limit。',
                'limit_reached_notes'                                  => '无法导入路线：超过最大 :limit 条注释。',
                'unable_to_find_floor_for_object'                      => '无法找到匹配 MDT 楼层 ID %d 的 Keystone.guru 楼层。',
                'unable_to_find_floor_for_object_details'              => '这表明 MDT 有一个楼层，而 Keystone.guru 没有。',
                'unable_to_find_mdt_enemy_for_clone_index'             => '无法找到克隆索引 %s 和 npc 索引 %s 的 MDT 敌人。',
                'unable_to_find_mdt_enemy_for_clone_index_details'     => '这表明 MDT 已经映射了一个 Keystone.guru 尚未知晓的敌人。',
                'unable_to_find_kg_equivalent_for_mdt_enemy'           => '无法找到 MDT 敌人 %s 和 NPC %s (id: %s) 的 Keystone.guru 等价物。',
                'unable_to_find_kg_equivalent_for_mdt_enemy_details'   => '这表明您的路线击杀了一个 Keystone.guru 已知的 NPC 的敌人，但 Keystone.guru 尚未映射该敌人。',
                'unable_to_find_awakened_enemy_for_final_boss'         => '无法在 %s 的最终首领处找到觉醒的敌人 %s (%s)。',
                'unable_to_find_awakened_enemy_for_final_boss_details' => '这表明 Keystone.guru 有一个映射错误需要修正。请将上述警告发送给我，我会纠正。',
                'unable_to_find_enemies_pull_skipped'                  => '未能找到敌人导致一个拉被跳过。',
                'unable_to_find_enemies_pull_skipped_details'          => '这可能表明 MDT 最近有一个更新尚未集成到 Keystone.guru 中。',
                'unable_to_find_awakened_obelisks'                     => '无法为您的地下城/周组合找到觉醒的方尖碑。您的觉醒方尖碑跳过将不会被导入。',
                'unable_to_find_awakened_obelisk_different_floor'      => '无法导入觉醒的方尖碑 :name，它位于与方尖碑本身不同的楼层。Keystone.guru 目前不支持这一点。',
                'unable_to_find_awakened_obelisk_enemy'                => '无法导入觉醒的方尖碑 :name，无法根据您的地下城/周组合解析其对应的敌人。',
                'unable_to_decode_mdt_import_string'                   => '无法解码 MDT 导入字符串',
                'unable_to_validate_mdt_import_string'                 => '无法验证 MDT 导入字符串',
            ],
        ],
    ],
    'npcservice' => [
        'all_dungeons' => '所有地下城',
    ],
    'dungeonroute' => [
        'upgrade_draft' => [
            'mdt_import_route_is_draft'     => '无法将 MDT 字符串导入到草稿中。请改为导入到此草稿所属的路线。',
            'mdt_import_route_is_sandbox'   => '无法将 MDT 字符串导入到临时路线中。请先保存路线，或将字符串导入为新路线。',
            'mdt_import_pending_draft'      => '此路线已有一份草稿。请放弃它以导入 MDT 字符串，或先应用或放弃该草稿。',
            'mdt_import_draft_changed'      => '在您选择放弃此路线的草稿后，该草稿已被替换，因此没有进行任何更改。请重新加载页面查看当前草稿，然后再重新导入。',
            'mdt_import_other_dungeon'      => '此 MDT 字符串适用于 :stringDungeon，但此路线适用于 :routeDungeon。请改为导入适用于 :routeDungeon 的字符串。',
            'mdt_import_string_has_errors'  => '无法导入此 MDT 字符串：:errors 未做任何更改。',
            'mdt_import_other_game_version' => '无法将此 MDT 字符串与此路线的游戏版本匹配，因此未做任何更改。',
            'mdt_import_outdated_mapping'   => '此 MDT 字符串是用过时版本的 Mythic Dungeon Tools 创建的。请将其导入最新版本的 Mythic Dungeon Tools，在那里修复路线后重新导出。',
        ],
    ],
    'combatlogservice' => [
        'analyze_combat_log' => [
            'verify_error'     => '无法验证战斗日志：:error',
            'processing_error' => '无法处理战斗日志：:error',
        ],
    ],
    'combatlog' => [
        'enemy_failure_analysis' => [
            'verdict' => [
                'npc_not_mapped'       => 'NPC 未映射',
                'no_enemy_in_range'    => '范围内没有敌人',
                'enemies_exhausted'    => '游戏内数量多于已映射数量',
                'wrong_floor_artifact' => '很可能是楼层判断错误造成的',
            ],
            'suggestion' => [
                'npc_not_mapped'       => ':npc 完全不存在于此映射版本中，但在 :routes 条路线中，玩家却在此处与其交战了 :count 次。请在此位置添加它（或它所在的包）。',
                'no_enemy_in_range'    => '最近的已映射 :npc（敌人 :enemy_id）在 :distance 码之外，超出了 :range 码的交战范围。这里很可能漏掉了一包 :npc，或者该 :npc 被映射到了错误的位置。',
                'enemies_exhausted'    => '范围内已映射了 :enemies 个 :npc，但每条路线在此处仍平均失败约 :avg 次——游戏中这个包里的 :npc 很可能比映射中的更多。',
                'wrong_floor_artifact' => '本楼层范围内没有 :npc，但另一个楼层上有一个在 :distance 码以内。记录的楼层是根据日志中前一个 NPC 推断出来的，因此这很可能就是该推断造成的——请先核实再修改映射。',
            ],
        ],
        'enemy_resolution_analysis' => [
            'verdict' => [
                'displaced' => '映射位置错误',
                'converged' => '记录前已跑向队伍',
                'scatter'   => '分散',
            ],
            'subject' => [
                'pack'  => '包 :group（id :pack_id）',
                'enemy' => '敌人 :enemy_id',
            ],
            'suggestion' => [
                'displaced'               => '在 :routes 条路线中（占全部的 :share%），:subject 在距其映射位置 :distance 码处交战，方向始终一致且保持了形状。请将 :subject 移动到其交战的位置。',
                'displaced_shape_unknown' => '在 :routes 条路线中（占全部的 :share%），:subject 在距其映射位置 :distance 码处交战，方向始终一致。匹配到的敌人太少，无法判断它是保持了形状还是聚成了一团，因此在将 :subject 移动到其交战位置之前，请先确认是哪种情况。',
                'converged'               => '在 :routes 条路线中（占全部的 :share%），:subject 在距其映射位置 :distance 码处交战，但聚成了一团（形状比例 :ratio）：它在第一条记录事件之前就跑向了队伍，因此这里是队伍作战的位置。请保持映射不变。',
                'scatter'                 => '在 :routes 条路线中，:subject 平均在距其映射位置 :distance 码处交战，但方向各不相同（一致性 :consistency）。这是贴身拉怪或巡逻——无需移动。',
            ],
        ],
    ],

];
