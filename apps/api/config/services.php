<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'xp' => [
        'base_url' => env('XP_BASE_URL', 'https://xp.vvbot.cc'),
        'api_key' => env('XP_API_KEY'),
        'timeout_seconds' => (int) env('XP_TIMEOUT_SECONDS', 35),
    ],

    'yunlaba' => [
        'enabled' => filter_var(env('YUNLABA_ENABLED', false), FILTER_VALIDATE_BOOL),
        'express_external_enabled' => filter_var(env('YUNLABA_EXPRESS_EXTERNAL_ENABLED', true), FILTER_VALIDATE_BOOL),
        'store_external_enabled' => filter_var(env('YUNLABA_STORE_EXTERNAL_ENABLED', true), FILTER_VALIDATE_BOOL),
        'source' => env('YUNLABA_SOURCE', ''),
        'app_id' => env('YUNLABA_APP_ID', ''),
        'app_secret' => env('YUNLABA_APP_SECRET', ''),
        'base_url' => env('YUNLABA_BASE_URL', 'https://pao.ylb.io'),
        'timeout_seconds' => (int) env('YUNLABA_TIMEOUT_SECONDS', 15),
        'retry_limit' => (int) env('YUNLABA_RETRY_LIMIT', 8),
        'urge_cooldown_seconds' => (int) env('YUNLABA_URGE_COOLDOWN_SECONDS', 300),
    ],

    'green' => [
        'access_key_id' => env('GREEN_ACCESS_KEY_ID'),
        'access_key_secret' => env('GREEN_ACCESS_KEY_SECRET'),
    ],

    // 兼容旧发帖机器人配置；AI 网关在 primary 未配置时回退读取这里
    'robot_ai' => [
        'base_url' => env('ROBOT_AI_BASE_URL', ''),
        'api_key' => env('ROBOT_AI_API_KEY', ''),
        'model' => env('ROBOT_AI_MODEL', ''),
    ],

    /*
    | AI 网关：所有 AI 调用的唯一出口，走任意 OpenAI 兼容接口（百炼 / DeepSeek / 豆包 / GLM）。
    | enabled 为 null 时跟随「是否已配置可用 provider」自动判断。
    */
    'ai' => [
        // null = 跟随是否已配置可用 provider；空字符串同样视为未显式开关
        'enabled' => in_array(env('AI_ENABLED'), [null, ''], true)
            ? null
            : filter_var(env('AI_ENABLED'), FILTER_VALIDATE_BOOL),
        'providers' => [
            'primary' => [
                'base_url' => env('AI_BASE_URL') ?: env('ROBOT_AI_BASE_URL', ''),
                'api_key' => env('AI_API_KEY') ?: env('ROBOT_AI_API_KEY', ''),
                'model' => env('AI_MODEL') ?: env('ROBOT_AI_MODEL', ''),
            ],
            'fallback' => [
                'base_url' => env('AI_FALLBACK_BASE_URL', ''),
                'api_key' => env('AI_FALLBACK_API_KEY', ''),
                'model' => env('AI_FALLBACK_MODEL', ''),
            ],
        ],
        'scenes' => [
            'robot_post_generate' => [
                'enabled' => true,
                'temperature' => 0.9,
                'max_tokens' => 3200,
                'timeout' => 45,
                'daily_calls' => (int) env('AI_SCENE_ROBOT_POST_DAILY_CALLS', 500),
                'fail_mode' => 'open',
            ],
            'content_moderation' => [
                // 未显式配置时：只有主动配置了新版网关 AI_API_KEY 才启用；仅依赖旧 ROBOT_AI_* 的存量环境保持关闭。
                'enabled' => filter_var(
                    env('AI_MODERATION_ENABLED', (string) env('AI_API_KEY', '') !== ''),
                    FILTER_VALIDATE_BOOL,
                ),
                'temperature' => 0,
                'max_tokens' => 200,
                'timeout' => (int) env('AI_MODERATION_TIMEOUT_SECONDS', 8),
                'daily_calls' => (int) env('AI_SCENE_MODERATION_DAILY_CALLS', 20000),
                'fail_mode' => 'closed',
            ],
            'task_polish' => [
                'enabled' => true,
                'temperature' => 0.5,
                'max_tokens' => 800,
                'timeout' => 15,
                'daily_calls' => (int) env('AI_SCENE_TASK_POLISH_DAILY_CALLS', 2000),
                'fail_mode' => 'open',
            ],
            'material_summary' => [
                'enabled' => true,
                'temperature' => 0.3,
                'max_tokens' => 500,
                'timeout' => 20,
                'daily_calls' => (int) env('AI_SCENE_MATERIAL_SUMMARY_DAILY_CALLS', 1000),
                'fail_mode' => 'open',
            ],
            'support_qa' => [
                'enabled' => true,
                'temperature' => 0.4,
                'max_tokens' => 600,
                'timeout' => 20,
                'daily_calls' => (int) env('AI_SCENE_SUPPORT_QA_DAILY_CALLS', 3000),
                'fail_mode' => 'open',
            ],
        ],
        // 阿里云内容安全判定 review 后，是否允许 AI 复核直接放行（默认只加严、不自动放行）
        'content_moderation' => [
            'auto_pass' => filter_var(env('AI_MODERATION_AUTO_PASS', false), FILTER_VALIDATE_BOOL),
        ],
        // 成本估算单价（微元 / 千 token），仅用于记账统计，不影响调用
        'pricing' => [
            'input_micros_per_1k' => (int) env('AI_PRICE_INPUT_MICROS_PER_1K', 800),
            'output_micros_per_1k' => (int) env('AI_PRICE_OUTPUT_MICROS_PER_1K', 2000),
        ],
        // 0 = 只记 input_hash，不落 prompt 原文
        'log_prompt_chars' => (int) env('AI_LOG_PROMPT_CHARS', 0),
    ],

];
