<?php
declare(strict_types=1);

return [
    // 企业微信后台: 我的企业 -> 企业 ID
    'corp_id' => 'wwxxxxxxxxxxxxxxxx',

    // 自建应用详情页里的 AgentId 和 Secret
    'agent_id' => 1000002,
    'secret' => 'YOUR_WECOM_APP_SECRET',

    // 自建应用的接收消息服务器配置
    'token' => 'YOUR_CALLBACK_TOKEN',
    'encoding_aes_key' => 'YOUR_43_CHARS_ENCODING_AES_KEY',

    // 建议第一次先留空数组，发一条 /help 后从 ~/data/wecom.log 里拿 FromUserName，再填进白名单。
    'allowed_users' => [],

    // DeepSeek / OpenAI-compatible 配置
    'deepseek_api_base' => 'https://api.deepseek.com',
    'deepseek_api_key' => 'YOUR_DEEPSEEK_API_KEY',
    'deepseek_model' => 'deepseek-chat',
    'deepseek_temperature' => 0.7,
    'deepseek_max_tokens' => 500,
    'deepseek_timeout' => 8,

    // 手机服务器出口 IP 不固定；默认走企业微信被动回复，不主动推送。
    'prefer_passive_ai_reply' => true,
    'auto_push_ai_result' => false,
];
