<?php

namespace App\Modules\Operations\Support;

/**
 * 服务端功能模块注册表（单一事实源）。
 *
 * code 集合、父子链必须与小程序 apps/user-app/src/platform/modules.ts
 * 的 MODULE_REGISTRY 保持同口径，由 tests/Unit/ModuleRegistryTest 守护一致性。
 * 新增模块时只需在此处登记一处，门禁/能力下发/管理矩阵均从本注册表驱动。
 */
class ModuleRegistry
{
    /**
     * @var array<string, array{name: string, parent: ?string, group: string}>
     */
    private const MODULES = [
        'module_tasks' => ['name' => '任务大厅', 'parent' => null, 'group' => 'task'],
        'module_task_publish' => ['name' => '任务发布中心', 'parent' => 'module_tasks', 'group' => 'task'],
        // 培训考核：按任务分类绑定学习资料与试卷，通过后才可接单。
        'module_exam' => ['name' => '培训考核', 'parent' => 'module_tasks', 'group' => 'task'],
        'module_mall' => ['name' => '积分商城', 'parent' => null, 'group' => 'mall'],
        'module_mall_trade' => ['name' => '商城交易', 'parent' => 'module_mall', 'group' => 'mall'],
        'module_after_sale' => ['name' => '售后服务', 'parent' => 'module_mall_trade', 'group' => 'mall'],
        'module_distribution' => ['name' => '商品分销', 'parent' => 'module_mall_trade', 'group' => 'mall'],
        // 校园门店：门店浏览与线上点餐，涉及餐饮点餐平台类目，独立开关便于审核期整体下线。
        'module_store' => ['name' => '校园门店', 'parent' => null, 'group' => 'store'],
        // 门店入驻：商家申请开店与门店工作台，属平台入驻渠道，与门店浏览分开管控。
        'module_store_apply' => ['name' => '门店入驻', 'parent' => 'module_store', 'group' => 'store'],
        'module_community' => ['name' => '校园社区', 'parent' => null, 'group' => 'community'],
        'module_community_post' => ['name' => '社区发帖', 'parent' => 'module_community', 'group' => 'community'],
        // 社区广告投放：付费推广/置顶，涉广告类目，独立开关便于审核期单独下线。
        'module_community_ad' => ['name' => '社区广告投放', 'parent' => 'module_community', 'group' => 'community'],
        // 校园圈子：独立开关，关闭后圈子列表/详情与圈子互动统一不可用。
        'module_circle' => ['name' => '校园圈子', 'parent' => null, 'group' => 'community'],
        'module_wallet' => ['name' => '钱包资产', 'parent' => null, 'group' => 'wallet'],
        'module_wallet_recharge' => ['name' => '余额充值', 'parent' => 'module_wallet', 'group' => 'wallet'],
        'module_withdraw' => ['name' => '提现', 'parent' => 'module_wallet', 'group' => 'wallet'],
        'module_referrals' => ['name' => '邀请推荐', 'parent' => null, 'group' => 'growth'],
        'module_checkin' => ['name' => '每日签到', 'parent' => null, 'group' => 'growth'],
        'module_lottery' => ['name' => '幸运大转盘', 'parent' => null, 'group' => 'growth'],
        // 霸王餐抽奖：任务大厅内的餐饮类营销活动，审核期需单独下线，故挂在任务大厅下独立开关。
        'module_meal_draw' => ['name' => '霸王餐抽奖', 'parent' => 'module_tasks', 'group' => 'growth'],
        'module_second_hand' => ['name' => '校园闲置', 'parent' => null, 'group' => 'second_hand'],
        // IM 聊天：闲置交易、社区私信等；属社交类，审核期自动关闭避免类目冲突。
        'module_chat' => ['name' => '即时聊天', 'parent' => null, 'group' => 'chat'],
        // 快递代取：校园跑腿接单与结算，独立于任务大厅。
        'module_express_pickup' => ['name' => '快递代取', 'parent' => null, 'group' => 'express'],
        // 骑手认证：快递代取的前置资质，独立开关便于单独下线审核入口。
        'module_rider' => ['name' => '骑手认证', 'parent' => null, 'group' => 'express'],
        // 校园出行与校历：独立的校园服务入口。
        'module_carpool' => ['name' => '校园拼车', 'parent' => null, 'group' => 'campus'],
        'module_campus_calendar' => ['name' => '校园校历', 'parent' => null, 'group' => 'campus'],
        // 资料共享：父级为浏览，投喂与求资料可独立关闭。
        'module_material' => ['name' => '资料共享', 'parent' => null, 'group' => 'material'],
        'module_material_post' => ['name' => '投喂资料', 'parent' => 'module_material', 'group' => 'material'],
        'module_material_request' => ['name' => '求资料', 'parent' => 'module_material', 'group' => 'material'],
        // 在线课程：广场/学习为主模块，认证与导师工作台可独立关闭。
        'module_course' => ['name' => '在线课程', 'parent' => null, 'group' => 'course'],
        'module_course_apply' => ['name' => '导师/班主任认证', 'parent' => 'module_course', 'group' => 'course'],
        'module_course_tutor' => ['name' => '导师工作台', 'parent' => 'module_course', 'group' => 'course'],
        // 以下为暂未上线能力：全局默认关闭，后台开启后热生效。
        'module_membership' => ['name' => '校园 PLUS 会员', 'parent' => null, 'group' => 'membership'],
        'module_follow' => ['name' => '关注作者', 'parent' => 'module_community', 'group' => 'community'],
        'module_identity_verification' => ['name' => '实名认证', 'parent' => null, 'group' => 'membership'],
        'module_feedback' => ['name' => '意见反馈', 'parent' => null, 'group' => 'membership'],
        // 达人中心：达人入驻申请、资料与收益，独立于任务/社区模块。
        'module_talent' => ['name' => '达人中心', 'parent' => null, 'group' => 'membership'],
        // 达人专区：聚合达人身份、任务、发布与收益页面入口，默认关闭，便于测试后下线。
        'module_talent_hub' => ['name' => '达人专区', 'parent' => 'module_talent', 'group' => 'membership'],
        // AI 实验室：文案/图片/视频生成工具，默认关闭，运营灰度开启。
        'module_ai_lab' => ['name' => 'AI 实验室', 'parent' => null, 'group' => 'ai'],
    ];

