<?php

return [

    'admintools' => [
        'error' => [
            'mdt_string_parsing_failed'        => 'Falha ao analisar a string MDT. Você realmente colou uma string MDT?',
            'mdt_string_format_not_recognized' => 'O formato da string MDT não foi reconhecido.',
            'cli_weakauras_parser_not_found'   => 'cli_weakauras_parser não instalado.',
            'invalid_mdt_string'               => 'String MDT inválida',
            'invalid_mdt_string_exception'     => 'String MDT inválida: %s',
            'mdt_importer_not_configured'      => 'Importador MDT não configurado corretamente. Por favor, entre em contato com o administrador sobre este problema.',
        ],
        'flash' => [
            'notification_sent'                      => 'Notificação enviada com sucesso',
            'notification_retracted'                 => 'Notificação retirada com sucesso',
            'banned_ip_address_added'                => 'Endereço IP banido com sucesso',
            'banned_ip_address_removed'              => 'Banimento removido com sucesso',
            'patreon_manual_grant_revoked'           => 'Os benefícios do Patreon concedidos manualmente para :user foram revogados',
            'patreon_manual_grant_nothing_to_revoke' => ':user não tem benefícios do Patreon concedidos manualmente para revogar',
            'message_banner_set_successfully'        => 'Banner de mensagem configurado com sucesso',
            'thumbnail_regenerate_result'            => 'Despachou :success trabalhos para rotas :total. :failed falhou.',
            'combatlog_route_regenerate_result'      => 'Despachados :count trabalhos',
            'combatlog_criteria_reset'               => 'Todas as contagens de critérios de análise de hoje foram redefinidas.',
            'combatlog_criteria_thresholds_updated'  => 'Os limites dos critérios de análise foram atualizados.',
            'caches_dropped_successfully'            => 'Caches descartados com sucesso',
            'caches_drop_queued'                     => 'O descarte de cache foi enfileirado e será executado em segundo plano',
            'exception'                              => 'Exceção lançada no painel de administração',
            'feature_toggle_activated'               => 'Recurso :feature agora ativado',
            'feature_toggle_deactivated'             => 'Recurso :feature agora desativado',
            'feature_forgotten'                      => 'Recurso :feature esquecido com sucesso',
            'mapping_version_upgrade_queued'         => 'Enfileiradas :count rotas para atualização de :version para a mais recente.',
            'mapping_version_upgrade_already_latest' => 'Esta versão de mapeamento já é a mais recente para sua masmorra — nenhuma rota foi enfileirada.',
            'read_only_mode_disabled'                => 'Modo somente leitura desativado',
            'read_only_mode_enabled'                 => 'Modo somente leitura ativado',
            'thumbnail_generation_paused'            => 'Geração de miniaturas pausada - nenhuma nova miniatura será enfileirada ou renderizada',
            'thumbnail_generation_resumed'           => 'Geração de miniaturas retomada',
        ],
    ],
    'affix' => [
        'flash' => [
            'affix_created' => 'Afixo criado',
            'affix_updated' => 'Afixo atualizado',
        ],
    ],
    'affixgroup' => [
        'flash' => [
            'affixgroup_created' => 'Grupo de afixos criado',
            'affixgroup_updated' => 'Grupo de afixos atualizado',
            'affixgroup_deleted' => 'Grupo de afixos excluído',
        ],
    ],
    'apicombatlogroute' => [
        'error' => [
            'no_post_body' => 'Esta rota não contém o corpo armazenado da requisição de rota do registro de combate.',
        ],
    ],
    'apicombatlogrun' => [
        'error' => [
            'no_segments' => 'Nenhum segmento de log de combate está disponível para esta execução.',
        ],
    ],
    'apidungeonroute' => [
        'mdt_generate_error'  => 'Ocorreu um erro ao gerar sua string MDT: %s',
        'mdt_generate_failed' => 'Ocorreu um erro ao gerar sua string MDT. Tente novamente mais tarde.',
        'mdt_generate_no_lua' => 'Importador MDT não configurado corretamente. Por favor, entre em contato com o administrador sobre este problema',
    ],
    'apiuserreport' => [
        'error' => [
            'unable_to_update_user_report' => 'Não foi possível atualizar o relatório do usuário',
            'unable_to_save_report'        => 'Não foi possível salvar o relatório',
        ],
    ],
    'brushline' => [
        'error' => [
            'unable_to_save_brushline'   => 'Não foi possível salvar a linha',
            'unable_to_delete_brushline' => 'Não foi possível excluir a linha',
        ],
    ],
    'arrow' => [
        'error' => [
            'unable_to_save_arrow'   => 'Não foi possível salvar a seta',
            'unable_to_delete_arrow' => 'Não foi possível excluir a seta',
        ],
    ],
    'compendium' => [
        'flash' => [
            'unavailable_for_game_version' => 'O Compêndio ainda não está disponível para esta versão do jogo.',
        ],
    ],
    'dungeon' => [
        'flash' => [
            'dungeon_created' => 'Masmorra criada',
            'dungeon_updated' => 'Masmorra atualizada',
        ],
    ],
    'dungeonroute' => [
        'unable_to_save' => 'Não foi possível salvar a rota',
        'flash'          => [
            'route_cloned_successfully' => 'Rota clonada com sucesso',
            'route_updated'             => 'Rota atualizada',
            'route_created'             => 'Rota criada',
            'upgrade_draft_created'     => 'Um rascunho de atualização foi criado. Corrija-o aqui; a rota original continuará exibindo o conteúdo antigo até você aplicar suas alterações.',
            'draft_applied'             => 'O rascunho foi aplicado à sua rota.',
            'draft_discarded'           => 'O rascunho foi descartado. Sua rota não foi alterada.',
            'mdt_import_draft_created'  => 'Sua string MDT foi importada como rascunho da sua rota. Revise-o aqui - a rota continua exibindo o conteúdo atual até você aplicar o rascunho.',
        ],
        'continue_in_newer_season' => [
            'limit_reached'   => 'Você atingiu o número máximo de rotas que pode criar.',
            'no_newer_season' => 'Esta rota não pode ser continuada em uma temporada mais recente: a masmorra dela não faz parte de nenhuma, ou você já a continuou lá.',
        ],
    ],
    'dungeonroutediscover' => [
        'popular' => 'Rotas populares',
        'new'     => 'Novo',
        'season'  => [
            'popular' => '%s rotas populares',
            'new'     => '%s novas rotas',
        ],
    ],
    'dungeonspeedrunrequirednpcs' => [
        'no_linked_npc' => 'Nenhum NPC vinculado',
        'flash'         => [
            'npc_added_successfully'   => 'NPC adicionado com sucesso',
            'npc_deleted_successfully' => 'NPC removido com sucesso',
        ],
    ],
    'translation' => [
        'flash' => [
            'suggestion_saved' => 'Obrigado! Sua sugestão foi salva e será revisada.',
        ],
    ],
    'expansion' => [
        'flash' => [
            'unable_to_save_expansion' => 'Não foi possível salvar a expansão',
            'expansion_updated'        => 'Expansão atualizada',
            'expansion_created'        => 'Expansão criada',
        ],
    ],
    'generic' => [
        'error' => [
            'floor_not_found_in_dungeon' => 'Andar não faz parte da masmorra',
            'not_found'                  => 'Não encontrado',
            'unexpected'                 => 'Ocorreu um erro inesperado. Tente novamente mais tarde.',
        ],
    ],
    'killzone' => [
        'error' => [
            'facade_location_not_convertible' => 'Não foi possível posicionar o pull aqui - esta localização não pertence a nenhum andar desta masmorra',
            'location_outside_map'            => 'Não foi possível posicionar o pull aqui - esta localização está fora do mapa',
            'unable_to_delete_pull'           => 'Não foi possível excluir o pull',
        ],
    ],
    'oauthlogin' => [
        'flash' => [
            'registered_successfully' => 'Registrado com sucesso. Aproveite o site!',
            'user_exists'             => 'Já existe um usuário com o nome de usuário %s. Você já se registrou antes?',
            'email_exists'            => 'Já existe um usuário com o e-mail %s. Você já se registrou antes?',
            'email_not_verified'      => 'Seu e-mail ainda não foi verificado. Verifique-o no serviço com o qual você entrou (por exemplo, Discord) e tente novamente.',
            'permission_denied'       => 'Não foi possível registrar - a solicitação foi negada. Por favor, tente novamente.',
            'read_only_mode_enabled'  => 'Modo somente leitura está ativado. Você não pode se registrar neste momento.',
        ],
    ],
    'overpulledenemy' => [
        'error' => [
            'live_session_busy' => 'A sessão ao vivo está sendo atualizada agora. Tente novamente.',
        ],
    ],
    'register' => [
        'flash' => [
            'registered_successfully' => 'Registrado com sucesso. Aproveite o site!',
        ],
        'legal_agreed_required' => 'Você precisa concordar com nossos termos legais para se registrar.',
        'legal_agreed_accepted' => 'Você precisa concordar com nossos termos legais para se registrar.',
    ],
    'mappingversion' => [
        'created_successfully'      => 'Nova versão de mapeamento adicionada!',
        'created_bare_successfully' => 'Nova versão de mapeamento nua adicionada!',
        'deleted_successfully'      => 'Versão de mapeamento excluída com sucesso',
    ],
    'mdtimport' => [
        'unknown_dungeon' => 'Masmorra desconhecida',
        'error'           => [
            'mdt_string_parsing_failed'            => 'Falha ao analisar a string MDT. Você realmente colou uma string MDT?',
            'mdt_string_format_not_recognized'     => 'O formato da string MDT não foi reconhecido.',
            'cli_weakauras_parser_not_found'       => 'cli_weakauras_parser não instalado.',
            'invalid_mdt_string_exception'         => 'String MDT inválida: %s',
            'invalid_mdt_string'                   => 'String MDT inválida',
            'mdt_importer_not_configured_properly' => 'Importador MDT não configurado corretamente. Por favor, entre em contato com o administrador sobre este problema.',
        ],
    ],
    'path' => [
        'error' => [
            'unable_to_save_path'   => 'Não foi possível salvar o caminho',
            'unable_to_delete_path' => 'Não foi possível excluir o caminho',
        ],
    ],
    'patreon' => [
        'flash' => [
            'unlink_successful'       => 'Sua conta do Patreon foi desvinculada com sucesso.',
            'link_successful'         => 'Seu Patreon foi vinculado com sucesso. Obrigado!',
            'patreon_session_expired' => 'Sua sessão no Patreon expirou. Por favor, tente novamente.',
            'session_expired'         => 'Sua sessão expirou. Por favor, tente novamente.',
            'patreon_error_occurred'  => 'Ocorreu um erro no lado do Patreon. Por favor, tente novamente mais tarde.',
            'internal_error_occurred' => 'Ocorreu um erro ao processar a resposta do Patreon - parece estar malformada. O erro foi registrado e será tratado. Por favor, tente novamente mais tarde.',
            'link_cancelled'          => 'A vinculação da sua conta do Patreon foi cancelada.',
            'email_not_verified'      => 'Sua conta do Patreon não foi vinculada porque o e-mail dela ainda não foi verificado. Verifique seu e-mail no Patreon e tente novamente.',
        ],
    ],
    'battlenet' => [
        'flash' => [
            'link_successful'          => '{0} Sua conta do Battle.net foi vinculada, mas não tem personagens de World of Warcraft.|{1} Sua conta do Battle.net foi vinculada e :count personagem foi lido.|[2,*] Sua conta do Battle.net foi vinculada e :count personagens foram lidos.',
            'unlink_successful'        => 'Sua conta do Battle.net foi desvinculada e seus personagens foram excluídos.',
            'link_cancelled'           => 'Sua conta do Battle.net não foi vinculada porque você não deu permissão no Battle.net. Nada mudou.',
            'session_expired'          => 'Esta vinculação do Battle.net expirou ou já foi usada. Nada mudou. Tente novamente.',
            'read_only_mode_enabled'   => 'O site está em modo somente leitura, por isso sua conta do Battle.net não foi vinculada. Tente novamente mais tarde.',
            'scope_missing'            => 'O Battle.net não deu permissão para ler seus personagens de World of Warcraft. Nada mudou. Tente novamente e deixe marcada a permissão do perfil de World of Warcraft.',
            'needs_relog'              => 'O Battle.net se recusou a listar seus personagens. Nada mudou. Saia da sua conta no site do Battle.net, entre de novo e tente novamente.',
            'region_failed'            => 'O Battle.net não conseguiu listar seus personagens em: :regions. Nada mudou. Tente novamente mais tarde.',
            'characters_skipped'       => 'Não foi possível ler alguns dos seus personagens, por isso eles não foram adicionados nem atualizados.',
            'characters_unreadable'    => 'O Battle.net retornou seus personagens, mas não foi possível ler nenhum deles. Nada mudou. Tente novamente mais tarde.',
            'battlenet_error_occurred' => 'Ocorreu um erro no lado do Battle.net. Nada mudou. Tente novamente mais tarde.',
            'public_character_saved'   => ':character agora é seu personagem público.',
            'public_character_cleared' => 'Nenhum dos seus personagens é exibido publicamente.',
        ],
    ],
    'dungeonroutecollection' => [
        'duplicate_name' => ':name (cópia)',
        'flash'          => [
            'collection_created'             => 'Coleção criada',
            'collection_updated'             => 'Coleção atualizada',
            'collection_deleted'             => 'Coleção excluída',
            'max_collections_reached'        => 'Você pode ter no máximo :max coleções.',
            'collection_duplicated'          => 'Coleção duplicada. Só você pode ver a cópia até alterar quem pode vê-la.',
            'collection_duplicated_left_out' => '{1} :count rota ficou de fora porque não corresponde à temporada escolhida.|[2,*] :count rotas ficaram de fora porque não correspondem à temporada escolhida.',
        ],
    ],
    'profile' => [
        'flash' => [
            'email_already_in_use'             => 'Esse nome de usuário já está em uso.',
            'username_already_in_use'          => 'Esse nome de usuário já está em uso.',
            'profile_updated'                  => 'Perfil atualizado',
            'unexpected_error_when_saving'     => 'Ocorreu um erro inesperado ao tentar salvar seu perfil',
            'privacy_settings_updated'         => 'Configurações de privacidade atualizadas',
            'notification_preferences_updated' => 'Preferências de notificação atualizadas',
            'creator_profile_updated'          => 'Perfil de criador atualizado',
            'password_changed'                 => 'Senha alterada',
            'new_password_equals_old_password' => 'Nova senha é igual à senha antiga',
            'new_passwords_do_not_match'       => 'As novas senhas não coincidem',
            'current_password_is_incorrect'    => 'Senha atual está incorreta',
            'tag_created_successfully'         => 'Tag criada com sucesso',
            'tag_already_exists'               => 'Esta tag já existe',
            'admins_cannot_delete_themselves'  => 'Administradores não podem se excluir!',
            'account_deleted_successfully'     => 'Conta excluída com sucesso.',
            'error_deleting_account'           => 'Ocorreu um erro. Por favor, tente novamente.',
            'api_token_created'                => 'Token de API criado. Copie-o agora: ele não será mostrado novamente.',
            'api_token_revoked'                => 'Token de API revogado',
        ],
        'error' => [
            'add_ad_free_giveaway_limit_reached'        => 'Não foi possível adicionar mais brindes sem anúncios. Limite atingido.',
            'add_ad_free_giveaway_already_ad_free'      => 'Não foi possível adicionar brindes sem anúncios, o usuário já está sem anúncios através da própria assinatura do Patreon.',
            'add_ad_free_giveaway_already_has_giveaway' => 'Não foi possível adicionar brindes sem anúncios, o usuário já está sem anúncios através de um brinde existente.',
            'remove_ad_free_giveaway_not_found'         => 'Não foi possível remover o brinde sem anúncios - o usuário não possui nenhum no momento.',
            'remove_ad_free_giveaway_not_yours'         => 'Não é possível remover brindes sem anúncios que não foram originalmente concedidos por você.',
        ],
    ],
    'season' => [
        'flash' => [
            'season_created' => 'Temporada criada',
            'season_updated' => 'Temporada atualizada',
        ],
    ],
    'spell' => [
        'error' => [
            'unable_to_save_spell' => 'Não foi possível salvar o feitiço',
        ],
        'flash' => [
            'spell_updated' => 'Feitiço atualizado',
            'spell_created' => 'Feitiço criado',
        ],
    ],
    'team' => [
        'flash' => [
            'team_updated'                        => 'Equipe atualizada',
            'team_created'                        => 'Equipe criada',
            'unable_to_find_team_for_invite_code' => 'Não foi possível encontrar uma equipe associada a este código de convite',
            'invite_accept_success'               => 'Sucesso! Você agora é membro da equipe %s.',
            'tag_created_successfully'            => 'Tag criada com sucesso',
            'tag_already_exists'                  => 'Esta tag já existe',
        ],
    ],
    'user' => [
        'flash' => [
            'account_deleted_successfully'      => 'Conta excluída com sucesso.',
            'account_deletion_error'            => 'Ocorreu um erro. Por favor, tente novamente.',
            'user_is_not_a_patron'              => 'Este usuário não é um Patron.',
            'all_benefits_granted_successfully' => 'Todos os benefícios concedidos com sucesso.',
            'error_granting_all_benefits'       => 'Ocorreu um erro ao tentar conceder todos os benefícios.',
        ],
    ],

    'admin' => [
        'dungeonroute' => [
            'flash' => [
                'updated' => 'Rota de masmorra atualizada com sucesso.',
                'deleted' => 'Rota de masmorra excluída com sucesso.',
                'claimed' => 'Rota de masmorra reivindicada com sucesso. Agora você é o proprietário.',
            ],
        ],
    ],

    'notification' => [
        'flash' => [
            'all_marked_read' => 'Todas as notificações foram marcadas como lidas',
        ],
    ],

    'api' => [
        'live_session_combat_log' => [
            'stored'          => 'Linhas do registro de combate armazenadas com sucesso.',
            'duplicate_batch' => 'Número de sequência do lote duplicado, ignorado.',
        ],
    ],

];
