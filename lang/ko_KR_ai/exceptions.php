<?php

return [

    'handler' => [
        'api_model_not_found'   => ':ids을(를) :model에서 찾을 수 없습니다.',
        'api_route_not_found'   => 'API 경로를 찾을 수 없습니다.',
        'internal_server_error' => '내부 서버 오류',
        'unauthenticated'       => '인증되지 않음',
        'missing_scope'         => '액세스 토큰에 필수 권한 범위가 없습니다: :scopes',
        'forbidden'             => '접근 금지',
        'too_many_requests'     => '요청이 너무 많습니다.',
    ],
    'mdt' => [
        'mdt_string_truncated'    => '이 MDT 문자열이 잘린 것 같습니다. 일부만 붙여넣어졌습니다. MDT에서 전체 문자열을 다시 복사하여 붙여넣으세요.',
        'mdt_string_pasted_twice' => '이 MDT 문자열이 두 번 붙여넣어진 것 같습니다. 입력란을 비우고 MDT의 문자열을 한 번만 붙여넣으세요.',
    ],

];
