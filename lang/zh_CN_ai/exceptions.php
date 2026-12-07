<?php

return [

    'handler' => [
        'api_model_not_found'   => '未找到 :ids 对于 :model',
        'api_route_not_found'   => '未找到 API 路径',
        'internal_server_error' => '内部服务器错误',
        'unauthenticated'       => '未认证',
        'missing_scope'         => '您的访问令牌缺少必需的权限范围：:scopes',
        'forbidden'             => '禁止访问',
        'too_many_requests'     => '请求过多',
    ],
    'mdt' => [
        'mdt_string_truncated'    => '此 MDT 字符串似乎不完整——只粘贴了其中一部分。请从 MDT 重新复制完整字符串并粘贴。',
        'mdt_string_pasted_twice' => '此 MDT 字符串似乎被粘贴了两次。请清空输入框，然后从 MDT 粘贴一次字符串。',
    ],

];
