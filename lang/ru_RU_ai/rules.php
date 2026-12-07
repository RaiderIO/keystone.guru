<?php

return [

    'banned_ip_range_rule' => [
        'invalid'         => 'Это не является допустимым IP-адресом или диапазоном CIDR.',
        'range_too_broad' => 'Этот диапазон слишком широк - максимально допустимый диапазон /:min.',
        'self_lockout'    => 'Вы не можете заблокировать диапазон, который включает ваш собственный IP-адрес.',
    ],
    'translation_keeps_markup_rule' => [
        'placeholders' => 'Сохраните плейсхолдеры английского текста в точности: :placeholders.',
        'tags'         => 'Сохраните HTML-теги английского текста в точности и не добавляйте новых.',
        'plural_forms' => 'Сохраните то же количество форм, разделенных символом |, что и в английском тексте.',
    ],
    'create_route_npc_chronological_rule' => [
        'message' => 'Npc(s) :npcs diedAt должен быть раньше engagedAt!',
    ],
    'dungeon_route_level_rule' => [
        'message' => 'Вы должны выбрать диапазон уровней ключа.',
    ],
    'faction_selection_required_rule' => [
        'message' => 'Вам нужно выбрать фракцию для этого подземелья.',
    ],
    'json_string_count_rule' => [
        'message_min' => 'JSON-строка должна содержать не менее :min_count элементов.',
        'message_max' => 'JSON-строка должна содержать не более :max_count элементов.',
    ],
    'map_icon_type_role_check_rule' => [
        'message' => 'Этот тип иконки карты недоступен для вашего уровня доступа.',
    ],
    'user_slug_available_rule' => [
        'taken' => 'Это имя пользователя уже занято.',
    ],
    'relative_url_rule' => [
        'not_relative' => 'Ссылка должна быть путем на этом сайте и начинаться с одной косой черты.',
    ],
    'vanity_key_rule' => [
        'invalid'  => 'Собственный URL может содержать только строчные латинские буквы, цифры и дефисы.',
        'length'   => 'Длина собственного URL должна быть от :min до :max символов.',
        'reserved' => 'Этот собственный URL зарезервирован.',
        'taken'    => 'Этот собственный URL уже занят.',
    ],
];
