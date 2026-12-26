<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'MDT 문자열 구문 분석에 실패했습니다. 정말로 MDT 문자열을 붙여넣었나요?',
            'mdt_string_format_not_recognized' => 'MDT 문자열 형식이 인식되지 않았습니다.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser가 설치되지 않았습니다.',
            'invalid_mdt_string'               => '잘못된 MDT 문자열',
            'invalid_mdt_string_exception'     => '잘못된 MDT 문자열: %s',
            'mdt_importer_not_configured'      => 'MDT 가져오기가 제대로 구성되지 않았습니다. 이 문제에 대해 관리자에게 문의하십시오.',
        ],
        'flash' => [
            'notification_sent'                      => '알림이 성공적으로 전송되었습니다',
            'notification_retracted'                 => '알림이 성공적으로 철회되었습니다',
            'banned_ip_address_added'                => 'IP 주소가 성공적으로 차단되었습니다',
            'banned_ip_address_removed'              => '차단이 성공적으로 해제되었습니다',
            'patreon_manual_grant_revoked'           => '사용자 :user에게 수동으로 부여된 Patreon 혜택을 취소했습니다',
            'patreon_manual_grant_nothing_to_revoke' => '사용자 :user에게는 취소할 수동 부여 Patreon 혜택이 없습니다',
            'message_banner_set_successfully'        => '메시지 배너가 성공적으로 설정되었습니다',
            'thumbnail_regenerate_result'            => ':total 경로를 위한 :success 작업이 배포되었습니다. :failed 실패했습니다.',
            'combatlog_route_regenerate_result'      => ':count개의 작업이 실행 대기열에 추가되었습니다',
            'combatlog_criteria_reset'               => '오늘의 모든 파싱 기준 카운트가 초기화되었습니다.',
            'combatlog_criteria_thresholds_updated'  => '파싱 기준 임계값이 업데이트되었습니다.',
            'caches_dropped_successfully'            => '캐시가 성공적으로 삭제되었습니다',
            'caches_drop_queued'                     => '캐시 삭제가 대기열에 추가되어 백그라운드에서 실행됩니다',
            'exception'                              => '관리자 패널에서 예외 발생',
            'feature_toggle_activated'               => '기능 :feature이(가) 이제 활성화되었습니다',
            'feature_toggle_deactivated'             => '기능 :feature이(가) 이제 비활성화되었습니다',
            'feature_forgotten'                      => '기능 :feature이(가) 성공적으로 잊혀졌습니다',
            'mapping_version_upgrade_queued'         => ':count개의 경로가 :version에서 최신 버전으로 업그레이드하기 위해 대기열에 추가되었습니다.',
            'mapping_version_upgrade_already_latest' => '이 매핑 버전은 해당 던전에서 이미 최신 버전입니다 — 대기열에 추가된 경로가 없습니다.',
            'read_only_mode_disabled'                => '읽기 전용 모드 비활성화됨',
            'read_only_mode_enabled'                 => '읽기 전용 모드 활성화됨',
            'thumbnail_generation_paused'            => '썸네일 생성이 일시 중지되었습니다 - 새 썸네일이 대기열에 추가되거나 렌더링되지 않습니다',
            'thumbnail_generation_resumed'           => '썸네일 생성이 재개되었습니다',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => '접사가 생성되었습니다',
            'affix_updated' => '접사가 업데이트되었습니다',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => '접사 그룹이 생성되었습니다',
            'affixgroup_updated' => '접사 그룹이 업데이트되었습니다',
            'affixgroup_deleted' => '접사 그룹이 삭제되었습니다',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => '이 경로에는 저장된 전투 기록 경로 요청 본문이 없습니다.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => '이 런에 사용할 수 있는 전투 기록 구간이 없습니다.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'MDT 문자열 생성 중 오류가 발생했습니다: %s',
        'mdt_generate_failed' => 'MDT 문자열 생성 중 오류가 발생했습니다. 나중에 다시 시도해 주세요.',
        'mdt_generate_no_lua' => 'MDT 가져오기가 제대로 구성되지 않았습니다. 이 문제에 대해 관리자에게 문의하십시오',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => '사용자 보고서를 업데이트할 수 없습니다',
            'unable_to_save_report'        => '보고서를 저장할 수 없습니다',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => '선을 저장할 수 없습니다',
            'unable_to_delete_brushline' => '선을 삭제할 수 없습니다',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => '화살표를 저장할 수 없습니다',
            'unable_to_delete_arrow' => '화살표를 삭제할 수 없습니다',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => '이 게임 버전에서는 아직 도감을 이용할 수 없습니다.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => '던전 생성',
            'dungeon_updated' => '던전 업데이트됨',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => '경로를 저장할 수 없습니다',
        'flash'          => [
            'route_cloned_successfully' => '경로가 성공적으로 복제되었습니다',
            'route_updated'             => '경로 업데이트됨',
            'route_created'             => '경로 생성됨',
            'upgrade_draft_created'     => '업그레이드 초안이 생성되었습니다. 여기서 수정하세요. 변경 사항을 적용하기 전까지 원본 경로는 기존 내용을 그대로 보여줍니다.',
            'draft_applied'             => '초안이 경로에 적용되었습니다.',
            'draft_discarded'           => '초안이 폐기되었습니다. 경로는 그대로 유지되었습니다.',
            'mdt_import_draft_created'  => 'MDT 문자열을 경로의 초안으로 가져왔습니다. 여기에서 검토하세요. 초안을 적용하기 전까지 경로에는 현재 내용이 그대로 표시됩니다.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => '만들 수 있는 경로의 최대 개수에 도달했습니다.',
            'no_newer_season' => '이 경로는 더 새로운 시즌에서 이어갈 수 없습니다. 경로의 던전이 새 시즌에 포함되지 않았거나, 이미 그 시즌에서 이어갔습니다.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => '인기 경로',
        'new'     => '새로운',
        'season'  => [
            'popular' => '%s 인기 경로',
            'new'     => '%s개의 새로운 경로',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => '연결된 NPC 없음',
        'flash'         => [
            'npc_added_successfully'   => 'NPC가 성공적으로 추가되었습니다',
            'npc_deleted_successfully' => 'NPC가 성공적으로 제거되었습니다',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => '감사합니다! 제안이 저장되었으며 검토될 예정입니다.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => '확장팩을 저장할 수 없습니다',
            'expansion_updated'        => '확장팩이 업데이트되었습니다',
            'expansion_created'        => '확장팩이 생성되었습니다',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => '던전에 속하지 않는 층',
            'not_found'                  => '찾을 수 없음',
            'unexpected'                 => '예기치 않은 오류가 발생했습니다. 나중에 다시 시도하세요.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => '이 위치에는 풀을 배치할 수 없습니다 - 이 위치는 이 던전의 어떤 층에도 속하지 않습니다',
            'location_outside_map'            => '이곳에 풀을 배치할 수 없습니다. 이 위치는 지도 밖에 있습니다.',
            'unable_to_delete_pull'           => '풀을 삭제할 수 없습니다',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => '성공적으로 등록되었습니다. 웹사이트를 즐기세요!',
            'user_exists'             => '사용자 이름 %s를 가진 사용자가 이미 있습니다. 이미 등록하셨습니까?',
            'email_exists'            => '이메일 주소 %s를 가진 사용자가 이미 있습니다. 이미 등록하셨습니까?',
            'email_not_verified'      => '이메일 주소가 아직 인증되지 않았습니다. 로그인에 사용한 서비스(예: Discord)에서 이메일 주소를 인증한 후 다시 시도하세요.',
            'permission_denied'       => '등록할 수 없습니다 - 요청이 거부되었습니다. 다시 시도하십시오.',
            'read_only_mode_enabled'  => '읽기 전용 모드가 활성화되어 있습니다. 현재 등록할 수 없습니다.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => '지금 라이브 세션이 업데이트되고 있습니다. 다시 시도하세요.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => '성공적으로 등록되었습니다. 웹사이트를 즐기세요!',
        ],
        'legal_agreed_required' => '등록하려면 법적 약관에 동의해야 합니다.',
        'legal_agreed_accepted' => '등록하려면 법적 약관에 동의해야 합니다.',
    ],
    'mappingversion' => [
        'created_successfully'      => '새로운 매핑 버전이 추가되었습니다!',
        'created_bare_successfully' => '새로운 기본 매핑 버전이 추가되었습니다!',
        'deleted_successfully'      => '매핑 버전이 성공적으로 삭제되었습니다',
    ],
    'mdtimport' => [
        'unknown_dungeon' => '알 수 없는 던전',
        'error'           => [
            'mdt_string_parsing_failed'            => 'MDT 문자열 구문 분석에 실패했습니다. 정말로 MDT 문자열을 붙여넣으셨습니까?',
            'mdt_string_format_not_recognized'     => 'MDT 문자열 형식을 인식할 수 없습니다.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser가 설치되지 않았습니다.',
            'invalid_mdt_string_exception'         => '잘못된 MDT 문자열: %s',
            'invalid_mdt_string'                   => '잘못된 MDT 문자열',
            'mdt_importer_not_configured_properly' => 'MDT 가져오기 기능이 올바르게 구성되지 않았습니다. 이 문제에 대해 관리자에게 문의하십시오.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => '경로를 저장할 수 없습니다',
            'unable_to_delete_path' => '경로를 삭제할 수 없습니다',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Patreon 계정이 성공적으로 연결 해제되었습니다.',
            'link_successful'         => 'Patreon이 성공적으로 연결되었습니다. 감사합니다!',
            'patreon_session_expired' => 'Patreon 세션이 만료되었습니다. 다시 시도하십시오.',
            'session_expired'         => '세션이 만료되었습니다. 다시 시도하십시오.',
            'patreon_error_occurred'  => 'Patreon 측에서 오류가 발생했습니다. 나중에 다시 시도하십시오.',
            'internal_error_occurred' => 'Patreon의 응답을 처리하는 동안 오류가 발생했습니다 - 응답이 잘못된 것 같습니다. 오류가 기록되었으며 처리될 것입니다. 나중에 다시 시도하십시오.',
            'link_cancelled'          => 'Patreon 계정 연결이 취소되었습니다.',
            'email_not_verified'      => 'Patreon 계정의 이메일 주소가 아직 인증되지 않아 계정을 연결하지 못했습니다. Patreon에서 이메일 주소를 인증한 후 다시 시도하세요.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Battle.net 계정이 연결되었지만 월드 오브 워크래프트 캐릭터가 없습니다.|{1} Battle.net 계정이 연결되었고 캐릭터 :count개를 읽어왔습니다.|[2,*] Battle.net 계정이 연결되었고 캐릭터 :count개를 읽어왔습니다.',
            'unlink_successful'        => 'Battle.net 계정 연결이 해제되었고 캐릭터가 삭제되었습니다.',
            'link_cancelled'           => 'Battle.net에서 권한을 허용하지 않아 Battle.net 계정이 연결되지 않았습니다. 변경된 내용은 없습니다.',
            'session_expired'          => '이 Battle.net 연결 요청은 만료되었거나 이미 사용되었습니다. 변경된 내용은 없습니다. 다시 시도하세요.',
            'read_only_mode_enabled'   => '사이트가 읽기 전용 모드이므로 Battle.net 계정이 연결되지 않았습니다. 나중에 다시 시도하세요.',
            'scope_missing'            => 'Battle.net에서 월드 오브 워크래프트 캐릭터를 읽을 권한을 받지 못했습니다. 변경된 내용은 없습니다. 월드 오브 워크래프트 프로필 권한을 선택된 상태로 두고 다시 시도하세요.',
            'needs_relog'              => 'Battle.net에서 캐릭터 목록 제공을 거부했습니다. 변경된 내용은 없습니다. Battle.net 웹사이트에서 로그아웃했다가 다시 로그인한 후 다시 시도하세요.',
            'region_failed'            => 'Battle.net에서 다음 지역의 캐릭터 목록을 가져오지 못했습니다: :regions. 변경된 내용은 없습니다. 나중에 다시 시도하세요.',
            'characters_skipped'       => '일부 캐릭터를 읽을 수 없어 추가하거나 업데이트하지 않았습니다.',
            'characters_unreadable'    => 'Battle.net에서 캐릭터를 받았지만 읽을 수 있는 캐릭터가 없습니다. 변경된 내용은 없습니다. 나중에 다시 시도하세요.',
            'battlenet_error_occurred' => 'Battle.net 측에서 오류가 발생했습니다. 변경된 내용은 없습니다. 나중에 다시 시도하세요.',
            'public_character_saved'   => '이제 :character이(가) 공개 캐릭터입니다.',
            'public_character_cleared' => '공개적으로 표시되는 캐릭터가 없습니다.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (사본)',
        'flash'          => [
            'collection_created'             => '컬렉션이 생성되었습니다',
            'collection_updated'             => '컬렉션이 업데이트되었습니다',
            'collection_deleted'             => '컬렉션이 삭제되었습니다',
            'max_collections_reached'        => '컬렉션은 최대 :max개까지 만들 수 있습니다.',
            'collection_duplicated'          => '컬렉션을 복제했습니다. 공개 대상을 변경하기 전까지는 본인만 사본을 볼 수 있습니다.',
            'collection_duplicated_left_out' => '{1} 선택한 시즌과 맞지 않아 경로 :count개가 제외되었습니다.|[2,*] 선택한 시즌과 맞지 않아 경로 :count개가 제외되었습니다.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => '해당 사용자 이름은 이미 사용 중입니다.',
            'username_already_in_use'          => '해당 사용자 이름은 이미 사용 중입니다.',
            'profile_updated'                  => '프로필이 업데이트되었습니다',
            'unexpected_error_when_saving'     => '프로필을 저장하는 동안 예상치 못한 오류가 발생했습니다',
            'privacy_settings_updated'         => '개인정보 설정이 업데이트되었습니다',
            'notification_preferences_updated' => '알림 설정이 업데이트되었습니다',
            'creator_profile_updated'          => '제작자 프로필이 업데이트되었습니다',
            'password_changed'                 => '비밀번호가 변경되었습니다',
            'new_password_equals_old_password' => '새 비밀번호가 이전 비밀번호와 같습니다',
            'new_passwords_do_not_match'       => '새 비밀번호가 일치하지 않습니다',
            'current_password_is_incorrect'    => '현재 비밀번호가 올바르지 않습니다',
            'tag_created_successfully'         => '태그가 성공적으로 생성되었습니다',
            'tag_already_exists'               => '이 태그는 이미 존재합니다',
            'admins_cannot_delete_themselves'  => '관리자는 자신을 삭제할 수 없습니다!',
            'account_deleted_successfully'     => '계정이 성공적으로 삭제되었습니다.',
            'error_deleting_account'           => '오류가 발생했습니다. 다시 시도하십시오.',
            'api_token_created'                => 'API 토큰이 생성되었습니다. 지금 복사하세요. 다시 표시되지 않습니다.',
            'api_token_revoked'                => 'API 토큰이 취소되었습니다',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => '광고 없음 제공을 더 이상 추가할 수 없습니다. 한도에 도달했습니다.',
            'add_ad_free_giveaway_already_ad_free'      => '광고 없음 제공을 추가할 수 없습니다. 사용자가 이미 자신의 Patreon 구독을 통해 광고 없음 상태입니다.',
            'add_ad_free_giveaway_already_has_giveaway' => '광고 없음 제공을 추가할 수 없습니다. 사용자가 이미 기존 제공을 통해 광고 없음 상태입니다.',
            'remove_ad_free_giveaway_not_found'         => '광고 없음 제공을 제거할 수 없습니다 - 사용자는 현재 제공받은 것이 없습니다.',
            'remove_ad_free_giveaway_not_yours'         => '본인이 부여하지 않은 광고 없음 제공은 제거할 수 없습니다.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => '시즌이 생성되었습니다',
            'season_updated' => '시즌이 업데이트되었습니다',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => '주문을 저장할 수 없습니다',
        ],
        'flash' => [
            'spell_updated' => '주문이 업데이트되었습니다',
            'spell_created' => '주문이 생성되었습니다',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => '팀이 업데이트되었습니다',
            'team_created'                        => '팀이 생성되었습니다',
            'unable_to_find_team_for_invite_code' => '이 초대 코드와 관련된 팀을 찾을 수 없습니다',
            'invite_accept_success'               => '성공! 이제 팀 %s의 멤버입니다.',
            'tag_created_successfully'            => '태그가 성공적으로 생성되었습니다',
            'tag_already_exists'                  => '이 태그는 이미 존재합니다',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => '계정이 성공적으로 삭제되었습니다.',
            'account_deletion_error'            => '오류가 발생했습니다. 다시 시도하십시오.',
            'user_is_not_a_patron'              => '이 사용자는 후원자가 아닙니다.',
            'all_benefits_granted_successfully' => '모든 혜택이 성공적으로 부여되었습니다.',
            'error_granting_all_benefits'       => '모든 혜택을 부여하는 동안 오류가 발생했습니다.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => '던전 경로가 성공적으로 업데이트되었습니다.',
                'deleted' => '던전 경로가 성공적으로 삭제되었습니다.',
                'claimed' => '던전 경로 소유권을 성공적으로 주장했습니다. 이제 당신이 소유자입니다.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => '모든 알림을 읽음으로 표시했습니다',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => '전투 기록 줄이 저장되었습니다.',
            'duplicate_batch' => '중복된 배치 순번이므로 건너뛰었습니다.',
        ],
    ],

];
