<?php

namespace Tests\Feature;

use App\Modules\Notification\Services\NotificationSceneRegistry;
use Tests\TestCase;

class NotificationSceneRegistryContractTest extends TestCase
{
    public function test_every_template_placeholder_is_whitelisted(): void
    {
        $registry = app(NotificationSceneRegistry::class);
        foreach ($registry->all() as $code => $scene) {
            $allowed = $scene['allowed_variables'];
            $haystack = ((string) $scene['default_body']).' '.((string) $scene['deep_link']);
            preg_match_all('/\{\{(\w+)\}\}/', $haystack, $matches);
            $placeholders = array_values(array_unique($matches[1] ?? []));
            $missing = array_values(array_diff($placeholders, $allowed));

            $this->assertSame(
                [],
                $missing,
                "场景 [{$code}] 的模板使用了未在白名单中的变量：".implode(',', $missing),
            );
        }
    }

    public function test_talent_profile_scenes_are_registered_and_renderable(): void
    {
        $registry = app(NotificationSceneRegistry::class);

        // 达人停用/恢复通知必须在注册表中，否则微信渠道无法解析模板。
        $this->assertTrue($registry->has('talent_profile_suspended'));
        $this->assertTrue($registry->has('talent_profile_resumed'));

        $suspended = $registry->get('talent_profile_suspended');
        $this->assertContains('review_note', $suspended['allowed_variables']);
        $this->assertContains('profile_id', $suspended['allowed_variables']);

        // 升级通知正文使用 {{level_name}}，变量白名单与发送方 payload 必须同时提供它。
        $level = $registry->get('talent_level_upgraded');
        $this->assertContains('level_name', $level['allowed_variables']);
        $this->assertContains('level_code', $level['allowed_variables']);
        $this->assertStringContainsString('{{level_name}}', (string) $level['default_body']);
    }
}
