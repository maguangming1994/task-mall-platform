<?php

return [
    // 是否允许导师选择「跨校区售卖」；关闭后新建/编辑课程只能本校可见。
    'cross_campus_enabled' => (bool) env('COURSE_CROSS_CAMPUS_ENABLED', true),

    // 学习进度：视频播放达到该比例即视为完成。
    'video_complete_ratio' => (float) env('COURSE_VIDEO_COMPLETE_RATIO', 0.9),
];
