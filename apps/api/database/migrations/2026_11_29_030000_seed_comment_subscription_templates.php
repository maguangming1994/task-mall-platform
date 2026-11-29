<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 为「评论发布成功 / 评论审核通过」两个场景写入微信小程序与公众号订阅模板。
 *
 * 设计要点：
 *   1. 用查询构造器实现，与数据库方言无关（测试库 sqlite / 生产库 pgsql 均可执行）；
 *   2. 幂等：模板主表与版本 1 已存在则跳过，不会覆盖人工配置；
 *   3. 复用已发布的 community_post_commented 模板的 body / 变量 / 微信模板 ID，
 *      使新场景与现有「收到评论 / 收到回复」共用同一套微信模板（订阅授权按模板 ID 计，
 *      共用后评论时已有的一次授权即可覆盖这些场景，不会被小程序单次 3 个模板上限挤掉）；
 *   4. created_by_admin_id 为非空外键，测试库迁移阶段尚无管理员时整体跳过，
 *      不影响测试套件；生产库必然存在管理员，正常写入。
 *
 * 场景渠道开关（in_app + wechat_mini + wechat_oa）由
 * 2026_11_29_020000_enable_comment_published_subscription_channels 负责。
 */
return new class extends Migration
{
    private const REF_SCENE = 'community_post_commented';

    /** @var array<int,array{scene:string,channel:string,subject:string}> */
    private const TARGETS = [
        ['scene' => 'comment_published', 'channel' => 'wechat_mini', 'subject' => '评论已发布'],
        ['scene' => 'comment_published', 'channel' => 'wechat_oa', 'subject' => '评论已发布'],
        ['scene' => 'comment_review_approved', 'channel' => 'wechat_mini', 'subject' => '评论审核通过'],
        ['scene' => 'comment_review_approved', 'channel' => 'wechat_oa', 'subject' => '评论审核通过'],
    ];

    private const DEFAULT_BODY = '{"thing1":"{{post_title}}","thing2":"{{comment_excerpt}}","character_string3":"{{occurred_at}}"}';

    /** @var array<int,string> */
    private const DEFAULT_VARIABLES = ['post_title', 'comment_excerpt', 'occurred_at'];

    public function up(): void
    {
        $adminId = DB::table('admin_users')->orderBy('id')->value('id');
        if ($adminId === null) {
            return;
        }

        $now = now();
        foreach (self::TARGETS as $target) {
            $ref = DB::table('notification_templates as t')
                ->join('notification_template_versions as v', function ($join): void {
                    $join->on('v.notification_template_id', '=', 't.id')
                        ->on('v.version_no', '=', 't.current_version_no');
                })
                ->where('t.scene_code', self::REF_SCENE)
                ->where('t.channel', $target['channel'])
                ->where('t.locale', 'zh-CN')
                ->where('t.status', 'published')
                ->where('v.status', 'published')
                ->first(['v.body', 'v.allowed_variables', 'v.provider_template_id']);

            $body = $ref->body ?? self::DEFAULT_BODY;
            $variables = self::DEFAULT_VARIABLES;
            if (! empty($ref->allowed_variables)) {
                $decoded = json_decode($ref->allowed_variables, true);
                if (is_array($decoded) && $decoded !== []) {
                    $variables = array_values(array_unique($decoded));
                }
            }
            $providerId = $ref->provider_template_id ?? null;

            $templateId = DB::table('notification_templates')
                ->where('scene_code', $target['scene'])
                ->where('channel', $target['channel'])
                ->where('locale', 'zh-CN')
                ->value('id');

            if ($templateId === null) {
                $templateId = DB::table('notification_templates')->insertGetId([
                    'public_id' => (string) Str::ulid(),
                    'scene_code' => $target['scene'],
                    'channel' => $target['channel'],
                    'locale' => 'zh-CN',
                    'status' => 'published',
                    'current_version_no' => 1,
                    'created_by_admin_id' => $adminId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $versionExists = DB::table('notification_template_versions')
                ->where('notification_template_id', $templateId)
                ->where('version_no', 1)
                ->exists();

            if (! $versionExists) {
                DB::table('notification_template_versions')->insert([
                    'notification_template_id' => $templateId,
                    'version_no' => 1,
                    'subject' => $target['subject'],
                    'body' => $body,
                    'allowed_variables' => json_encode($variables),
                    'provider_template_id' => $providerId,
                    'status' => 'published',
                    'created_by_admin_id' => $adminId,
                    'published_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('notification_templates')
                ->where('id', $templateId)
                ->update([
                    'status' => 'published',
                    'current_version_no' => 1,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        // 向前兼容：不删除模板数据，避免回滚时丢失人工配置；如需清理请在管理端操作。
    }
};