    /**
     * 后台矩阵分组的顺序与中文标签。
     *
     * @var array<string, string>
     */
    private const GROUPS = [
        'task' => '任务协作',
        'mall' => '积分商城',
        'store' => '校园门店',
        'community' => '校园社区',
        'wallet' => '资产钱包',
        'growth' => '增长工具',
        'second_hand' => '校园闲置',
        'chat' => '即时聊天',
        'express' => '快递代取',
        'campus' => '校园服务',
        'material' => '资料共享',
        'course' => '在线课程',
        'membership' => '会员与账户',
        'ai' => 'AI 实验室',
    ];

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys(self::MODULES);
    }

    /**
     * @return array<string, array{name: string, parent: ?string, group: string}>
     */
    public function all(): array
    {
        return self::MODULES;
    }

    public function exists(string $code): bool
    {
        return isset(self::MODULES[$code]);
    }

    public function name(string $code): ?string
    {
        return self::MODULES[$code]['name'] ?? null;
    }

    public function group(string $code): ?string
    {
        return self::MODULES[$code]['group'] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function groups(): array
    {
        return self::GROUPS;
    }

    public function parent(string $code): ?string
    {
        return self::MODULES[$code]['parent'] ?? null;
    }

    /**
     * 返回从直接父级到根祖先的链路（不含模块自身），父关则子必关时逐级使用。
     *
     * @return list<string>
     */
    public function ancestors(string $code): array
    {
        $chain = [];
        $parent = self::MODULES[$code]['parent'] ?? null;
        $guard = 0;
        while ($parent !== null && $guard < 32) {
            $chain[] = $parent;
            $parent = self::MODULES[$parent]['parent'] ?? null;
            $guard++;
        }

        return $chain;
    }
}
