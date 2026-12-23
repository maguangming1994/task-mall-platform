<?php

namespace Database\Seeders;

use App\Modules\Operations\Models\FeatureFlag;
use Illuminate\Database\Seeder;

class ReleaseControlSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'checkout_v2', 'name' => '新版结算流程'],
            ['code' => 'community_video', 'name' => '社区视频内容'],
            ['code' => 'external_notifications', 'name' => '微信与短信外部投递'],
        ] as $flag) {
            FeatureFlag::query()->firstOrCreate(['code' => $flag['code']], $flag + ['mode' => 'disabled', 'rollout_percentage' => 0, 'platform_modes' => ['h5' => 'enabled'], 'version' => 1]);
        }

        // 审核状态全局开关：enabled=审核中（展示审核中文案），disabled=审核过（展示审核过文案）
        FeatureFlag::query()->firstOrCreate(
            ['code' => 'review_in_progress'],
            ['name' => '审核中占位文案', 'mode' => 'disabled', 'rollout_percentage' => 0, 'version' => 1],
        );

        // 功能模块开关：管控已上线模块（审核场景），默认开启，仅可用 disabled/enabled 两态。
        // 每套文案包含「标题」与「描述」，分别用于审核中与审核过两种状态。
        $moduleDefaults = [
            ['code' => 'module_tasks', 'name' => '任务大厅', 'reviewing' => ['功能升级中', '任务大厅正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '任务大厅正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_task_publish', 'name' => '任务发布中心', 'reviewing' => ['功能升级中', '发布中心正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '发布中心正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_mall', 'name' => '商城浏览', 'reviewing' => ['功能升级中', '积分商城正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '积分商城正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_mall_trade', 'name' => '商城交易', 'reviewing' => ['功能升级中', '商城交易正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '商城交易正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_after_sale', 'name' => '售后服务', 'reviewing' => ['功能升级中', '售后服务正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '售后服务正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_community', 'name' => '社区浏览', 'reviewing' => ['功能升级中', '校园社区正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '校园社区正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_community_post', 'name' => '社区发帖', 'reviewing' => ['功能升级中', '发帖功能正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '发帖功能正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_community_ad', 'name' => '社区广告投放', 'reviewing' => ['功能升级中', '广告投放功能正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '广告投放功能正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_wallet', 'name' => '钱包资产', 'reviewing' => ['功能升级中', '钱包资产正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '钱包资产正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_wallet_recharge', 'name' => '余额充值', 'reviewing' => ['功能升级中', '余额充值正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '余额充值正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_withdraw', 'name' => '提现', 'reviewing' => ['功能升级中', '提现功能正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '提现功能正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_referrals', 'name' => '邀请推荐', 'reviewing' => ['功能升级中', '邀请推荐正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '邀请推荐正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_checkin', 'name' => '每日签到', 'reviewing' => ['功能升级中', '每日签到正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '每日签到正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_second_hand', 'name' => '校园闲置', 'reviewing' => ['功能升级中', '校园闲置正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '校园闲置正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_chat', 'name' => '即时聊天', 'reviewing' => ['功能升级中', '即时聊天正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '即时聊天正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_express_pickup', 'name' => '快递代取', 'reviewing' => ['功能升级中', '快递代取正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '快递代取正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_rider', 'name' => '骑手认证', 'reviewing' => ['功能升级中', '骑手认证正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '骑手认证正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_carpool', 'name' => '校园拼车', 'reviewing' => ['功能升级中', '校园拼车正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '校园拼车正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_campus_calendar', 'name' => '校园校历', 'reviewing' => ['功能升级中', '校园校历正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '校园校历正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_circle', 'name' => '校园圈子', 'reviewing' => ['功能升级中', '校园圈子正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '校园圈子正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
            ['code' => 'module_meal_draw', 'name' => '霸王餐抽奖', 'reviewing' => ['功能升级中', '霸王餐活动正在升级优化，稍作等待，精彩马上回来。'], 'reviewed' => ['服务维护中', '霸王餐活动正在进行服务升级，预计很快恢复，感谢你的耐心等待。']],
        ];

        foreach ($moduleDefaults as $flag) {
            FeatureFlag::query()->firstOrCreate(
                ['code' => $flag['code']],
                [
                    'name' => $flag['name'],
                    'mode' => 'enabled',
                    'rollout_percentage' => 100,
                    // H5 端默认全量开放；提现涉及资金合规，保持跟随全局。
                    'platform_modes' => ['h5' => $flag['code'] === 'module_withdraw' ? 'inherit' : 'enabled'],
                    'version' => 1,
                    'placeholder_title_reviewing' => $flag['reviewing'][0],
                    'placeholder_desc_reviewing' => $flag['reviewing'][1],
                    'placeholder_title_reviewed' => $flag['reviewed'][0],
                    'placeholder_desc_reviewed' => $flag['reviewed'][1],
                ],
            );
        }

        // 校园门店：门店入驻与线上点餐属平台型餐饮服务，未取得对应类目/资质前默认关闭，
        // 避免小程序审核因类目不符被驳回；资质补齐后由管理员在后台「功能开关」开启。
        foreach ([
            ['code' => 'module_store', 'name' => '校园门店', 'desc' => '校园门店正在维护升级，敬请期待。'],
            ['code' => 'module_store_apply', 'name' => '门店入驻', 'desc' => '门店入驻正在维护升级，敬请期待。'],
        ] as $flag) {
            FeatureFlag::query()->firstOrCreate(
                ['code' => $flag['code']],
                [
                    'name' => $flag['name'],
                    'mode' => 'disabled',
                    'rollout_percentage' => 0,
                    'platform_modes' => ['h5' => 'inherit'],
                    'version' => 1,
                    'placeholder_title_reviewing' => '功能升级中',
                    'placeholder_desc_reviewing' => $flag['desc'],
                    'placeholder_title_reviewed' => '功能维护中',
                    'placeholder_desc_reviewed' => $flag['desc'],
                ],
            );
        }

        // 暂未上线能力：默认全局关闭，小程序端不出现任何入口；
        // 审核上线后由管理员在后台「功能开关」把 mode 改为 enabled 即可热生效（60 秒缓存）。
        foreach ([
            ['code' => 'module_membership', 'name' => '校园 PLUS 会员'],
            ['code' => 'module_follow', 'name' => '关注作者'],
            ['code' => 'module_identity_verification', 'name' => '实名认证'],
            ['code' => 'module_feedback', 'name' => '意见反馈'],
            ['code' => 'module_material', 'name' => '资料共享'],
            ['code' => 'module_material_post', 'name' => '投喂资料'],
            ['code' => 'module_material_request', 'name' => '求资料'],
            ['code' => 'module_distribution', 'name' => '商品分销'],
            // 幸运大转盘：默认两端全关，管理员在后台「功能开关」开启后才对外可见（fail-close）
            ['code' => 'module_lottery', 'name' => '幸运大转盘', 'platform_modes' => ['h5' => 'disabled', 'wechat-mini' => 'disabled']],
            // 在线课程：开发中，默认关闭；课程相关测试在 setUp 中显式开启（fail-close）
            ['code' => 'module_course', 'name' => '在线课程'],
            ['code' => 'module_course_apply', 'name' => '导师/班主任认证'],
            ['code' => 'module_course_tutor', 'name' => '导师工作台'],
            ['code' => 'module_talent', 'name' => '达人中心'],
            ['code' => 'module_ai_lab', 'name' => 'AI 实验室'],
            // 培训考核：默认关闭，配置好题库与考核规则后在后台开启；关闭时不做接单前考试拦截。
            ['code' => 'module_exam', 'name' => '培训考核'],
        ] as $flag) {
            FeatureFlag::query()->firstOrCreate(
                ['code' => $flag['code']],
                [
                    'name' => $flag['name'],
                    'mode' => 'disabled',
                    'rollout_percentage' => 0,
                    'platform_modes' => $flag['platform_modes'] ?? ['h5' => 'enabled'],
                    'version' => 1,
                    'placeholder_title_reviewing' => '开发中',
                    'placeholder_desc_reviewing' => '该功能正在开发中，敬请期待。',
                    'placeholder_title_reviewed' => '开发中',
                    'placeholder_desc_reviewed' => '该功能正在开发中，敬请期待。',
                ],
            );
        }

        // 提现功能：生产环境永久关闭，审核期与审核过均不可用，入口与页面统一显示占位。
        if (app()->environment('production')) {
            FeatureFlag::query()->where('code', 'module_withdraw')->update([
                'mode' => 'disabled',
                'rollout_percentage' => 0,
                'platform_modes' => ['h5' => 'inherit'],
                'placeholder_title_reviewing' => '开发中',
                'placeholder_desc_reviewing' => '该功能正在开发中，敬请期待。',
                'placeholder_title_reviewed' => '开发中',
                'placeholder_desc_reviewed' => '该功能正在开发中，敬请期待。',
            ]);
        }
    }
}
