<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids не найден для :model',
        'api_route_not_found'   => 'Маршрут API не найден',
        'internal_server_error' => 'Внутренняя ошибка сервера',
        'unauthenticated'       => 'Не аутентифицирован',
        'missing_scope'         => 'У Вашего токена доступа нет обязательного разрешения: :scopes',
        'forbidden'             => 'Доступ запрещен',
        'too_many_requests'     => 'Слишком много запросов',
    ],
    'mdt' => [
        'mdt_string_truncated'    => 'Похоже, эта строка MDT обрезана — вставлена только ее часть. Скопируйте всю строку из MDT еще раз и вставьте ее.',
        'mdt_string_pasted_twice' => 'Похоже, эта строка MDT вставлена дважды. Очистите поле и вставьте строку из MDT один раз.',
    ],

];
