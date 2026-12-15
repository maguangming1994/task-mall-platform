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

    'task_public_data' => [
        'collector' => [
            'enabled' => filter_var(env('TASK_PUBLIC_DATA_COLLECTOR_ENABLED', false), FILTER_VALIDATE_BOOL),
            'timeout_seconds' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_TIMEOUT_SECONDS', 15),
            'max_redirects' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_MAX_REDIRECTS', 4),
            'rate_limit_per_minute' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_RATE_LIMIT_PER_MINUTE', 30),
            'user_rate_limit_per_minute' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_USER_RATE_LIMIT_PER_MINUTE', 3),
            'circuit_min_attempts' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_CIRCUIT_MIN_ATTEMPTS', 5),
            'circuit_failure_rate' => (float) env('TASK_PUBLIC_DATA_COLLECTOR_CIRCUIT_FAILURE_RATE', 0.6),
            'circuit_window_seconds' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_CIRCUIT_WINDOW_SECONDS', 300),
            'circuit_cooldown_seconds' => (int) env('TASK_PUBLIC_DATA_COLLECTOR_CIRCUIT_COOLDOWN_SECONDS', 300),
        ],
        'agent' => [
            'token' => env('TASK_PUBLIC_DATA_AGENT_TOKEN', ''),
            'lease_seconds' => (int) env('TASK_PUBLIC_DATA_AGENT_LEASE_SECONDS', 120),
            'max_attempts' => (int) env('TASK_PUBLIC_DATA_AGENT_MAX_ATTEMPTS', 3),
        ],
        'ocr' => [
            'enabled' => filter_var(env('TASK_PUBLIC_DATA_OCR_ENABLED', false), FILTER_VALIDATE_BOOL),
            'base_url' => env('TASK_PUBLIC_DATA_OCR_BASE_URL', ''),
            'api_key' => env('TASK_PUBLIC_DATA_OCR_API_KEY', ''),
            'model' => env('TASK_PUBLIC_DATA_OCR_MODEL', ''),
            'timeout_seconds' => (int) env('TASK_PUBLIC_DATA_OCR_TIMEOUT_SECONDS', 45),
        ],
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
        // 素材图兜底解码用的 ImageMagick 可执行文件；留空则按 magick / convert 自动探测。
        'image_convert_bin' => env('AI_IMAGE_CONVERT_BIN', ''),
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
            'ai_lab_copy' => [
                'enabled' => true,
                'temperature' => 0.7,
                'max_tokens' => 900,
                'timeout' => 25,
                'daily_calls' => (int) env('AI_SCENE_AI_LAB_COPY_DAILY_CALLS', 5000),
                'fail_mode' => 'open',
            ],
            'material_classify' => [
                // 素材包图片分类：需要多模态模型，未配置 AI_VISION_MODEL 时沿用文本模型。
                'enabled' => filter_var(env('AI_MATERIAL_CLASSIFY_ENABLED', (string) env('AI_API_KEY', '') !== ''), FILTER_VALIDATE_BOOL),
                'temperature' => 0,
                'max_tokens' => 300,
                'timeout' => (int) env('AI_MATERIAL_CLASSIFY_TIMEOUT_SECONDS', 45),
                'daily_calls' => (int) env('AI_SCENE_MATERIAL_CLASSIFY_DAILY_CALLS', 20000),
                'fail_mode' => 'open',
            ],
        ],
        // 多模态（视觉）模型：独立配置 base_url/api_key/model，未配置时沿用上面的文本 provider。
        'vision' => [
            'base_url' => env('AI_VISION_BASE_URL', ''),
            'api_key' => env('AI_VISION_API_KEY', ''),
            'model' => env('AI_VISION_MODEL', ''),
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

    /*
    | AI 实验室：文案复用 AI 网关，图片/视频走拆分的 DashScope 适配器。
    | 未配置时只做显式提示，不发起请求、不写任务、不占额度。
    */
    'ai_lab' => [
        'module_code' => 'module_ai_lab',
        'capabilities' => [
            'copy' => ['enabled' => filter_var(env('AI_LAB_COPY_ENABLED', true), FILTER_VALIDATE_BOOL)],
            'image' => ['enabled' => filter_var(env('AI_LAB_IMAGE_ENABLED', true), FILTER_VALIDATE_BOOL)],
            'video' => ['enabled' => filter_var(env('AI_LAB_VIDEO_ENABLED', true), FILTER_VALIDATE_BOOL)],
        ],
        'providers' => [
            'image' => [
                'name' => 'dashscope',
                'base_url' => env('AI_LAB_IMAGE_BASE_URL', 'https://dashscope.aliyuncs.com'),
                'api_key' => env('AI_LAB_IMAGE_API_KEY', env('DASHSCOPE_API_KEY', '')),
                'model' => env('AI_LAB_IMAGE_MODEL', 'wanx2.1-t2i-turbo'),
                'submit_path' => env('AI_LAB_IMAGE_SUBMIT_PATH', '/api/v1/services/aigc/text2image/image-synthesis'),
                'task_path' => env('AI_LAB_IMAGE_TASK_PATH', '/api/v1/tasks/{taskId}'),
                'timeout_seconds' => (int) env('AI_LAB_IMAGE_TIMEOUT_SECONDS', 30),
                'poll_timeout_seconds' => (int) env('AI_LAB_IMAGE_POLL_TIMEOUT_SECONDS', 300),
            ],
            'video' => [
                'name' => 'dashscope',
                'base_url' => env('AI_LAB_VIDEO_BASE_URL', 'https://dashscope.aliyuncs.com'),
                'api_key' => env('AI_LAB_VIDEO_API_KEY', env('DASHSCOPE_API_KEY', '')),
                'model' => env('AI_LAB_VIDEO_MODEL', 'wan2.5-i2v-preview'),
                'submit_path' => env('AI_LAB_VIDEO_SUBMIT_PATH', '/api/v1/services/aigc/video-generation/video-synthesis'),
                'task_path' => env('AI_LAB_VIDEO_TASK_PATH', '/api/v1/tasks/{taskId}'),
                'timeout_seconds' => (int) env('AI_LAB_VIDEO_TIMEOUT_SECONDS', 30),
                'poll_timeout_seconds' => (int) env('AI_LAB_VIDEO_POLL_TIMEOUT_SECONDS', 900),
            ],
        ],
        'pricing' => [
            'image_micros_per_image' => (int) env('AI_LAB_PRICE_IMAGE_MICROS', 0),
            'video_micros_per_second' => [
                '480P' => (int) env('AI_LAB_PRICE_VIDEO_480P_MICROS', 0),
                '720P' => (int) env('AI_LAB_PRICE_VIDEO_720P_MICROS', 0),
                '1080P' => (int) env('AI_LAB_PRICE_VIDEO_1080P_MICROS', 0),
            ],
        ],
        'credits' => [
            'prices' => [
                'copy' => (int) env('AI_LAB_CREDIT_COPY', 1),
                'image' => (int) env('AI_LAB_CREDIT_IMAGE', 10),
                'video_base_5s' => (int) env('AI_LAB_CREDIT_VIDEO_BASE_5S', 100),
            ],
            'resolution_multiplier' => [
                '480P' => (float) env('AI_LAB_CREDIT_480P_MULTIPLIER', 1.0),
                '720P' => (float) env('AI_LAB_CREDIT_720P_MULTIPLIER', 1.8),
                '1080P' => (float) env('AI_LAB_CREDIT_1080P_MULTIPLIER', 3.0),
            ],
        ],
        'defaults' => [
            'user' => ['copy' => 20, 'image' => 5, 'video' => 1],
            'store' => ['copy' => 100, 'image' => 20, 'video' => 4],
        ],
        'limits' => [
            'max_prompt_chars' => (int) env('AI_LAB_MAX_PROMPT_CHARS', 1500),
            'max_active' => ['copy' => 2, 'image' => 3, 'video' => 1],
            'max_regenerate' => 2,
        ],
        'replica' => [
            'limits' => [
                'max_bytes' => (int) env('AI_LAB_REPLICA_MAX_BYTES', 104_857_600),
                'max_duration_seconds' => (int) env('AI_LAB_REPLICA_MAX_DURATION', 60),
            ],
            'platforms' => [
                'douyin' => [
                    'api_base' => env('AI_LAB_DOUYIN_API_BASE', ''),
                    'access_token' => env('AI_LAB_DOUYIN_ACCESS_TOKEN', ''),
                ],
                'kuaishou' => [
                    'api_base' => env('AI_LAB_KUAISHOU_API_BASE', ''),
                    'access_token' => env('AI_LAB_KUAISHOU_ACCESS_TOKEN', ''),
                ],
            ],
        ],
        'asset_disk' => env('AI_LAB_ASSET_DISK', 'local'),
        'retention_days' => (int) env('AI_LAB_RETENTION_DAYS', 30),
    ],

    'short_drama' => [
        'queue' => env('SHORT_DRAMA_QUEUE', 'ai-lab'),
        'source_disk' => env('SHORT_DRAMA_SOURCE_DISK', 'local'),
        'poll_interval_seconds' => (int) env('SHORT_DRAMA_POLL_INTERVAL_SECONDS', 5),
        'poll_timeout_seconds' => (int) env(
            'SHORT_DRAMA_POLL_TIMEOUT_SECONDS',
            env('AI_LAB_VIDEO_POLL_TIMEOUT_SECONDS', 900),
        ),
    ],

    /*
    | 阿里云盘 OAuth：临时 Client ID 来自网页版前端抓包。
    | 未来阿里云盘轮换 Client ID 或暂停个人开发者申请时，
    | 改这里就行，不用动代码里的硬编码常量。
    */
    'aliyun_drive' => [
        'client_id' => env('ALIYUN_DRIVE_CLIENT_ID', '25dzX3vbYqktVxyX'),
        'client_secret' => env('ALIYUN_DRIVE_CLIENT_SECRET', ''),
        'redirect_uri' => env('ALIYUN_DRIVE_REDIRECT_URI', 'https://www.alipan.com/sign/callback'),
    ],

];
