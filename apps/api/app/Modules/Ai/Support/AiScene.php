<?php

namespace App\Modules\Ai\Support;

/** AI 场景标识：与 config('services.ai.scenes') 的键一一对应。 */
final class AiScene
{
    public const ROBOT_POST_GENERATE = 'robot_post_generate';

    public const CONTENT_MODERATION = 'content_moderation';

    public const TASK_POLISH = 'task_polish';

    public const MATERIAL_SUMMARY = 'material_summary';

    public const SUPPORT_QA = 'support_qa';

    public const AI_LAB_COPY = 'ai_lab_copy';

    public const MATERIAL_CLASSIFY = 'material_classify';
}
