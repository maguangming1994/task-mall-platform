<?php

return [
    'circle' => [
        // 置顶/精华默认有效期，0 表示永久。
        'pin_days' => (int) env('COMMUNITY_CIRCLE_PIN_DAYS', 7),
        'feature_days' => (int) env('COMMUNITY_CIRCLE_FEATURE_DAYS', 30),
        // 自动置顶：点赞达到阈值且圈子当前没有有效置顶时，自动置顶最高赞动态。
        'auto_pin_enabled' => filter_var(env('COMMUNITY_CIRCLE_AUTO_PIN_ENABLED', true), FILTER_VALIDATE_BOOL),
        'auto_pin_likes' => (int) env('COMMUNITY_CIRCLE_AUTO_PIN_LIKES', 10),
        'auto_pin_window_days' => (int) env('COMMUNITY_CIRCLE_AUTO_PIN_WINDOW_DAYS', 7),
        'auto_pin_days' => (int) env('COMMUNITY_CIRCLE_AUTO_PIN_DAYS', 7),
    ],
];
