<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'MDT 字符串解析失败。您是否真的粘贴了 MDT 字符串？',
            'mdt_string_format_not_recognized' => '未识别的 MDT 字符串格式。',
            'cli_weakauras_parser_not_found'   => '未安装 cli_weakauras_parser。',
            'invalid_mdt_string'               => '无效的 MDT 字符串',
            'invalid_mdt_string_exception'     => '无效的 MDT 字符串：%s',
            'mdt_importer_not_configured'      => 'MDT 导入器配置不正确。请联系管理员解决此问题。',
        ],
        'flash' => [
            'notification_sent'                      => '通知发送成功',
            'notification_retracted'                 => '通知撤回成功',
            'banned_ip_address_added'                => 'IP地址封禁成功',
            'banned_ip_address_removed'              => '封禁移除成功',
            'patreon_manual_grant_revoked'           => '已撤销手动授予用户 :user 的 Patreon 福利',
            'patreon_manual_grant_nothing_to_revoke' => '用户 :user 没有可撤销的手动授予的 Patreon 福利',
            'message_banner_set_successfully'        => '消息横幅设置成功',
            'thumbnail_regenerate_result'            => '为 :total 路线派发了 :success 个作业。:failed 失败。',
            'combatlog_route_regenerate_result'      => '已派发 :count 个任务',
            'combatlog_criteria_reset'               => '今日所有解析条件计数已重置。',
            'combatlog_criteria_thresholds_updated'  => '解析条件阈值已更新。',
            'caches_dropped_successfully'            => '缓存成功清除',
            'caches_drop_queued'                     => '缓存清除已加入队列，将在后台运行',
            'exception'                              => '管理员面板中抛出异常',
            'feature_toggle_activated'               => '功能 :feature 已激活',
            'feature_toggle_deactivated'             => '功能 :feature 已停用',
            'feature_forgotten'                      => '功能 :feature 成功遗忘',
            'mapping_version_upgrade_queued'         => '已将 :count 条路线加入队列，从 :version 升级到最新版本。',
            'mapping_version_upgrade_already_latest' => '此映射版本已是该地下城的最新版本——未加入任何路线队列。',
            'read_only_mode_disabled'                => '只读模式已禁用',
            'read_only_mode_enabled'                 => '只读模式已启用',
            'thumbnail_generation_paused'            => '缩略图生成已暂停——不会再有新的缩略图加入队列或进行渲染',
            'thumbnail_generation_resumed'           => '缩略图生成已恢复',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => '词缀已创建',
            'affix_updated' => '词缀已更新',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => '词缀组已创建',
            'affixgroup_updated' => '词缀组已更新',
            'affixgroup_deleted' => '词缀组已删除',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => '此路线没有存储的战斗日志路线请求正文。',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => '此次运行没有可用的战斗日志片段。',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => '生成 MDT 字符串时发生错误：%s',
        'mdt_generate_failed' => '生成 MDT 字符串时发生错误。请稍后再试。',
        'mdt_generate_no_lua' => 'MDT 导入器配置不正确。请联系管理员解决此问题',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => '无法更新用户报告',
            'unable_to_save_report'        => '无法保存报告',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => '无法保存线条',
            'unable_to_delete_brushline' => '无法删除线条',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => '无法保存箭头',
            'unable_to_delete_arrow' => '无法删除箭头',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => '此游戏版本暂未开放图鉴。',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => '地下城已创建',
            'dungeon_updated' => '地下城已更新',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => '无法保存路线',
        'flash'          => [
            'route_cloned_successfully' => '路线克隆成功',
            'route_updated'             => '路线已更新',
            'route_created'             => '路线已创建',
            'upgrade_draft_created'     => '已创建升级草稿。请在此处修复它——在您应用更改之前，原路线仍会显示其旧内容。',
            'draft_applied'             => '草稿已应用到您的路线。',
            'draft_discarded'           => '草稿已放弃。您的路线未受影响。',
            'mdt_import_draft_created'  => '您的 MDT 字符串已作为您路线的草稿导入。请在此处检查——在您应用草稿之前，该路线仍会显示其当前内容。',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => '您创建的路线已达到上限。',
            'no_newer_season' => '此路线无法在更新的赛季中延续：它的地下城不属于任何更新的赛季，或者您已经在该赛季中延续过它。',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => '热门路线',
        'new'     => '新',
        'season'  => [
            'popular' => '%s 热门路线',
            'new'     => '%s 新路线',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => '没有关联的NPC',
        'flash'         => [
            'npc_added_successfully'   => '成功添加NPC',
            'npc_deleted_successfully' => '成功移除NPC',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => '谢谢！您的建议已保存，将会被审核。',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => '无法保存扩展',
            'expansion_updated'        => '扩展已更新',
            'expansion_created'        => '扩展已创建',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => '楼层不属于地下城',
            'not_found'                  => '未找到',
            'unexpected'                 => '发生意外错误。请稍后重试。',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => '无法在此处放置拉怪——该位置不属于此地下城的任何楼层',
            'location_outside_map'            => '无法在此处放置拉怪——该位置在地图之外',
            'unable_to_delete_pull'           => '无法删除该次拉怪',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => '注册成功。享受网站吧！',
            'user_exists'             => '已有用户使用用户名%s。您之前注册过吗？',
            'email_exists'            => '已有用户使用电子邮件地址%s。您之前注册过吗？',
            'email_not_verified'      => '您的电子邮件地址尚未验证。请在您用于登录的服务（例如 Discord）中完成验证后重试。',
            'permission_denied'       => '无法注册 - 请求被拒绝。请再试一次。',
            'read_only_mode_enabled'  => '只读模式已启用。您当前无法注册。',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => '实时会话正在更新中。请重试。',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => '注册成功。享受网站吧！',
        ],
        'legal_agreed_required' => '您必须同意我们的法律条款才能注册。',
        'legal_agreed_accepted' => '您必须同意我们的法律条款才能注册。',
    ],
    'mappingversion' => [
        'created_successfully'      => '添加了新的映射版本！',
        'created_bare_successfully' => '添加了新的裸映射版本！',
        'deleted_successfully'      => '成功删除映射版本',
    ],
    'mdtimport' => [
        'unknown_dungeon' => '未知的地下城',
        'error'           => [
            'mdt_string_parsing_failed'            => 'MDT字符串解析失败。您真的粘贴了MDT字符串吗？',
            'mdt_string_format_not_recognized'     => '无法识别MDT字符串格式。',
            'cli_weakauras_parser_not_found'       => '未安装cli_weakauras_parser。',
            'invalid_mdt_string_exception'         => '无效的MDT字符串：%s',
            'invalid_mdt_string'                   => '无效的MDT字符串',
            'mdt_importer_not_configured_properly' => 'MDT导入器配置不正确。请联系管理员解决此问题。',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => '无法保存路径',
            'unable_to_delete_path' => '无法删除路径',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => '您的Patreon账户已成功取消链接。',
            'link_successful'         => '您的Patreon已成功链接。谢谢！',
            'patreon_session_expired' => '您的Patreon会话已过期。请再试一次。',
            'session_expired'         => '您的会话已过期。请再试一次。',
            'patreon_error_occurred'  => 'Patreon发生错误。请稍后再试。',
            'internal_error_occurred' => '处理Patreon响应时发生错误 - 它似乎格式不正确。错误已记录，将会被处理。请稍后再试。',
            'link_cancelled'          => '您的 Patreon 账户链接已取消。',
            'email_not_verified'      => '您的 Patreon 账户未能链接，因为其电子邮件地址尚未验证。请在 Patreon 上验证您的电子邮件地址后重试。',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} 您的 Battle.net 账户已链接，但其中没有《魔兽世界》角色。|{1} 您的 Battle.net 账户已链接，已读取 :count 个角色。|[2,*] 您的 Battle.net 账户已链接，已读取 :count 个角色。',
            'unlink_successful'        => '您的 Battle.net 账户已取消链接，您的角色已被删除。',
            'link_cancelled'           => '您的 Battle.net 账户未能链接，因为您没有在 Battle.net 上授予权限。未做任何更改。',
            'session_expired'          => '此次 Battle.net 链接已过期或已被使用。未做任何更改。请重试。',
            'read_only_mode_enabled'   => '网站处于只读模式，因此您的 Battle.net 账户未能链接。请稍后再试。',
            'scope_missing'            => 'Battle.net 未授予读取您《魔兽世界》角色的权限。未做任何更改。请重试，并保持《魔兽世界》个人资料权限处于勾选状态。',
            'needs_relog'              => 'Battle.net 拒绝列出您的角色。未做任何更改。请在 Battle.net 网站上退出登录，重新登录后再试。',
            'region_failed'            => 'Battle.net 无法列出您在以下地区的角色：:regions。未做任何更改。请稍后再试。',
            'characters_skipped'       => '您的部分角色无法读取，因此未被添加或更新。',
            'characters_unreadable'    => 'Battle.net 返回了您的角色，但全部无法读取。未做任何更改。请稍后再试。',
            'battlenet_error_occurred' => 'Battle.net 发生错误。未做任何更改。请稍后再试。',
            'public_character_saved'   => ':character 现在是您的公开角色。',
            'public_character_cleared' => '您的所有角色均未公开显示。',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name（副本）',
        'flash'          => [
            'collection_created'             => '合集已创建',
            'collection_updated'             => '合集已更新',
            'collection_deleted'             => '合集已删除',
            'max_collections_reached'        => '您最多只能拥有 :max 个合集。',
            'collection_duplicated'          => '合集已复制。在您更改其可见对象之前，只有您可以看到该副本。',
            'collection_duplicated_left_out' => '{1} 有 :count 条路线因与所选赛季不符而未被包含。|[2,*] 有 :count 条路线因与所选赛季不符而未被包含。',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => '该用户名已被使用。',
            'username_already_in_use'          => '该用户名已被使用。',
            'profile_updated'                  => '个人资料已更新',
            'unexpected_error_when_saving'     => '保存您的个人资料时发生意外错误',
            'privacy_settings_updated'         => '隐私设置已更新',
            'notification_preferences_updated' => '通知偏好已更新',
            'creator_profile_updated'          => '创作者资料已更新',
            'password_changed'                 => '密码已更改',
            'new_password_equals_old_password' => '新密码与旧密码相同',
            'new_passwords_do_not_match'       => '新密码不匹配',
            'current_password_is_incorrect'    => '当前密码不正确',
            'tag_created_successfully'         => '标签创建成功',
            'tag_already_exists'               => '该标签已存在',
            'admins_cannot_delete_themselves'  => '管理员不能删除自己！',
            'account_deleted_successfully'     => '账户删除成功。',
            'error_deleting_account'           => '发生错误。请再试一次。',
            'api_token_created'                => 'API 令牌已创建。请立即复制，它不会再次显示。',
            'api_token_revoked'                => 'API 令牌已撤销',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => '无法添加更多无广告赠品，已达到上限。',
            'add_ad_free_giveaway_already_ad_free'      => '无法添加无广告赠品，该用户已通过自己的 Patreon 订阅获得无广告状态。',
            'add_ad_free_giveaway_already_has_giveaway' => '无法添加无广告赠品，该用户已通过现有赠品获得无广告状态。',
            'remove_ad_free_giveaway_not_found'         => '无法移除无广告赠品——该用户目前没有任何无广告赠品。',
            'remove_ad_free_giveaway_not_yours'         => '无法移除并非由您赠送的无广告赠品。',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => '赛季已创建',
            'season_updated' => '赛季已更新',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => '无法保存法术',
        ],
        'flash' => [
            'spell_updated' => '法术已更新',
            'spell_created' => '法术已创建',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => '团队已更新',
            'team_created'                        => '团队已创建',
            'unable_to_find_team_for_invite_code' => '无法找到与此邀请代码关联的团队',
            'invite_accept_success'               => '成功！您现在是团队%s的成员。',
            'tag_created_successfully'            => '标签创建成功',
            'tag_already_exists'                  => '该标签已存在',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => '账户删除成功。',
            'account_deletion_error'            => '发生错误。请再试一次。',
            'user_is_not_a_patron'              => '该用户不是赞助者。',
            'all_benefits_granted_successfully' => '所有福利均已成功授予。',
            'error_granting_all_benefits'       => '尝试授予所有福利时发生错误。',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => '地下城路线已成功更新。',
                'deleted' => '地下城路线已成功删除。',
                'claimed' => '地下城路线已成功认领。您现在是所有者。',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => '已将所有通知标记为已读',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => '战斗日志行已成功存储。',
            'duplicate_batch' => '批次序号重复，已跳过。',
        ],
    ],

];
